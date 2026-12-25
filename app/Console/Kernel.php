<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();
        // A run killed half way (laptop closed) frees its overlap lock after 10 minutes, not the default 24 hours
        $schedule->command('app:notify-users')->everyMinute()->withoutOverlapping(10); //  This will notify user if their trip is coming
        $schedule->command('app:expire-bookings')->everyFiveMinutes()->withoutOverlapping(10);
        $schedule->command('app:complete-sailings')->everyFiveMinutes()->withoutOverlapping(10);
    }
    
    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
