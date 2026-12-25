<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Fares extends Model
{
    use HasFactory;

    protected $fillable = ['ferry_id', 'type', 'price', 'seats', 'fare_image1', 'fare_image2', 'fare_image3'];

    /** Why this class cannot be taken off its ferry, or null when no coming sailing sells it or carries its passengers. */
    public function deleteProblem(): ?string
    {
        $sailings = $this->ferries->schedules()->upcoming()->whereHas('seats', fn ($q) => $q->where('class', $this->type))->count();

        if ($sailings) {
            return "{$sailings} upcoming " . ($sailings === 1 ? 'sailing sells' : 'sailings sell') . " {$this->type} seats, so this class has to stay until they have left.";
        }

        // By date alone: passengers of a canceled sailing still rebook into their class
        $passengers = Passenger::where('accommodation', $this->type)
            ->whereHas('booking', fn ($q) => $q
                ->whereIn('status', ['Paid', 'Pending'])
                ->whereHas('schedule', fn ($q) => $q
                    ->where('ferry_id', $this->ferry_id)
                    ->where('departure_date', '>=', now('Asia/Manila')->toDateString())))
            ->count();

        return $passengers
            ? "{$passengers} " . ($passengers === 1 ? 'passenger is' : 'passengers are') . " booked in {$this->type} on upcoming sailings, so this class has to stay."
            : null;
    }

    // Inverse Relationship
    public function ferries()
    {
        return $this->belongsTo(Ferries::class, 'ferry_id');
    }
}