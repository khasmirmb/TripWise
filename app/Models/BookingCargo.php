<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A vehicle or cargo line on one booking (one leg of the trip).
 */
class BookingCargo extends Model
{
    protected $table = 'booking_cargo';

    protected $fillable = ['booking_id', 'cargo_rate_id', 'name', 'category', 'unit_price', 'quantity', 'details', 'loaded_at', 'deck_spaces', 'weight_kg', 'declared_kg'];

    protected $casts = ['loaded_at' => 'datetime', 'deck_spaces' => 'float'];

    /** False until the loading column has been migrated. */
    public static function tracksLoading(): bool
    {
        static $ready = false;

        return $ready = $ready || \Illuminate\Support\Facades\Schema::hasColumn('booking_cargo', 'loaded_at');
    }

    /**
     * What each sailing has booked, may carry and has left, as [schedule id] => [
     *   'ferry' => its name,
     *   'deck' => ['spaces' => $part, 'kg' => $part, 'heaviest' => kg allowed for one vehicle, or null],
     *   'hold' => ['items' => $part, 'kg' => $part],
     * ] with $part = ['used' => float, 'limit' => ?float, 'left' => ?float]. A null limit means there is none;
     * a deck of 0 spaces means the ferry takes no vehicles. One query, for any number of sailings.
     * Load `ferries` on the sailings first. Pass a booking to leave its own lines out (see Schedules::seatsLeft).
     * To act on the answer, lock the sailings before.
     */
    public static function room(Collection $sailings, ?Booking $except = null): array
    {
        $each = fn (string $column, string $before) => CargoRate::hasLimits() ? "booking_cargo.$column" : $before;
        $vehicle = "booking_cargo.category = 'vehicle'";
        $kg = "booking_cargo.quantity * {$each('weight_kg', '0')}";

        $booked = CargoRate::ready() ? static::join('bookings', 'bookings.id', '=', 'booking_cargo.booking_id')
            ->whereIn('bookings.schedule_id', $sailings->pluck('id'))
            ->whereIn('bookings.id', Booking::holding()->select('bookings.id'))
            ->when($except, fn ($query) => $query->where('bookings.id', '!=', $except->id))
            ->groupBy('bookings.schedule_id')
            ->selectRaw("bookings.schedule_id,
                sum(case when $vehicle then booking_cargo.quantity * {$each('deck_spaces', '1')} else 0 end) as spaces,
                sum(case when $vehicle then $kg else 0 end) as deck_kg,
                sum(case when $vehicle then 0 else booking_cargo.quantity end) as items,
                sum(case when $vehicle then 0 else coalesce({$each('declared_kg', 'null')}, $kg) end) as hold_kg")
            ->toBase()->get()->keyBy('schedule_id') : collect();

        return $sailings->mapWithKeys(fn ($sailing) => [$sailing->id => self::roomFor($sailing->ferries, $booked[$sailing->id] ?? null)])->all();
    }

    /** The same answer for a ferry with nothing booked on it. */
    public static function roomFor(Ferries $ferry, ?object $booked = null): array
    {
        $part = function (?float $limit, string $column) use ($booked) {
            $used = round((float) ($booked->$column ?? 0), 2);

            return ['used' => $used, 'limit' => $limit, 'left' => $limit === null ? null : max(0.0, round($limit - $used, 2))];
        };

        return [
            'ferry' => $ferry->name,
            'deck' => [
                'spaces' => $part((float) $ferry->vehicle_capacity, 'spaces'),
                'kg' => $part($ferry->deck_max_kg, 'deck_kg'),
                'heaviest' => $ferry->vehicle_max_kg,
            ],
            'hold' => [
                'items' => $part($ferry->hold_max_items, 'items'),
                'kg' => $part($ferry->hold_max_kg, 'hold_kg'),
            ],
        ];
    }

    /**
     * Why these lines cannot go in what $room (one sailing out of room()) has left, as a sentence; null when they fit.
     * Lines may be saved or not: CargoRate::line() makes one to ask about a kind.
     */
    public static function doesNotFit(array $room, iterable $lines): ?string
    {
        [$vehicles, $cargo] = collect($lines)->partition('category', 'vehicle');
        ['deck' => $deck, 'hold' => $hold] = $room;
        $over = fn (array $part, float $needed) => $needed > 0 && $part['left'] !== null && round($needed, 2) > $part['left'];
        // Inside a sentence "Light truck" is "light truck", but "SUV" stays "SUV"
        $named = fn (self $line) => preg_match('/^\p{Lu}{2}/u', $line->name) ? $line->name : lcfirst($line->name);
        // "this light truck weighs ", "these 3 vehicles weigh "
        $load = fn (Collection $of, string $kind, string $verb) => $of->sum('quantity') == 1
            ? "this {$named($of->first())} {$verb}s "
            : "these {$of->sum('quantity')} $kind $verb ";

        if ($vehicles->isNotEmpty()) {
            if (! $deck['spaces']['limit']) {
                return "{$room['ferry']} takes no vehicles.";
            }

            $heavy = $vehicles->sortByDesc('weight_kg')->first();

            if ($deck['heaviest'] !== null && $heavy->weight_kg > $deck['heaviest']) {
                return "{$room['ferry']} takes vehicles of up to " . self::amount($deck['heaviest']) . " kg each; one {$named($heavy)} weighs " . self::amount($heavy->weight_kg) . ' kg.';
            }

            if ($over($deck['spaces'], $needed = $vehicles->sum('spaces'))) {
                return $deck['spaces']['left'] > 0
                    ? 'The cargo deck has ' . self::amount($deck['spaces']['left']) . ($deck['spaces']['left'] == 1 ? ' space' : ' spaces') . ' left; ' . $load($vehicles, 'vehicles', 'need') . self::amount($needed) . '.'
                    : 'The cargo deck is full.';
            }

            if ($over($deck['kg'], $needed = $vehicles->sum('kg'))) {
                return 'The cargo deck has ' . self::amount($deck['kg']['left']) . ' kg left; ' . $load($vehicles, 'vehicles', 'weigh') . self::amount($needed) . ' kg.';
            }
        }

        if ($over($hold['items'], $needed = $cargo->sum('quantity'))) {
            return $hold['items']['left'] > 0
                ? 'The cargo hold has room for ' . self::amount($hold['items']['left']) . ($hold['items']['left'] == 1 ? ' more item' : ' more items') . ", not for $needed."
                : 'The cargo hold is full.';
        }

        if ($over($hold['kg'], $needed = $cargo->sum('kg'))) {
            return 'The cargo hold has ' . self::amount($hold['kg']['left']) . ' kg left; ' . $load($cargo, 'items', 'weigh') . self::amount($needed) . ' kg.';
        }

        return null;
    }

    /** What $room has left for these lines, as "9 deck spaces, 12,000 kg on the cargo deck, 40 items in the cargo hold"; '' without limits. */
    public static function left(array $room, iterable $lines): string
    {
        $kinds = collect($lines)->pluck('category');
        $say = fn (array $part, string $one, string $many) => $part['left'] === null ? null : self::amount($part['left']) . ' ' . ($part['left'] == 1 ? $one : $many);

        return implode(', ', array_filter([
            $kinds->contains('vehicle') ? $say($room['deck']['spaces'], 'deck space', 'deck spaces') : null,
            $kinds->contains('vehicle') ? $say($room['deck']['kg'], 'kg on the cargo deck', 'kg on the cargo deck') : null,
            $kinds->contains('cargo') ? $say($room['hold']['items'], 'item in the cargo hold', 'items in the cargo hold') : null,
            $kinds->contains('cargo') ? $say($room['hold']['kg'], 'kg in the cargo hold', 'kg in the cargo hold') : null,
        ]));
    }

    /** 1200 as "1,200" and 2.5 as "2.5". */
    public static function amount(float $number): string
    {
        return rtrim(rtrim(number_format($number, 2), '0'), '.');
    }

    /** Deck spaces of the whole line; 0 for cargo. */
    public function getSpacesAttribute(): float
    {
        return $this->category === 'vehicle' ? $this->quantity * ($this->deck_spaces ?? 1) : 0;
    }

    /** Weight of the whole line: what the customer declared, or the listed weight. 0 = not known. */
    public function getKgAttribute(): float
    {
        return $this->declared_kg ?? $this->quantity * $this->weight_kg;
    }

    /** Vehicles, however large, already holding deck space on a sailing (see Booking::scopeHolding). For what still fits, use room(). */
    public static function vehiclesOn(int $scheduleId): int
    {
        return (int) static::where('category', 'vehicle')
            ->whereHas('booking', fn ($query) => $query->where('schedule_id', $scheduleId)->holding())
            ->sum('quantity');
    }

    public function getTotalAttribute(): float
    {
        return $this->unit_price * $this->quantity;
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
