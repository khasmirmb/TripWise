<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Schedules extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'ferry_id',
        'departure_port',
        'arrival_port',
        'departure_date',
        'arrival_date',
        'departure_time',
        'arrival_time',
        'schedule_number',
        'schedule_status',
    ];

    // Relationship Has Many
    // Sailings that have not left yet, soonest first. Trip times are Manila time.
    public function scopeUpcoming($query)
    {
        $now = \Carbon\Carbon::now('Asia/Manila');

        return $query
            ->where(fn ($q) => $q
                ->where('departure_date', '>', $now->toDateString())
                ->orWhere(fn ($q) => $q
                    ->where('departure_date', $now->toDateString())
                    ->where('departure_time', '>', $now->toTimeString())))
            ->orderBy('departure_date')
            ->orderBy('departure_time');
    }

    public function seats()
    {
        return $this->hasMany(Seat::class, 'schedule_id', 'id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'schedule_id', 'id');
    }

    // Inverse Relationship
    public function ferries()
    {
        return $this->belongsTo(Ferries::class, 'ferry_id');
    }
}
