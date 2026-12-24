<?php

namespace App\Console\Commands;

use App\Mail\TripNotification;
use App\Models\Booking;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

// Requires a deployment
// Notify Users if there's a trip 3 hours before the departure.
class NotifyUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:notify-users';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send notifications to users 3 hours before their voyage.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Schedule dates and times are Manila local time (see SchedulesController::search)
        $now = Carbon::now('Asia/Manila');

        // Paid, not yet reminded, sailing today or tomorrow; the exact 3 hour window is checked below
        $bookings = Booking::with(['schedule', 'contactPerson'])
            ->where('status', 'Paid')
            ->whereNull('notified_at')
            ->whereHas('schedule', function ($query) use ($now) {
                $query->where('schedule_status', 'In Progress')
                    ->whereBetween('departure_date', [$now->toDateString(), $now->copy()->addDay()->toDateString()]);
            })
            ->get();

        foreach ($bookings as $booking) {
            $schedule = $booking->schedule;
            $departure = Carbon::parse($schedule->departure_date . ' ' . $schedule->departure_time, 'Asia/Manila');

            // Skip trips that already left and trips more than 3 hours away
            if ($departure->lte($now) || $departure->gt($now->copy()->addHours(3))) {
                continue;
            }

            try {
                Mail::to($booking->contactPerson->email)->send(new TripNotification($booking->contactPerson, $schedule));
            } catch (\Throwable $e) {
                // One bad address must not stop the other reminders; it is retried on the next run
                report($e);
                continue;
            }

            $booking->update(['notified_at' => now()]);
        }
    }
}
