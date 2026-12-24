<?php

namespace Database\Seeders;

use App\Models\Ferries;
use App\Models\Schedules;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Sched extends Seeder
{
    // How many days of sailings to create, starting today
    private const DAYS = 30;

    /**
     * Daily return sailings out of Zamboanga for every demo ferry.
     * Rows are built the way AdminScheduleController::createSchedule builds them.
     */
    public function run(): void
    {
        $hub = 'Zamboanga Port';

        // ferry => [other port, leave hub, arrive, leave other port, arrive back at hub]
        $routes = [
            'MV Nami' => ['Isabela Port', '10:00', '11:30', '16:00', '17:30'],
            'MV Anata' => ['Lamitan Port', '08:00', '10:00', '14:00', '16:00'],
            'MV Angela' => ['Jolo Port', '06:00', '14:00', '18:00', '02:00'],
        ];

        // The trip search compares against Manila time, so "today" is Manila's today
        $today = Carbon::today('Asia/Manila');
        $number = 100000;

        DB::transaction(function () use ($hub, $routes, $today, &$number) {
            foreach ($routes as $ferryName => [$port, $out, $outArrive, $back, $backArrive]) {
                $ferryId = Ferries::where('name', $ferryName)->firstOrFail()->id;

                for ($day = 0; $day < self::DAYS; $day++) {
                    $date = $today->copy()->addDays($day);

                    foreach ([[$hub, $port, $out, $outArrive], [$port, $hub, $back, $backArrive]] as [$from, $to, $departs, $arrives]) {
                        Schedules::create([
                            'ferry_id' => $ferryId,
                            'departure_port' => $from,
                            'arrival_port' => $to,
                            'departure_date' => $date->format('Y-m-d'),
                            // Arriving "earlier" than leaving means the ferry docks the next day
                            'arrival_date' => ($arrives < $departs ? $date->copy()->addDay() : $date)->format('Y-m-d'),
                            'departure_time' => $departs,
                            'arrival_time' => $arrives,
                            'schedule_number' => 'S-' . ++$number,
                        ]);
                    }
                }
            }
        });
    }
}
