<?php

namespace App\Services;

use App\Mail\BookingConfirmation;
use App\Mail\ReturnBookingConfirmation;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Seat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Online payments (GCash / Maya / GrabPay / card).
 *
 * checkout(), retrieve() and cancel() are a built-in DEMO gateway: no real money moves,
 * sessions live in the cache and DemoGatewayController plays the provider's hosted page.
 * To go live, replace those three methods with calls to a real provider (PayMongo, Xendit...)
 * returning the same shape, and point the provider's webhook at route('booking.webhook').
 * Signature checking, settle() and the controllers stay as they are.
 */
class PaymentGateway
{
    const METHODS = ['gcash', 'paymaya', 'grab_pay', 'card'];

    public static function serviceCharge(float $amount, string $method): float
    {
        return round($amount * config("services.payment.fees.$method", 0), 2);
    }

    public static function checkout(float $amount, string $method, array $metadata, string $successUrl, string $cancelUrl): object
    {
        $id = 'cs_' . Str::random(24);

        $session = (object) [
            'id' => $id,
            'status' => 'pending',
            'amount' => round($amount, 2),
            'method' => $method,
            // Comes back on the webhook: how a payment is matched to our records
            // without relying on the customer's browser session.
            'metadata' => (object) $metadata,
            'payment_id' => null,
            'paid_at' => null,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'checkout_url' => route('gateway.show', $id),
        ];

        Cache::put("checkout:$id", $session, now()->addDay());

        return $session;
    }

    public static function retrieve(?string $id): ?object
    {
        return $id ? Cache::get("checkout:$id") : null;
    }

    public static function cancel(?string $id): void
    {
        if ($id) {
            Cache::forget("checkout:$id");
        }
    }

    /** Signature header for a webhook body: "t=<unix time>,v1=<HMAC-SHA256 of 't.body'>". */
    public static function sign(string $payload, ?int $time = null): string
    {
        $time ??= time();

        return "t=$time,v1=" . hash_hmac('sha256', "$time.$payload", (string) config('services.payment.webhook_secret'));
    }

    public static function validSignature(string $payload, ?string $header): bool
    {
        parse_str(str_replace(',', '&', (string) $header), $sig);

        return config('services.payment.webhook_secret')
            && ! empty($sig['t'])
            && abs(time() - (int) $sig['t']) <= 300 // a captured request cannot be replayed later
            && hash_equals(self::sign($payload, (int) $sig['t']), (string) $header);
    }

    /**
     * Apply a checkout session to our records. Called by both the webhook and the
     * success redirect (whichever arrives first), so it must be safe to run twice.
     * Returns false while the session is unpaid or is not one of ours.
     */
    public static function settle(object $session): bool
    {
        $meta = $session->metadata ?? null;

        if (($session->status ?? '') !== 'paid' || empty($session->payment_id) || empty($meta->payment_id)) {
            return false;
        }

        $mails = [];

        $settled = DB::transaction(function () use ($session, $meta, &$mails) {
            // Row lock: the webhook and the redirect can land at the same moment.
            $payment = Payment::lockForUpdate()->find($meta->payment_id);

            if (! $payment) {
                return false;
            }
            if ($payment->paymongo_id === $session->payment_id) {
                return true; // already settled
            }

            if (($meta->type ?? '') === 'rebook') {
                $booking = Booking::find($meta->booking_id ?? null);

                if (! $booking || $booking->payment_id != $payment->id) {
                    return false;
                }

                // The old seats belong to the old schedule: release them.
                foreach ($booking->passengers as $passenger) {
                    if ($passenger->seat_id) {
                        Seat::whereKey($passenger->seat_id)->update(['seat_status' => 'available']);
                        $passenger->update(['seat_id' => null]);
                    }
                }

                $payment->update([
                    'payment_amount' => $payment->payment_amount + $session->amount,
                    'service_total' => $payment->service_total + $session->amount,
                    'paymongo_id' => $session->payment_id,
                ]);
                $booking->update([
                    'schedule_id' => $meta->schedule_id,
                    'reference_number' => Booking::newReference(),
                ]);

                $mails[] = [$booking, BookingConfirmation::class];

                return true;
            }

            $payment->update([
                'payment_status' => 'Paid',
                'payment_date' => date('Y-m-d H:i:s', $session->paid_at ?? time()),
                'payment_method' => ucfirst($session->method ?? $payment->payment_method),
                'paymongo_id' => $session->payment_id, // column predates the gateway swap; holds the gateway's payment id
            ]);

            // The departure booking is created first, the return booking (if any) second.
            foreach ($payment->bookings()->orderBy('id')->get() as $i => $booking) {
                $booking->update(['status' => 'Paid']);
                $mails[] = [$booking, $i === 0 ? BookingConfirmation::class : ReturnBookingConfirmation::class];
            }

            return true;
        });

        // After commit, and never fatal: a mail outage must not undo a recorded payment.
        foreach ($mails as [$booking, $mailable]) {
            rescue(fn () => Mail::to($booking->contactPerson->email)->send(new $mailable($booking)));
        }

        return $settled;
    }
}
