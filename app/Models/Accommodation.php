<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Accommodation extends Model
{
    use HasFactory;

    protected $fillable = ['acc_type'];

    /** Where a class is stored by its name: table => column. */
    const USED_IN = ['fares' => 'type', 'seats' => 'class', 'passengers' => 'accommodation'];

    public static function isUsed(string $name): bool
    {
        foreach (self::USED_IN as $table => $column) {
            if (DB::table($table)->where($column, $name)->exists()) {
                return true;
            }
        }

        return false;
    }
}
