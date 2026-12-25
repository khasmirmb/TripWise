<?php

namespace App\Support;

use App\Models\City;
use Illuminate\Support\Str;

/** The cities and port towns of config/port_towns.php: which one a text means, and where it is. */
class PortTowns
{
    /** [latitude, longitude] of the town the first text is or, failing that, names in it (the longest name wins); or null. */
    public static function find(?string ...$texts): ?array
    {
        $towns = self::lookup();

        foreach ($texts as $text) {
            $key = self::key($text);
            $found = isset($towns[$key]) ? $key : '';
            foreach ($found === '' ? $towns : [] as $town => [, , , $within]) {
                if ($within && strlen($town) > strlen($found) && str_contains(" $key ", " $town ")) {
                    $found = $town;
                }
            }
            if ($found !== '') {
                return array_slice($towns[$found], 0, 2);
            }
        }

        return null;
    }

    /**
     * Every spelling of every town: [spelling => [latitude, longitude, name, may it be a part of a longer text]].
     * "Zamboanga", "Naga Cebu" and "Angeles City" are found; "San Fernando" is two cities, so it is neither.
     */
    public static function lookup(): array
    {
        // Kept: the home page asks once for every port
        static $towns = [];
        if ($towns) {
            return $towns;
        }

        $all = config('port_towns');
        foreach ($all as $name => [$latitude, $longitude]) {
            $towns[self::key($name)] = [$latitude, $longitude, $name, true];
        }

        $short = [];
        foreach ($all as $name => $town) {
            if (isset($town[2])) {
                $towns += [self::key($name . ' ' . $town[2]) => [$town[0], $town[1], $name, false]];
            }
            if ($town[3] ?? false) {
                $short[Str::replaceEnd(' city', '', self::key(Str::before($name, ',')))][] = $name;
            }
        }

        foreach ($short as $key => $names) {
            if (count($names) === 1) {
                [$latitude, $longitude] = $all[$names[0]];
                $towns[$key] = [$latitude, $longitude, $names[0], isset($towns[$key])];
                $towns += ["$key city" => [$latitude, $longitude, $names[0], false]];
            }
        }

        return $towns;
    }

    /** What the City field of the port form offers: the cities already saved, then every other town: [value => [label, hint]]. */
    public static function options(?string $first = null): array
    {
        $towns = self::lookup();
        $all = config('port_towns');
        $options = $used = [];

        // The city the form already has goes first: of two spellings of one town it is the one that must stay
        foreach (City::orderBy('city')->pluck('city')->prepend($first)->filter()->unique() as $city) {
            $name = $towns[self::key($city)][2] ?? null;
            if ($name === null || ! isset($used[$name])) {
                $options[$city] = isset($all[$name][2]) ? ['label' => Str::before($name, ','), 'hint' => $all[$name][2]] : ['label' => $city];
                $used[$name] = true;
            }
        }

        foreach ($all as $name => $town) {
            if (isset($town[2]) && ! isset($used[$name])) {
                $options[$name] = ['label' => Str::before($name, ','), 'hint' => $town[2]];
            }
        }

        uasort($options, fn ($a, $b) => strnatcasecmp(Str::ascii($a['label']), Str::ascii($b['label'])));

        return $options;
    }

    /** The saved city a text means, whatever its spelling; one that has no row yet gets it. */
    public static function city(string $text): string
    {
        $towns = self::lookup();
        $name = fn ($text) => $towns[self::key($text)][2] ?? self::key($text);
        $cities = City::orderBy('id')->pluck('city');

        return $cities->first(fn ($city) => $city === $text) ?? $cities->first(fn ($city) => $name($city) === $name($text))
            ?? City::firstOrCreate(['city' => $towns[self::key($text)][2] ?? $text])->city;
    }

    /** One spelling for all: no accents, capitals or punctuation. */
    private static function key(?string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $text))));
    }
}
