<?php

namespace Database\Seeders;

use App\Models\Schedules;
use App\Models\Seat as SeatModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Seat extends Seeder
{
    /**
     * Give every schedule that has no seats yet one seat per fare seat of its ferry,
     * numbered like AdminSeatController::createAllSeats (first letter of the class + counter).
     */
    public function run(): void
    {
        $now = now();

        DB::transaction(function () use ($now) {
            foreach (Schedules::doesntHave('seats')->with('ferries.fares')->get() as $schedule) {
                $seats = [];

                foreach ($schedule->ferries->fares as $fare) {
                    for ($i = 1; $i <= $fare->seats; $i++) {
                        $seats[] = [
                            'ferry_id' => $schedule->ferry_id,
                            'schedule_id' => $schedule->id,
                            'seat_number' => $fare->type[0] . $i,
                            'class' => $fare->type,
                            'seat_status' => 'available',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                // Chunked to stay under SQLite's bound-parameter limit
                foreach (array_chunk($seats, 100) as $chunk) {
                    SeatModel::insert($chunk);
                }
            }
        });
    }
}
