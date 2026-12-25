<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Looks for a passenger's name on a picture of an ID. It can say "found" or "could not read it", never "wrong ID".
 * The words that were read are personal data: they are compared and dropped, never stored, logged or shown.
 */
class IdScan
{
    /** What the right kind of ID says somewhere. Only a hint for the staff. */
    private const KINDS = [
        'Senior' => '/senior|osca|elder/',
        'PWD' => '/pwd|disab/',
        'Student' => '/school|student|universi|college|academy|institut/',
    ];

    /** @return array{found: bool, kind: bool} */
    public function check(string $path, string $first, string $last, string $type): array
    {
        // Whatever goes wrong while reading, the customer only hears "could not read it" and staff look at the ID
        $words = self::split(implode(' ', rescue(fn () => $this->words($path), [], false)));
        $whole = fn ($name) => implode('', self::split($name));

        // A single letter is on every ID, so it proves nothing
        if (strlen($whole($first)) < 2 || strlen($whole($last)) < 2) {
            $words = [];
        }

        return [
            // The reader sometimes leaves out the spaces: "SANTOSMARIA"
            'found' => (self::has($words, $first) && self::has($words, $last)) || array_intersect([$whole("$first $last"), $whole("$last $first")], $words) !== [],
            'kind' => (bool) preg_match(self::KINDS[$type] ?? '/(?!)/', implode(' ', $words)),
        ];
    }

    /** The words on the picture, in any order; empty when it cannot be read. */
    protected function words(string $path): array
    {
        // One at a time: a scan takes a few hundred MB. Whoever waits too long is checked by staff instead
        return Cache::lock('id-scan', 30)->block(10, function () use ($path) {
            $scan = Process::timeout(20)->run([config('services.id_scan.node'), base_path('scripts/read-id.mjs'), $path]);

            return $scan->successful() ? json_decode($scan->output(), true) ?? [] : [];
        });
    }

    /** Lower-case plain letters, without titles and suffixes: "Ma. Peña-Dela Cruz Jr." => ma(ria), pena, dela, cruz. */
    private static function split(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', strtolower(Str::ascii($text)), -1, PREG_SPLIT_NO_EMPTY);
        // A digit inside a word is a letter read wrong; a number on its own stays a number
        $words = array_map(fn ($word) => preg_match('/[a-z]/', $word) ? strtr($word, '0158', 'oisb') : $word, $words);
        $words = array_map(fn ($word) => $word === 'ma' ? 'maria' : $word, $words);

        return array_values(array_diff($words, ['jr', 'sr', 'ii', 'iii', 'iv']));
    }

    /** Is this first or last name among the words? Whole, or split differently: "Dela Cruz", "De La Cruz", "DELACRUZ". */
    private static function has(array $words, string $name): bool
    {
        $parts = self::split($name);

        if (! $parts) {
            return false;
        }

        $joined = $words;

        foreach (array_keys($words) as $i) {
            foreach ([2, 3, 4] as $count) {
                $joined[] = implode('', array_slice($words, $i, $count));
            }
        }

        $any = fn (string $wanted, array $read) => (bool) array_filter($read, fn ($word) => self::same($wanted, $word));

        return $any(implode('', $parts), $joined) || ! array_filter($parts, fn ($part) => ! $any($part, $words));
    }

    /** The same word, allowing one misread letter from 6 letters on and two from 9. Shorter words must match exactly. */
    private static function same(string $wanted, string $read): bool
    {
        if ($wanted === $read) {
            return true;
        }
        // Marina and Marino are two people, not a reading mistake
        if (rtrim($wanted, 'ao') === rtrim($read, 'ao')) {
            return false;
        }

        $slack = match (true) {
            strlen($wanted) >= 9 => 2,
            strlen($wanted) >= 6 => 1,
            default => 0,
        };

        return $slack && abs(strlen($wanted) - strlen($read)) <= $slack && levenshtein($wanted, $read) <= $slack;
    }
}
