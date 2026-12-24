<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Passenger extends Model
{
    use HasFactory;

    protected $table = 'passengers';

    protected $fillable = ['booking_id', 'first_name', 'middle_name', 'last_name', 'birthdate', 'gender', 'accommodation', 'seat_id', 'discount_type'];

    // Inverse Relationship
    public function booking()
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }
    // Inverse Relationship
    public function seat()
    {
        return $this->belongsTo(Seat::class, 'seat_id');
    }
}
