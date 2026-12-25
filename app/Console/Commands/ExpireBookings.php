<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Seat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireBookings extends Command
{
    protected $signature = 'app:expire-bookings';

    protected $description = 'Cancel unpaid bookings whose hold has run out (see Booking::heldUntil) and free their seats.';

    public function handle()
    {
        $cancelled = 0;

        // One payment covers the departure and the return leg, so work per payment.
        // A half-paid pair (staff edited one leg) is left for a person to sort out.
        $this->unpaid()
            ->whereHas('bookings', fn ($query) => $query->where('status', 'Pending'))
            ->whereDoesntHave('bookings', fn ($query) => $query->where('status', 'Paid'))
            ->select('id')
            ->chunkById(100, function ($payments) use (&$cancelled) {
                foreach ($payments as $payment) {
                    // One bad record must not stop the rest
                    $cancelled += rescue(fn () => $this->expire($payment->id), 0);
                }
            });

        $this->info("Cancelled {$cancelled} unpaid booking(s).");
    }

    /** Payments no money has come in for: not paid, refunded, or waiting for a refund. */
    private function unpaid()
    {
        return Payment::whereIn('payment_status', ['Pending', 'Canceled'])->whereNull('paymongo_id');
    }

    /** Returns how many bookings were cancelled. */
    private function expire(int $paymentId): int
    {
        return DB::transaction(function () use ($paymentId) {
            // The same row PaymentGateway::settle() locks first: whoever is second sees the other's result
            $payment = $this->unpaid()->lockForUpdate()->find($paymentId);
            $bookings = Booking::with('schedule', 'payment')->where('payment_id', $paymentId)->lockForUpdate()->get();
            $pending = $bookings->where('status', 'Pending');

            if (! $payment || $bookings->contains('status', 'Paid')
                || ! $pending->contains(fn ($booking) => $booking->heldUntil()->lte(now()))) {
                return 0;
            }

            $seated = Passenger::whereIn('booking_id', $pending->pluck('id'))->whereNotNull('seat_id')->lockForUpdate()->get();
            Passenger::whereKey($seated->modelKeys())->update(['seat_id' => null]);
            Seat::whereKey($seated->pluck('seat_id'))->update(['seat_status' => 'available']);

            $payment->update(['payment_status' => 'Canceled']);

            return Booking::whereKey($pending->modelKeys())->update(['status' => 'Canceled']);
        }, 3);
    }
}
