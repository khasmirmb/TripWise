<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * What a customer can bring on a sailing besides passengers, its price per trip, and the room it takes:
 * deck spaces of a vehicle (a car is 1) and the weight of one piece.
 */
class CargoRate extends Model
{
    const CATEGORIES = ['vehicle' => 'Vehicles', 'cargo' => 'Cargo'];
    const MAX_PER_RATE = 5; // unless the rate has its own max_quantity
    const MAX_PER_BOOKING = 10;
    /** For `cargo.*.kg`: the weight of a whole line of loose cargo, if the customer knows it. */
    const KG_RULE = 'nullable|integer|min:1|max:100000';

    protected $fillable = ['name', 'category', 'price', 'is_active', 'deck_spaces', 'weight_kg', 'wheels', 'needs_plate', 'note', 'max_quantity'];

    protected $casts = ['is_active' => 'boolean', 'deck_spaces' => 'float'];

    /**
     * False until the cargo migration has been run: every page then leaves cargo out
     * instead of failing on a missing table.
     */
    public static function ready(): bool
    {
        static $ready = false;

        return $ready = $ready || Schema::hasTable('cargo_rates');
    }

    /** False until the cargo limits migration has been run: a vehicle is then one space, and nothing is weighed. */
    public static function hasLimits(): bool
    {
        static $ready = false;

        return $ready = $ready || Schema::hasColumn('cargo_rates', 'deck_spaces');
    }

    /** "2-wheeler"; '' for loose cargo. */
    public function type(): string
    {
        return $this->wheels() ? $this->wheels() . '-wheeler' : '';
    }

    public function needsPlate(): bool
    {
        return $this->category === 'vehicle' && ($this->attributes['needs_plate'] ?? true);
    }

    /** The most of this kind in one booking. */
    public function most(): int
    {
        return (int) ($this->attributes['max_quantity'] ?? self::MAX_PER_RATE);
    }

    /** Null for loose cargo. Not set: the name tells, and most vehicles have four. */
    public function wheels(): ?int
    {
        return $this->category !== 'vehicle' ? null : ($this->attributes['wheels'] ?? match (1) {
            preg_match('/tricycle|trike|3.?wheel/i', $this->name) => 3,
            preg_match('/motor|scooter|bike|bicycle|2.?wheel/i', $this->name) => 2,
            preg_match('/truck|bus|trailer|[68].?wheel|1\d.?wheel/i', $this->name) => 6,
            default => 4,
        });
    }

    /**
     * Checks lines typed on a form ([rate id => [quantity, details, kg]]) against the rates and limits, and
     * returns the ones asked for, ready for priced(). Errors are keyed `cargo` and `cargo.<id>.details`.
     */
    public static function selection(array $lines): array
    {
        $picked = collect($lines)->filter(fn ($line) => ($line['quantity'] ?? 0) > 0);

        if ($picked->isEmpty() || ! static::ready()) {
            return [];
        }

        $rates = static::where('is_active', true)->findMany($picked->keys());
        $errors = [];

        // Compared by id, not counted: the database would also match a key like "01" to rate 1
        if ($picked->keys()->diff($rates->modelKeys())->isNotEmpty()) {
            $errors['cargo'] = 'One of the selected vehicle or cargo options is no longer offered.';
        } elseif ($picked->sum('quantity') > self::MAX_PER_BOOKING) {
            $errors['cargo'] = 'A booking can carry at most ' . self::MAX_PER_BOOKING . ' vehicles and cargo items in total.';
        }

        foreach ($rates as $rate) {
            if (($picked[$rate->id]['quantity'] ?? 0) > $rate->most()) {
                $errors["cargo.{$rate->id}.quantity"] = "Up to {$rate->most()} in one booking: {$rate->name}.";
            }

            if ($rate->needsPlate() && blank($picked[$rate->id]['details'] ?? null)) {
                $errors["cargo.{$rate->id}.details"] = "Enter the plate number for: {$rate->name}.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $picked->map(fn ($line) => ['quantity' => (int) $line['quantity'], 'details' => $line['details'] ?? null]
            + (blank($line['kg'] ?? null) ? [] : ['kg' => (int) $line['kg']]))->all();
    }

    /**
     * The customer's selection ([rate id => [quantity, details, kg]], kept in the session) as
     * unsaved booking lines. Names, prices and sizes are read from the database here, never from the request.
     */
    public static function priced(?array $selection): Collection
    {
        if (! $selection || ! static::ready()) {
            return collect();
        }

        return static::where('is_active', true)->findMany(array_keys($selection))
            ->map(fn (self $rate) => $rate->line((int) $selection[$rate->id]['quantity'], $selection[$rate->id]['details'] ?? null, $selection[$rate->id]['kg'] ?? null))
            ->toBase();
    }

    /**
     * An unsaved booking line of this kind. Also the way to ask whether one more fits a sailing:
     * BookingCargo::doesNotFit($room[$sailing->id], [$rate->line()]).
     */
    public function line(int $quantity = 1, ?string $details = null, ?int $declaredKg = null): BookingCargo
    {
        return new BookingCargo([
            'cargo_rate_id' => $this->id,
            'name' => $this->name,
            'category' => $this->category,
            'unit_price' => $this->price,
            'quantity' => $quantity,
            'details' => $details,
        ] + (self::hasLimits() ? [
            'deck_spaces' => $this->deck_spaces,
            'weight_kg' => $this->weight_kg,
            'declared_kg' => $this->category === 'cargo' ? $declaredKg : null,
        ] : []));
    }
}
