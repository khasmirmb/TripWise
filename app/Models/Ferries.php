<?php

namespace App\Models;

use App\Services\CargoSpace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class Ferries extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'capacity', 'description', 'image', 'upper', 'middle', 'lower', 'vehicle_capacity', 'decks', 'vehicle_deck', 'deck_max_kg', 'vehicle_max_kg', 'hold_max_kg', 'hold_max_items'];

    /**
     * `decks` is the drawing of the ship:
     *   classes  the accommodation classes on board; the first one is 'a' in the rows, the next 'b'...
     *   decks    from the top deck down, each with
     *     name   "Upper deck"
     *     rows   one string per row from the bow, all of one length: 'a'-'z' = a seat of that class,
     *            a capital = a fixture (FIXTURES), '_' = aisle or empty floor
     *     rooms  name, class, and the walls as top, left, bottom, right (cells counted from 0, both ends inside).
     *            Every seat in a room is of the room's class.
     */
    protected $casts = ['decks' => 'array', 'vehicle_deck' => 'array'];

    const FIXTURES = ['X' => 'Stairs', 'T' => 'Toilet', 'C' => 'Canteen', 'D' => 'Door'];
    // Outline paths on a 24px grid
    const FIXTURE_ICONS = [
        'X' => 'M3 20h5v-5h5v-5h5V5h3',
        'T' => 'M7 4.5h.01M17 4.5h.01M5 8h4v6H5zM6 14v6M8 14v6M17 8l-2.5 6h5zM16 14v6M18 14v6M12 3v18',
        'C' => 'M5 9h11v5a4 4 0 0 1-4 4H9a4 4 0 0 1-4-4zM16 10h1.5a2 2 0 0 1 0 4H16M8 6V4M12 6V4M4 21h13',
        'D' => 'M7 21V4l9-1v18zM4 21h16M13 12h.01',
    ];
    // Spaces of the cargo deck (App\Services\CargoSpace), seen from above on a 24 x 40 grid, nose to the bow
    const BAYS = [
        'V' => ['name' => 'Car', 'path' => 'M5 9c0-4 2.5-6 7-6s7 2 7 6v22c0 4-2.5 6-7 6s-7-2-7-6zM7 14c3-2 7-2 10 0l-1 5H8zM8 30h8l1 3H7z'],
        'M' => ['name' => 'Motorcycle', 'path' => 'M12 5c1.2 0 1.8 1.5 1.8 3.5S13.2 12 12 12s-1.800-1.500-1.800-3.500S10.800 5 12 5zM6 13.500c3-2 9-2 12 0M12 12v5M10 17h4l.6 9H9.400zM12 26v9'],
        'T' => ['name' => 'Truck', 'path' => 'M6 3.500h12v7H6zM4.500 12.500h15v24h-15zM4.500 20h15M4.500 28h15'],
        'X' => ['name' => 'Pillar', 'path' => 'M7 15h10v10H7zM7 15l10 10M17 15 7 25'],
    ];
    const MAX_DECKS = 6;
    const MAX_ROWS = 40;
    const MAX_COLUMNS = 10;

    /** False until the deck drawing column has been migrated. */
    public static function canDraw(): bool
    {
        static $ready = false;

        return $ready = $ready || Schema::hasColumn('ferries', 'decks');
    }

    // Relationship Has Many
    public function schedules()
    {
        return $this->hasMany(Schedules::class, 'ferry_id', 'id');
    }

    public function fares()
    {
        return $this->hasMany(Fares::class, 'ferry_id', 'id');
    }

    public function seats()
    {
        return $this->hasMany(Seat::class, 'ferry_id', 'id');
    }

    /** Seats per class of a drawing: ['Economy' => 40, 'Aircon' => 24]. */
    public static function seatsDrawn(?array $drawing): array
    {
        $cells = count_chars(implode('', array_merge(...array_column($drawing['decks'] ?? [], 'rows'))), 1);

        return collect($drawing['classes'] ?? [])->mapWithKeys(fn ($class, $i) => [$class => $cells[97 + $i] ?? 0])->all();
    }

    /** The plain plan of one class nobody has drawn: 2 + 2 abreast, 3 + 3 when it is long. */
    public static function plainRows(int $seats, string $letter = 'a'): array
    {
        $side = $seats > 60 ? 3 : 2;

        return Collection::times((int) ceil($seats / ($side * 2)), function ($n) use ($seats, $side, $letter) {
            $row = str_pad(str_repeat($letter, min($side * 2, $seats - ($n - 1) * $side * 2)), $side * 2, '_');

            return substr($row, 0, $side) . '_' . substr($row, $side);
        })->all();
    }

    /**
     * The decks as x-ferry-decks draws them. The only place that lays out a ship, for every page.
     * $seats: the sailing's own seats in the order they were numbered, [class => list of seat arrays];
     * without it, numbered sample seats. Seats are handed out per class in reading order from the top deck down.
     * The cargo deck comes along on the sample plan only: nobody picks a seat there.
     * With no drawing, or one that does not match the seats, each class gets a deck of its own, dearest on top.
     */
    public function deckPlan(?Collection $seats = null): Collection
    {
        $order = $this->fares->sortByDesc('price')->values();
        $counts = $seats ? $seats->map(fn ($list) => count($list)) : $order->mapWithKeys(fn ($fare) => [$fare->type => (int) $fare->seats]);
        $drawn = self::seatsDrawn($this->decks);

        if ($drawn && $counts->sortKeys()->all() === collect($drawn)->sortKeys()->all()) {
            $left = $seats
                ? $seats->map(fn ($list) => collect($list)->values()->all())->all()
                : $counts->map(fn ($count, $class) => array_map(fn ($n) => ['number' => mb_substr($class, 0, 1) . $n, 'state' => 'available'], range(1, $count)))->all();

            $plan = collect($this->decks['decks'])->map(function ($deck) use (&$left, $seats) {
                $on = [];

                foreach (str_split(implode('', $deck['rows'])) as $cell) {
                    if (ctype_lower($cell)) {
                        $class = $this->decks['classes'][ord($cell) - 97];
                        $on[] = ['class' => $class, 'tint' => ord($cell) - 97] + array_shift($left[$class]);
                    }
                }

                $classes = array_values(array_unique(array_column($on, 'class')));

                return [
                    'name' => $deck['name'],
                    'class' => implode(', ', $classes) ?: 'No passenger seats',
                    'classes' => $classes,
                    'seats' => $on,
                    'sample' => ! $seats,
                    'layout' => $deck['rows'],
                    'rooms' => $deck['rooms'],
                ];
            });

            return $seats ? $plan : $plan->concat($this->vehiclePlan());
        }

        $classes = $counts->keys()->sortBy(fn ($class) => ($at = $order->pluck('type')->search($class)) === false ? PHP_INT_MAX : $at)->values();

        $plan = $classes->map(fn ($class, $i) => [
            'name' => self::deckName($i, $classes->count()),
            'class' => $class,
            'classes' => [$class],
            'seats' => $seats ? $seats[$class] : $counts[$class],
        ]);

        return $seats ? $plan : $plan->concat($this->vehiclePlan());
    }

    /** The cargo deck, the lowest one, or nothing on a passenger-only ferry. */
    private function vehiclePlan(): array
    {
        $spaces = (int) $this->vehicle_capacity;

        return $spaces ? [[
            'name' => 'Cargo Deck',
            'class' => $spaces . ($spaces === 1 ? ' vehicle space' : ' vehicle spaces'),
            'classes' => [],
            'seats' => 0,
            'bays' => CargoSpace::drawing($this),
        ]] : [];
    }

    /** What the deck designer opens with: the stored drawing, or the plain plan as one. */
    public function drawing(): array
    {
        $fares = $this->fares->sortByDesc('price')->values();
        $drawn = self::seatsDrawn($this->decks);

        if ($drawn && collect($drawn)->sortKeys()->all() === $fares->mapWithKeys(fn ($fare) => [$fare->type => (int) $fare->seats])->sortKeys()->all()) {
            return $this->decks;
        }

        return [
            'classes' => $fares->pluck('type')->all(),
            'decks' => $fares->take(self::MAX_DECKS)->map(fn ($fare, $i) => [
                'name' => self::deckName($i, $fares->count()),
                'rows' => array_slice(self::plainRows(max(1, $fare->seats), chr(97 + $i)), 0, self::MAX_ROWS),
                'rooms' => [],
            ])->all(),
        ];
    }

    /** The drawing without one class: its seats become floor and its rooms go. */
    public function drawingWithout(string $type): ?array
    {
        $at = array_search($type, $this->decks['classes'] ?? [], true);

        if ($at === false) {
            return $this->decks;
        }

        // The letters after it move up one
        $letters = [chr(97 + $at) => '_'];

        for ($i = $at + 1; $i < count($this->decks['classes']); $i++) {
            $letters[chr(97 + $i)] = chr(96 + $i);
        }

        return [
            'classes' => array_values(array_diff($this->decks['classes'], [$type])),
            'decks' => array_map(fn ($deck) => [
                'name' => $deck['name'],
                'rows' => array_map(fn ($row) => strtr($row, $letters), $deck['rows']),
                'rooms' => array_values(array_filter($deck['rooms'], fn ($room) => $room['class'] !== $type)),
            ], $this->decks['decks']),
        ];
    }

    private static function deckName(int $i, int $count): string
    {
        return match (true) {
            $i === $count - 1 => 'Main deck',
            $i === 0 => 'Upper deck',
            default => 'Deck ' . ($count - $i),
        };
    }

    /**
     * Reads a drawing posted by the designer against the classes this ferry sells.
     * Returns it clean, with nothing in it but the known fields, or the reason it cannot be stored.
     */
    public static function readDrawing(mixed $drawing, array $types): array|string
    {
        $broken = 'This drawing is not valid. Reload the page and draw it again.';
        $classes = $drawing['classes'] ?? null;
        $decks = $drawing['decks'] ?? null;

        if (! is_array($drawing) || ! is_array($classes) || ! is_array($decks) || ! array_is_list($classes) || ! array_is_list($decks) || count($classes) > 26) {
            return $broken;
        }

        if (! $decks || count($decks) > self::MAX_DECKS) {
            return 'A ferry has 1 to ' . self::MAX_DECKS . ' decks.';
        }

        foreach ($classes as $class) {
            if (! is_string($class) || ! in_array($class, $types, true)) {
                return 'The drawing has a class this ferry does not sell. Add its fare first.';
            }
        }

        if (count(array_unique($classes)) !== count($classes)) {
            return $broken;
        }

        $clean = [];
        $letters = '_' . implode('', array_keys(self::FIXTURES)) . ($classes ? 'a-' . chr(96 + count($classes)) : '');

        foreach ($decks as $deck) {
            $name = is_string($deck['name'] ?? null) ? trim($deck['name']) : '';
            $rows = $deck['rows'] ?? null;
            $rooms = $deck['rooms'] ?? [];

            if ($name === '' || mb_strlen($name) > 40) {
                return 'Give every deck a name of up to 40 characters.';
            }

            if (! is_array($rows) || ! array_is_list($rows) || ! $rows || count($rows) > self::MAX_ROWS || ! is_array($rooms) || count($rooms) > 50) {
                return "{$name} needs 1 to " . self::MAX_ROWS . ' rows.';
            }

            foreach ($rows as $row) {
                if (! is_string($row) || ! preg_match("/\A[{$letters}]{1," . self::MAX_COLUMNS . '}\z/', $row) || strlen($row) !== strlen($rows[0])) {
                    return $broken;
                }
            }

            $walls = [];
            $taken = [];

            foreach ($rooms as $room) {
                $wall = [];

                foreach (['top', 'left', 'bottom', 'right'] as $side) {
                    $wall[$side] = $room[$side] ?? null;

                    if (! is_int($wall[$side])) {
                        return $broken;
                    }
                }

                $called = is_string($room['name'] ?? null) ? trim($room['name']) : '';
                $class = array_search($room['class'] ?? null, $classes, true);

                if ($called === '' || mb_strlen($called) > 40) {
                    return "Give every room on {$name} a name of up to 40 characters.";
                }

                if ($class === false) {
                    return "Choose the class of {$called} on {$name}.";
                }

                if ($wall['top'] < 0 || $wall['left'] < 0 || $wall['top'] > $wall['bottom'] || $wall['left'] > $wall['right'] || $wall['bottom'] >= count($rows) || $wall['right'] >= strlen($rows[0])) {
                    return "{$called} does not fit on {$name}.";
                }

                for ($r = $wall['top']; $r <= $wall['bottom']; $r++) {
                    for ($c = $wall['left']; $c <= $wall['right']; $c++) {
                        if (isset($taken["{$r}.{$c}"])) {
                            return "Two rooms on {$name} overlap.";
                        }

                        if (ctype_lower($rows[$r][$c]) && ord($rows[$r][$c]) !== 97 + $class) {
                            return "Every seat in {$called} has to be {$classes[$class]}.";
                        }

                        $taken["{$r}.{$c}"] = true;
                    }
                }

                $walls[] = ['name' => $called, 'class' => $classes[$class]] + $wall;
            }

            $clean[] = ['name' => $name, 'rows' => $rows, 'rooms' => $walls];
        }

        $clean = ['classes' => $classes, 'decks' => $clean];
        $seats = self::seatsDrawn($clean);

        foreach ($types as $type) {
            if (empty($seats[$type])) {
                return "Place at least one {$type} seat, or take {$type} off this ferry.";
            }
        }

        return $clean;
    }
}
