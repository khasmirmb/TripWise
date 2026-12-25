<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Social extends Model
{
    use HasFactory;

    /** The networks partials/socials has an icon for. */
    const NETWORKS = ['facebook', 'instagram', 'twitter', 'linkedin', 'google'];

    protected $fillable = ['name', 'url'];
}
