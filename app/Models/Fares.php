<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Fares extends Model
{
    use HasFactory;

    protected $fillable = ['ferry_id', 'type', 'price', 'seats', 'fare_image1', 'fare_image2', 'fare_image3'];
    
    // Inverse Relationship
    public function ferries()
    {
        return $this->belongsTo(Ferries::class, 'ferry_id');
    }
}