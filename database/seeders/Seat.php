<?php

namespace Database\Seeders;

use App\Http\Controllers\AdminSeatController;
use App\Models\Schedules;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Seat extends Seeder
{
    /**
     * Give every schedule that has no seats yet one seat per fare seat of its ferry,
     * numbered the way new sailings are.
     */
    public function run(): void
    {
        DB::transaction(fn () => Schedules::doesntHave('seats')->with('ferries.fares')->get()->each(fn ($schedule) => AdminSeatController::fillSeats($schedule)));
    }
}
