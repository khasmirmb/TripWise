<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    protected $table = 'bookings';

    protected $fillable = ['schedule_id', 'contact_person_id', 'payment_id', 'trip_type', 'status', 'reference_number', 'notified_at'];

    protected $casts = ['notified_at' => 'datetime'];

    public static function newReference(): string
    {
        do {
            $reference = \Illuminate\Support\Str::random(4) . '-' . \Illuminate\Support\Str::random(11);
        } while (static::where('reference_number', $reference)->exists());

        return $reference;
    }

    // Relationship has many
    public function passengers()
    {
        return $this->hasMany(Passenger::class, 'booking_id', 'id');
    }

    public function cargo()
    {
        return $this->hasMany(BookingCargo::class);
    }

    /** Vehicles and cargo on this booking; empty until the cargo migration has been run. */
    public function cargoLines()
    {
        return CargoRate::ready() ? $this->cargo : collect();
    }

    // Inverse relationships
    public function schedule()
    {
        return $this->belongsTo(Schedules::class, 'schedule_id');
    }

    public function contactPerson()
    {
        return $this->belongsTo(ContactPerson::class, 'contact_person_id');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
