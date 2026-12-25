<?php

namespace App\Services;

use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\Ferries;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What a ferry can carry besides passengers: the cargo deck, drawn as lanes and rows, and the weight limits.
 * The form part is admin/ferries/crud/cargo-space.blade.php. What a sailing has left is BookingCargo::room().
 */
class CargoSpace
{
    const MAX_LANES = 8;
    const MAX_ROWS = 30;

    /** column => [name on the form, unit] */
    const LIMITS = [
        'deck_max_kg' => ['Weight of all vehicles together', 'kg'],
        'vehicle_max_kg' => ['Heaviest single vehicle', 'kg'],
        'hold_max_items' => ['Items in the cargo hold', 'items'],
        'hold_max_kg' => ['Weight in the cargo hold', 'kg'],
    ];

    /** Validation of the ferry form's fields; fill() does the rest. */
    public static function rules(): array
    {
        return [
            'vehicle_capacity' => 'nullable|integer|min:0|max:65535',
            'vehicle_deck' => 'nullable|string|max:2000',
        ] + array_map(fn () => 'nullable|integer|min:1|max:4000000', self::LIMITS);
    }

    /**
     * Puts the validated fields on the ferry, unsaved. Call it in the transaction that saves the ferry, before any
     * plain read in it: it locks the coming sailings, and refuses a limit below what one of them has booked.
     */
    public static function fill(Ferries $ferry, array $data): void
    {
        if (! CargoRate::ready()) {
            return;
        }

        if (isset($data['vehicle_deck'])) {
            $rows = self::read($data['vehicle_deck']);

            // Until the limits are migrated only the number of spaces is kept, not where they are
            if (CargoRate::hasLimits()) {
                $ferry->vehicle_deck = $rows ?: null;
            }

            $ferry->vehicle_capacity = self::spaces($rows);
        } elseif (isset($data['vehicle_capacity'])) {
            $ferry->vehicle_capacity = $data['vehicle_capacity'];
        }

        if (CargoRate::hasLimits()) {
            $ferry->fill(array_intersect_key($data, self::LIMITS));
        }

        if ($ferry->exists) {
            self::keepBooked($ferry);
        }
    }

    /** The posted deck as rows; an empty list = the ferry takes no vehicles. */
    private static function read(string $json): array
    {
        $rows = json_decode($json, true);
        $lanes = is_string($rows[0] ?? null) ? strlen($rows[0]) : 0;

        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > self::MAX_ROWS || $lanes > self::MAX_LANES
            || array_filter($rows, fn ($row) => ! is_string($row) || strlen($row) !== $lanes || ! preg_match('/\A[VMTX]+\z/', $row))) {
            throw ValidationException::withMessages(['vehicle_deck' => 'This cargo deck is not valid. Reload the page and draw it again.']);
        }

        if ($rows && ! self::spaces($rows)) {
            throw ValidationException::withMessages(['vehicle_deck' => 'Leave at least one space open on the cargo deck, or remove that deck.']);
        }

        return $rows;
    }

    /** Every place that is not blocked (X) is a space. V, M (motorcycle) and T (truck) only say what is painted on it. */
    private static function spaces(array $rows): int
    {
        return strlen(str_replace('X', '', implode('', $rows)));
    }

    /** Only a limit that went down is checked, so an overbooked sailing never blocks a new photo or a higher limit. */
    private static function keepBooked(Ferries $ferry): void
    {
        $lowered = array_filter(['vehicle_capacity', ...array_keys(self::LIMITS)], function ($field) use ($ferry) {
            $old = $ferry->getOriginal($field);

            return $ferry->$field !== null && ($old === null || $ferry->$field < $old);
        });

        if (! $lowered) {
            return;
        }

        // By id, the order in which bookings lock them (Schedules::chosen)
        $sailings = $ferry->schedules()->upcoming()->reorder('id')->lockForUpdate()->get()->each->setRelation('ferries', $ferry);
        $room = BookingCargo::room($sailings);
        $heaviest = in_array('vehicle_max_kg', $lowered)
            ? BookingCargo::where('category', 'vehicle')
                ->join('bookings', 'bookings.id', '=', 'booking_cargo.booking_id')
                ->whereIn('bookings.schedule_id', $sailings->modelKeys())
                ->whereHas('booking', fn ($query) => $query->holding())
                ->groupBy('bookings.schedule_id')
                ->selectRaw('bookings.schedule_id, max(booking_cargo.weight_kg) as kg')
                ->toBase()->pluck('kg', 'schedule_id')
            : [];
        $errors = [];

        foreach ($sailings->sortBy(fn ($sailing) => $sailing->departsAt()) as $sailing) {
            ['deck' => $deck, 'hold' => $hold] = $room[$sailing->id];

            foreach ($lowered as $field) {
                [$booked, $what] = match ($field) {
                    'vehicle_capacity' => [$deck['spaces']['used'], 'deck spaces booked'],
                    'deck_max_kg' => [$deck['kg']['used'], 'kg of vehicles booked'],
                    'vehicle_max_kg' => [$heaviest[$sailing->id] ?? 0, 'kg booked for one vehicle'],
                    'hold_max_items' => [$hold['items']['used'], 'cargo items booked'],
                    'hold_max_kg' => [$hold['kg']['used'], 'kg of cargo booked'],
                };

                if ($booked > $ferry->$field) {
                    $errors[$field === 'vehicle_capacity' ? 'vehicle_deck' : $field] ??= "The {$sailing->departsAt()->format('M j, g:i A')} sailing from {$sailing->departure_port} to {$sailing->arrival_port} already has "
                        . BookingCargo::amount($booked) . " $what, more than " . BookingCargo::amount($ferry->$field) . '. Move those bookings first, or keep a higher limit.';
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The deck the form opens with: the drawing, or lanes of a plain deck when there is none for this many spaces.
     * shortcut: a deck of more than MAX_LANES x MAX_ROWS spaces shows cut off; nothing is posted until it is changed
     */
    public static function drawing(?Ferries $ferry): array
    {
        $spaces = ($ferry->vehicle_capacity ?? 0) ?: 12;

        if ($ferry?->vehicle_deck && self::spaces($ferry->vehicle_deck) === $spaces) {
            return $ferry->vehicle_deck;
        }

        $lanes = max(1, min(self::MAX_LANES, $spaces, (int) max(3, ceil($spaces / self::MAX_ROWS))));

        return array_slice(array_map(fn ($row) => str_pad($row, $lanes, 'X'), str_split(str_repeat('V', $spaces), $lanes)), 0, self::MAX_ROWS);
    }

    /** The vehicle kinds of an example: the usual one-space vehicle, then the largest, as ['one', 'many', 'spaces', 'kg']. */
    public static function kinds(): array
    {
        if (! CargoRate::hasLimits()) {
            return [];
        }

        $rates = CargoRate::where('category', 'vehicle')->where('is_active', true)->orderBy('price')->get();
        $car = $rates->firstWhere('deck_spaces', 1.0);
        $large = $rates->where('deck_spaces', '>', 1)->sortByDesc('deck_spaces')->first();

        return collect([$car, $large])->filter()->map(function ($rate) {
            // "Car / sedan" is "car" in a sentence, "SUV / van" stays "SUV"
            $name = trim(preg_split('/[\/(,]/', $rate->name)[0]);
            $name = preg_match('/^\p{Lu}{2}/u', $name) ? $name : lcfirst($name);

            return ['one' => $name, 'many' => Str::plural($name), 'spaces' => $rate->deck_spaces, 'kg' => (int) $rate->weight_kg];
        })->values()->all();
    }

    /** "about 12 cars, or 6 cars and 3 light trucks"; null when there is nothing to say. The form does the same sum live. */
    public static function example(Ferries $ferry, ?array $kinds = null): ?string
    {
        [$car, $large] = ($kinds ?? self::kinds()) + [null, null];
        $fits = fn (array $kind, float $spaces, ?float $kg) => $ferry->vehicle_max_kg !== null && $kind['kg'] > $ferry->vehicle_max_kg ? 0
            : (int) max(0, min(floor($spaces / $kind['spaces']), $kg === null || ! $kind['kg'] ? PHP_INT_MAX : floor($kg / $kind['kg'])));
        $say = fn (int $count, array $kind) => "$count " . $kind[$count === 1 ? 'one' : 'many'];

        if (! $car || ! ($cars = $fits($car, $ferry->vehicle_capacity, $ferry->deck_max_kg))) {
            return null;
        }

        $half = intdiv($cars, 2);
        $larges = $large ? $fits($large, $ferry->vehicle_capacity - $half, $ferry->deck_max_kg === null ? null : $ferry->deck_max_kg - $half * $car['kg']) : 0;

        return 'about ' . $say($cars, $car) . ($half && $larges ? ", or {$say($half, $car)} and {$say($larges, $large)}" : '');
    }

    /** What a ferry carries, as [label, value] pairs with only what is set. Empty until the cargo tables exist. */
    public static function says(Ferries $ferry): array
    {
        if (! CargoRate::ready()) {
            return [];
        }

        $kg = fn (?int $limit) => $limit === null ? null : 'up to ' . number_format($limit) . ' kg';
        $says = [];

        if (! $ferry->vehicle_capacity) {
            $says[] = ['Cargo Deck', 'Takes no vehicles'];
        } else {
            $says[] = ['Cargo Deck', implode(', ', array_filter([$ferry->vehicle_capacity . ' ' . Str::plural('space', $ferry->vehicle_capacity), $kg($ferry->deck_max_kg)]))];

            if ($ferry->vehicle_max_kg !== null) {
                $says[] = ['Heaviest vehicle', number_format($ferry->vehicle_max_kg) . ' kg'];
            }
        }

        if ($hold = array_filter([$ferry->hold_max_items === null ? null : number_format($ferry->hold_max_items) . ' ' . Str::plural('item', $ferry->hold_max_items), $kg($ferry->hold_max_kg)])) {
            $says[] = ['Cargo hold', ucfirst(implode(', ', $hold))];
        }

        return $says;
    }
}
