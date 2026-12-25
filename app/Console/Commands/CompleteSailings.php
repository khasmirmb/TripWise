<?php

namespace App\Console\Commands;

use App\Models\DiscountCheck;
use App\Models\Schedules;
use Illuminate\Console\Command;

class CompleteSailings extends Command
{
    protected $signature = 'app:complete-sailings';

    protected $description = 'Mark sailings that have arrived as Completed, and delete ID pictures that are no longer needed.';

    public function handle()
    {
        // Trip times are Manila time; arrival_date is already the next day for an overnight sailing
        $now = now('Asia/Manila');

        $completed = Schedules::where('schedule_status', 'In Progress')
            ->where(fn ($query) => $query
                ->where('arrival_date', '<', $now->toDateString())
                ->orWhere(fn ($query) => $query
                    ->where('arrival_date', $now->toDateString())
                    ->where('arrival_time', '<=', $now->toTimeString())))
            ->update(['schedule_status' => 'Completed']);

        $this->info("Completed {$completed} sailing(s).");

        $this->info('Deleted ' . rescue(fn () => DiscountCheck::purge(), 0) . ' ID picture(s) no longer needed.');
    }
}
