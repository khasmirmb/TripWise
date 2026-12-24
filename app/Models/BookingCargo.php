<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A vehicle or cargo line on one booking (one leg of the trip).
 */
class BookingCargo extends Model
{
    protected $table = 'booking_cargo';

    protected $fillable = ['booking_id', 'cargo_rate_id', 'name', 'category', 'unit_price', 'quantity', 'details'];

    /**
     * Vehicles already holding deck space on a sailing. Unpaid bookings count too:
     * they can still be paid at the port.
     */
    public static function vehiclesOn(int $scheduleId): int
    {
        return (int) static::where('category', 'vehicle')
            ->whereHas('booking', fn ($query) => $query->where('schedule_id', $scheduleId)->whereIn('status', ['Paid', 'Pending']))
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
