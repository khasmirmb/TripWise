<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Seat;
use App\Services\PaymentGateway;
use Illuminate\Http\Request;

class PaymentMethod extends Controller
{
    // The in-progress booking form; dropped once the booking is stored.
    // The *_book_id keys stay: seat selection and the ticket PDF use them as proof of ownership.
    private const FORM_KEYS = [
        'ret_total', 'totalDiscount', 'dep_total', 'total_amount', 'service_charge',
        'contactPerson', 'passengers', 'trip_type', 'origin', 'destination', 'passenger',
        'depart_date', 'return_date', 'dep_sched_type', 'dep_sched_price', 'ret_sched_type', 'ret_sched_price', 'dep_classes', 'ret_classes', 'cargo', 'id_checks',
    ];

    /**
     * Booking saved for over-the-counter payment: show the confirmation.
     */
    public function OTCBooking(Request $request)
    {
        if (! $trip = $this->tripFromSession()) {
            return redirect()->route('booking.search.show');
        }
        if ($trip['payment']->payment_method !== 'Otc') {
            return redirect()->route('booking.online'); // not to be paid at the port
        }

        $request->session()->forget(self::FORM_KEYS);

        return view('booking.complete', $trip);
    }

    /**
     * Payment gateway webhook: the source of truth for "this booking was paid".
     * It carries no session or CSRF token; the signature is what authenticates it.
     */
    public function handleWebhook(Request $request)
    {
        $payload = $request->getContent();

        abort_unless(PaymentGateway::validSignature($payload, $request->header('X-Gateway-Signature')), 401);

        $event = json_decode($payload);

        if (($event->type ?? '') === 'checkout.paid' && is_object($event->data ?? null)) {
            PaymentGateway::settle($event->data);
        }

        // Always 2xx for a verified event so the gateway does not keep retrying.
        return response()->json(['received' => true]);
    }

    /**
     * The customer returns from the gateway.
     */
    public function paymentSuccess()
    {
        $checkout = PaymentGateway::retrieve(session('checkout_id'));

        // Normally the webhook has settled it already; this covers a late webhook.
        if (! $checkout || ! PaymentGateway::settle($checkout)) {
            if (($checkout->status ?? '') === 'paid') {
                return $this->refundNotice($checkout->payment_id);
            }

            return redirect()->route('booking.payment.show')
                ->withErrors(['payment_method' => 'Your payment has not been completed yet.']);
        }

        return redirect()->route('booking.online');
    }

    /** Paid, but the trip could not be given (see PaymentGateway::settle). Not back to the payment page: they would pay again. */
    private function refundNotice(string $reference)
    {
        return redirect()->route('booking.manage.show')->with('error', "We received your payment, but this trip can no longer be booked, so you do not have a ticket. We owe you a refund: contact us and quote payment reference {$reference}.");
    }

    /**
     * Paid online: let the passengers choose their seats.
     */
    public function OnlinePaymentBooking(Request $request)
    {
        if (! $trip = $this->tripFromSession()) {
            return redirect()->route('booking.search.show');
        }
        if ($trip['payment']->payment_status === Payment::REFUND_DUE) {
            return $this->refundNotice($trip['payment']->paymongo_id);
        }
        if ($trip['payment']->payment_status !== 'Paid') {
            return redirect()->route('booking.payment.show');
        }

        $request->session()->forget(self::FORM_KEYS);

        $seats = fn (?Booking $booking) => $booking
            ? Seat::where('schedule_id', $booking->schedule_id)
                ->whereIn('class', $booking->passengers->pluck('accommodation'))
                ->get()
            : null;

        return view('booking.seating', $trip + [
            'departSeats' => $seats($trip['departBooking']),
            'returnSeats' => $seats($trip['returnBooking']),
        ]);
    }

    /**
     * The booking(s) this browser session just made, in the shape the views expect.
     */
    private function tripFromSession(): ?array
    {
        $departBooking = Booking::with('passengers', 'schedule.ferries', 'payment', 'contactPerson')->find(session('depart_book_id'));

        if (! $departBooking) {
            return null;
        }

        $returnBooking = Booking::with('passengers', 'schedule.ferries')->find(session('return_book_id'));

        return [
            'payment' => $departBooking->payment,
            'contactPerson' => $departBooking->contactPerson,
            'departBooking' => $departBooking,
            'depSchedData' => $departBooking->schedule,
            'departFerry' => $departBooking->schedule->ferries,
            'departPassengers' => $departBooking->passengers,
            'returnBooking' => $returnBooking,
            'retSchedData' => $returnBooking?->schedule,
            'returnFerry' => $returnBooking?->schedule->ferries,
            'returnPassengers' => $returnBooking?->passengers ?? [],
            'paymentId' => $departBooking->payment_id,
            'contactPersonId' => $departBooking->contact_person_id,
            'departBookId' => $departBooking->id,
            'returnBookId' => $returnBooking?->id,
        ];
    }
}
