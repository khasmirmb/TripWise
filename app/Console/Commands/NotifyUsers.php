<?php

namespace App\Console\Commands;

use App\Mail\TripNotification;
use App\Models\Booking;
use App\Models\Schedules;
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
        $limit = now('Asia/Manila')->addHours(3);

        // Not cancelled, not departed, leaving within 3 hours
        $sailings = Schedules::upcoming()
            ->where('schedule_status', 'In Progress')
            ->where('departure_date', '<=', $limit->toDateString())
            ->get()
            ->filter(fn ($schedule) => $schedule->departsAt()->lte($limit));

        foreach ($sailings as $schedule) {
            // A reminder older than this was for another sailing: the booking has been moved since
            $windowStart = $schedule->departsAt()->subHours(3)->utc();

            $due = Booking::where('schedule_id', $schedule->id)
                ->where('status', 'Paid')
                ->where(fn ($query) => $query->whereNull('notified_at')->orWhere('notified_at', '<', $windowStart));

            (clone $due)->with('contactPerson')->chunkById(100, function ($bookings) use ($due, $schedule) {
                foreach ($bookings as $booking) {
                    $this->remind($booking, $schedule, $due);
                }
            });
        }
    }

    private function remind(Booking $booking, Schedules $schedule, $due): void
    {
        $contact = $booking->contactPerson;

        if (! filter_var($contact?->email, FILTER_VALIDATE_EMAIL)) {
            $this->warn("Booking {$booking->reference_number} has no usable email address.");

            return;
        }

        // Claimed before sending, so a second run at the same moment cannot mail it twice
        if (! (clone $due)->whereKey($booking->id)->update(['notified_at' => now()])) {
            return;
        }

        try {
            Mail::to($contact->email)->send(new TripNotification($contact, $schedule));
        } catch (\Throwable $e) {
            // One failure must not stop the other reminders; it is retried on the next run
            report($e);
            Booking::whereKey($booking->id)->update(['notified_at' => $booking->notified_at]);
        }
    }
}
