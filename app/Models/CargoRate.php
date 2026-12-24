<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What a customer can bring on a sailing besides passengers, and its price per trip.
 */
class CargoRate extends Model
{
    const CATEGORIES = ['vehicle' => 'Vehicles', 'cargo' => 'Cargo'];
    const MAX_PER_RATE = 5;
    const MAX_PER_BOOKING = 10;

    protected $fillable = ['name', 'category', 'price', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /**
     * False until the cargo migration has been run: every page then leaves cargo out
     * instead of failing on a missing table.
     */
    public static function ready(): bool
    {
        static $ready = false;

        return $ready = $ready || Schema::hasTable('cargo_rates');
    }

    /**
     * The customer's selection ([rate id => [quantity, details]], kept in the session) as
     * unsaved booking lines. Names and prices are read from the database here, never from the request.
     */
    public static function priced(?array $selection): Collection
    {
        if (! $selection || ! static::ready()) {
            return collect();
        }

        return static::where('is_active', true)->findMany(array_keys($selection))
            ->map(fn (self $rate) => new BookingCargo([
                'cargo_rate_id' => $rate->id,
                'name' => $rate->name,
                'category' => $rate->category,
                'unit_price' => $rate->price,
                'quantity' => (int) $selection[$rate->id]['quantity'],
                'details' => $selection[$rate->id]['details'] ?? null,
            ]))
            ->toBase();
    }
}
