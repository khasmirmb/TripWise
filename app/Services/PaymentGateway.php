<?php

namespace App\Services;

use App\Mail\BookingConfirmation;
use App\Mail\ReturnBookingConfirmation;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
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
    /** Every method we know, on or off. What customers may choose is methods(). */
    const METHODS = ['gcash', 'paymaya', 'grab_pay', 'card'];

    /** The online methods switched on under Settings. */
    public static function methods(): array
    {
        return array_values(array_filter(self::METHODS, fn ($method) => Setting::get("pay_$method")));
    }

    /** May customers book now and pay at the port? */
    public static function counterOn(): bool
    {
        return Setting::get('pay_counter');
    }

    public static function serviceCharge(float $amount, string $method): float
    {
        return round($amount * config("services.payment.fees.$method", 0), 2);
    }

    public static function checkout(float $amount, string $method, array $metadata, string $successUrl, string $cancelUrl): object
    {
        // Better no checkout than one whose payment we could never confirm
        throw_unless(config('services.payment.webhook_secret'), \RuntimeException::class, 'Set PAYMENT_WEBHOOK_SECRET in .env to take online payments.');

        $id = 'cs_' . Str::random(24);

        $session = (object) [
            'id' => $id,
            'status' => 'pending',
            'amount' => round($amount, 2),
            'currency' => 'PHP',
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

        // As long as the booking keeps its places, so the demo cannot take money for a lapsed one
        Cache::put("checkout:$id", $session, now()->addMinutes(Booking::holdMinutes()));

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
     * Apply a paid checkout session to our records. Called by both the webhook and the
     * success redirect (whichever arrives first), so it must be safe to run twice.
     * Returns true when the customer has the trip they paid for. False means the session is
     * unpaid, or it is paid but the trip could not be given: that money is then on the
     * payments page as "Refund due", with the reason in the back-office messages.
     */
    public static function settle(object $session): bool
    {
        $meta = $session->metadata ?? null;

        if (($session->status ?? '') !== 'paid' || empty($session->payment_id) || empty($meta->payment_id)) {
            return false;
        }

        $asked = self::retrieve($session->id ?? null);
        $ledger = Schema::hasTable('payment_events'); // before it is migrated, only paymongo_id tells a replay
        $mails = [];

        $settled = DB::transaction(function () use ($session, $meta, $asked, $ledger, &$mails) {
            $mails = []; // this runs again after a deadlock
            $rebook = ($meta->type ?? '') === 'rebook';

            // Every lock before any plain read: on MySQL the first plain read fixes what the whole
            // transaction sees, and it must see what the transaction we waited for has committed.
            $payment = Payment::lockForUpdate()->find($meta->payment_id);
            // The departure booking is created first, the return booking (if any) second.
            $bookings = Booking::where('payment_id', $meta->payment_id)
                ->when($rebook, fn ($query) => $query->whereKey($meta->booking_id ?? 0))
                ->orderBy('id')->lockForUpdate()->get();
            $sailings = Schedules::whereKey($rebook ? ($meta->schedule_id ?? 0) : $bookings->pluck('schedule_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $ours = Payment::where('paymongo_id', $session->payment_id);

            if ((clone $ours)->exists() || ($ledger && DB::table('payment_events')->where('gateway_payment_id', $session->payment_id)->exists())) {
                return $ours->whereIn('payment_status', [Payment::REFUND_DUE, 'Refunded'])->doesntExist(); // seen before
            }
            if (! $ledger && ! $rebook && $payment?->payment_status === 'Paid') {
                Log::warning('Gateway payment for a booking that is already paid. Run the payment_events migration to tell a replay from a double payment.', ['gateway_payment_id' => $session->payment_id, 'payment_id' => $payment->id]);

                return true;
            }

            $unpaid = $payment && ! $payment->paymongo_id && in_array($payment->payment_status, ['Pending', 'Canceled'], true);
            $owed = $rebook ? $asked?->amount : $payment?->payment_amount;
            $matched = false;

            if ($bookings->isEmpty()) {
                $problem = 'There is no booking for this payment.';
            } elseif (! $asked || $asked->metadata != $meta) {
                $problem = 'It did not come from a checkout we opened for this booking.';
            } elseif (($session->currency ?? null) !== ($asked->currency ?? null) || round((float) ($session->amount ?? 0), 2) !== round((float) $owed, 2)) {
                $problem = 'The amount or currency is not what was owed (₱ ' . number_format($owed, 2) . ').';
            } elseif ($rebook) {
                $problem = $sailings->isEmpty() ? 'The new sailing no longer exists.' : $bookings[0]->rebookBlockedBecause($sailings->first());
            } elseif (! $unpaid) {
                $problem = 'This booking had already been paid for.';
            } else {
                $matched = true;
                $problem = self::noRoomBecause($bookings, $sailings);
            }

            // The booking's own payment row says "Refund due" when this is the money it was waiting for. Any
            // other money gets a row of its own, so a paid booking stays paid and the amount to return is exact.
            $refund = $problem ? self::refundDue($session, $problem, $bookings, $matched ? $payment : null) : null;

            if ($ledger) {
                DB::table('payment_events')->insert([
                    'gateway_payment_id' => $session->payment_id,
                    'payment_id' => $payment->id ?? $refund->id,
                    'type' => $rebook ? 'rebook' : 'booking',
                    'amount' => $session->amount ?? 0,
                    'problem' => $problem,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($refund) {
                return false;
            }

            if ($rebook) {
                $booking = $bookings[0];
                self::releaseSeats($booking); // they belong to the old schedule

                $payment->update([
                    'payment_amount' => $payment->payment_amount + $session->amount,
                    'service_total' => $payment->service_total + $session->amount,
                    // The row keeps the reference of the ticket's own payment, for a refund; the fee's is in payment_events
                ] + ($ledger ? [] : ['paymongo_id' => $session->payment_id]));
                $booking->update([
                    'schedule_id' => $meta->schedule_id,
                    'reference_number' => Booking::newReference(),
                ]);

                $mails[] = [$booking, BookingConfirmation::class];

                return true;
            }

            $payment->update(['payment_status' => 'Paid'] + self::receipt($session));

            foreach ($bookings as $i => $booking) {
                $booking->update(['status' => 'Paid']);
                $mails[] = [$booking, $i === 0 ? BookingConfirmation::class : ReturnBookingConfirmation::class];
            }

            return true;
        }, 3);

        // After commit, and never fatal: a mail outage must not undo a recorded payment.
        foreach ($mails as [$booking, $mailable]) {
            rescue(fn () => Mail::to($booking->contactPerson->email)->send(new $mailable($booking)));
        }

        return $settled;
    }

    private static function receipt(object $session): array
    {
        return [
            'payment_date' => \Carbon\Carbon::createFromTimestamp($session->paid_at ?? time(), 'Asia/Manila')->toDateString(), // reports count Manila days
            'payment_method' => ucfirst($session->method ?? 'unknown'),
            'paymongo_id' => $session->payment_id, // column predates the gateway swap; holds the gateway's payment id
        ];
    }

    /**
     * Why an unpaid trip cannot be given any more; null when it still can. A hold that ran out is
     * fine while there is room. One leg that fails refuses the whole trip: it was paid as one.
     */
    private static function noRoomBecause(Collection $bookings, Collection $sailings): ?string
    {
        $sailings->load('ferries.fares');

        foreach ($bookings as $booking) {
            $sailing = $sailings[$booking->schedule_id];
            $trip = "The {$sailing->departure_port} to {$sailing->arrival_port} sailing";

            if ($booking->status !== 'Pending') {
                return 'The booking was cancelled, or its time to pay had run out, before the money arrived.';
            }
            if (! $sailing->isOpen()) {
                return "$trip has left or was cancelled.";
            }

            $left = Schedules::seatsLeft(collect([$sailing]), $booking)[$sailing->id] ?? [];

            foreach ($booking->passengers->whereNull('seat_id')->countBy('accommodation') as $class => $count) {
                if (($left[$class] ?? 0) < $count) {
                    return "$trip no longer has $count $class seat(s) free.";
                }
            }

            if ($full = BookingCargo::doesNotFit(BookingCargo::room(collect([$sailing]), $booking)[$sailing->id], $booking->cargoLines())) {
                return "$trip has no room left for the vehicles or cargo. $full";
            }
        }

        return null;
    }

    /** Put money we received but cannot use on the payments page, and the reason in the messages. Returns its payment row. */
    private static function refundDue(object $session, string $problem, Collection $bookings, ?Payment $payment): Payment
    {
        $amount = $session->amount ?? 0;
        $currency = $session->currency ?? 'PHP';

        if ($payment) {
            $payment->update(['payment_status' => Payment::REFUND_DUE] + self::receipt($session));
            $bookings->each(fn ($booking) => self::releaseSeats($booking));
            Booking::whereKey($bookings->modelKeys())->update(['status' => 'Canceled']);
        } else {
            $payment = Payment::create(['payment_status' => Payment::REFUND_DUE] + self::receipt($session) + [
                'payment_amount' => $currency === 'PHP' ? $amount : 0, // the ledger is in pesos; the message has the real figure
                'depart_total' => 0, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0,
            ]);
        }

        Message::create([
            'email' => $bookings->first()?->contactPerson->email ?? config('mail.from.address'),
            'subject' => "Refund due: $currency " . number_format($amount, 2),
            'message' => "$problem\n\n"
                . "An online payment of $currency " . number_format($amount, 2) . " arrived that we could not use. Please refund it or arrange another sailing with the customer.\n"
                . "Gateway reference: {$session->payment_id}\n"
                . 'Booking: ' . ($bookings->pluck('reference_number')->join(', ') ?: 'none found'),
            'read' => false,
        ]);

        return $payment;
    }

    private static function releaseSeats(Booking $booking): void
    {
        foreach ($booking->passengers->whereNotNull('seat_id') as $passenger) {
            Seat::whereKey($passenger->seat_id)->update(['seat_status' => 'available']);
            $passenger->update(['seat_id' => null]);
        }
    }
}
