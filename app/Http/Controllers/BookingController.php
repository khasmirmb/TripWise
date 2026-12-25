<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\Fee;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Seat;
use App\Services\PaymentGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    /**
     * Start a new booking: show the trip search with a clean session.
     */
    public function index(): View
    {
        session()->forget([
            'payment_id', 'contact_person_id', 'depart_book_id', 'return_book_id',
            'ret_total', 'totalDiscount', 'dep_total', 'total_amount', 'service_charge',
            'contactPerson', 'passengers', 'trip_type', 'origin', 'destination', 'passenger',
            'depart_date', 'return_date',
            'dep_sched_id', 'dep_sched_type', 'dep_sched_price',
            'ret_sched_id', 'ret_sched_type', 'ret_sched_price',
            'dep_classes', 'ret_classes', 'checkout_id', 'cargo', 'id_checks',
        ]);

        return view('booking.index', ['ports' => Ports::all()]);
    }

    /**
     * Manage booking: the "find my booking" form.
     */
    public function manageBooking()
    {
        session()->forget(['booking', 'booking_id', 'checkout_id']);

        return view('manage.index');
    }

    /**
     * Find a booking by reference number + contact email.
     */
    public function findBooking(Request $request)
    {
        $request->validate([
            'booking_reference' => 'required|string',
            'email' => 'required|email',
        ]);

        $booking = Booking::findByReference($request->input('booking_reference'));

        // One message for both failures, so the form cannot be used to probe which references exist.
        if (! $booking || strcasecmp(trim((string) $booking->contactPerson?->email), $request->input('email')) !== 0) {
            return redirect()->back()->withInput()->with('error', 'No booking matches that reference number and email.');
        }

        return view('manage.manage', compact('booking'));
    }

    /**
     * The reference number is the customer's proof that a booking is theirs.
     */
    private function ownedBooking($id, $reference): ?Booking
    {
        $booking = Booking::find($id);

        return $booking?->matchesReference((string) $reference) ? $booking : null;
    }

    // Not back(): the page before may be opened by the same outdated reference, and would loop
    private function notFound()
    {
        return redirect()->route('booking.manage.show')->with('error', 'Booking not found. Please look it up again with its current reference number.');
    }

    /**
     * Sailings a booking may be moved to right now, one month at a time: Booking::rebookBlockedBecause() decides.
     * `months` counts every sailing of the route by 'Y-m', with room or not. Without a month asked for, it is the
     * first one with room, from the month of the present sailing on.
     */
    private function rebookOptions(Booking $booking, ?string $asked): array
    {
        $options = ['months' => collect(), 'month' => null, 'sched_list' => collect(), 'seatsLeft' => []];

        if ($booking->rebookBlockedBecause()) {
            return $options;
        }

        $present = substr($booking->schedule->departure_date, 0, 7);
        $route = Schedules::openOnline()
            ->where('departure_port', $booking->schedule->departure_port)
            ->where('arrival_port', $booking->schedule->arrival_port)
            ->where('ferry_id', $booking->schedule->ferry_id)
            ->whereKeyNot($booking->schedule_id);
        $options['months'] = $months = (clone $route)->pluck('departure_date')->countBy(fn ($date) => substr($date, 0, 7));

        [$earlier, $later] = $months->keys()->partition(fn ($month) => $month < $present);
        $try = $months->has((string) $asked) ? [$asked] : $later->concat($earlier->reverse());

        foreach ($try as $month) {
            $sailings = (clone $route)->with('ferries.fares')->whereBetween('departure_date', ["$month-01", date('Y-m-t', strtotime("$month-01"))])->get();
            $seatsLeft = Schedules::seatsLeft($sailings);
            $room = BookingCargo::room($sailings);
            $open = $sailings->filter(fn ($sailing) => ! $booking->rebookBlockedBecause($sailing, $seatsLeft, $room))->values();

            if ($open->isNotEmpty() || ! $options['month']) {
                $options = ['month' => $month, 'sched_list' => $open, 'seatsLeft' => $seatsLeft] + $options;
            }
            if ($open->isNotEmpty()) {
                break;
            }
        }

        return $options;
    }

    /**
     * Booking::rebookBlockedBecause(), and what Settings closes to customers. Those two are not in there:
     * a fee that was already being paid must still settle.
     */
    private function blockedBecause(Booking $booking, ?Schedules $to = null): ?string
    {
        return $booking->rebookBlockedBecause($to) ?? match (true) {
            ! PaymentGateway::methods() => 'The rebooking fee cannot be paid online right now. Please ask at the port ticket counter to move your trip.',
            $to && ! $to->isOpenOnline() => 'Online booking for that sailing has closed. Please choose another sailing.',
            default => null,
        };
    }

    /**
     * Seat selection for an existing booking.
     */
    public function bookingSeat($booking, $reference)
    {
        if (! $booking = $this->ownedBooking($booking, $reference)) {
            return $this->notFound();
        }

        $payment = $booking->payment;
        $contact = $booking->contactPerson;
        $passengers = $booking->passengers;
        $schedule = $booking->schedule;
        $ferry = $schedule->ferries;

        $seats = Seat::where('schedule_id', $schedule->id)
            ->whereIn('class', $passengers->pluck('accommodation'))
            ->get();

        return view('manage.seat', compact('booking', 'payment', 'contact', 'passengers', 'schedule', 'ferry', 'seats'));
    }

    /**
     * Rebooking: choose a new schedule.
     */
    public function bookingRebook(Request $request, $booking, $reference, $schedule)
    {
        $booking = $this->ownedBooking($booking, $reference);

        if (! $booking || $booking->schedule->schedule_number != $schedule) {
            return $this->notFound();
        }

        $schedule = $booking->schedule;
        $month = $request->query('month');
        $blocked = $this->blockedBecause($booking); // why nothing is on offer, when it is the booking itself

        return view('manage.rebook', compact('booking', 'schedule', 'blocked') + $this->rebookOptions($booking, is_string($month) ? $month : null));
    }

    /**
     * Rebooking: payment page for the rebooking fee.
     */
    public function processBooking(Request $request, $booking, $reference, $schedule)
    {
        $request->validate(['schedule' => 'required|integer']);

        $booking = $this->ownedBooking($booking, $reference);

        if (! $booking || $booking->schedule->schedule_number != $schedule) {
            return $this->notFound();
        }

        $schedule = Schedules::findOrFail($request->input('schedule'));

        if ($blocked = $this->blockedBecause($booking, $schedule)) {
            // Back to the list, which shows only the sailings still possible
            return redirect()->route('booking.rebook', [$booking->id, $booking->reference_number, $booking->schedule->schedule_number])
                ->with('error', $blocked);
        }

        $fee = Fee::firstOrNew();

        return view('manage.payment', compact('booking', 'schedule', 'fee'));
    }

    /**
     * Rebooking: hand off to the payment gateway for the fee.
     */
    public function processPayment(Request $request, $booking, $schedule)
    {
        $request->validate([
            'payment_method' => ['required', Rule::in(PaymentGateway::methods())],
            'reference' => 'required|string',
        ], ['payment_method.in' => 'That way to pay is not available right now. Please choose another one.']);

        if (! $booking = $this->ownedBooking($booking, $request->input('reference'))) {
            return $this->notFound();
        }

        // Locked, so a seat sale or a boarding scan under way finishes before this looks.
        // Booking before sailing, the order PaymentGateway::settle() locks them in.
        [$schedule, $blocked] = DB::transaction(function () use ($booking, $schedule) {
            $locked = Booking::lockForUpdate()->find($booking->id);
            $to = Schedules::lockForUpdate()->find($schedule);

            return [$to, $to && $locked ? $this->blockedBecause($locked, $to) : 'That sailing is no longer available. Please choose another sailing.'];
        });

        if ($blocked) {
            return back()->with('error', $blocked);
        }

        $method = $request->input('payment_method');
        $fee = (float) Fee::firstOrNew()->rebooking_fee;

        // Nothing changes on the booking until the gateway confirms the fee was paid (see PaymentGateway::settle).
        $checkout = PaymentGateway::checkout(
            $fee + PaymentGateway::serviceCharge($fee, $method),
            $method,
            ['type' => 'rebook', 'payment_id' => $booking->payment_id, 'booking_id' => $booking->id, 'schedule_id' => $schedule->id],
            route('booking.rebook.success'),
            route('booking.manage.show'),
        );

        session(['checkout_id' => $checkout->id]);

        return redirect()->away($checkout->checkout_url);
    }

    /**
     * Rebooking: the customer returns from the gateway.
     */
    public function rebookSuccess()
    {
        $checkout = PaymentGateway::retrieve(session('checkout_id'));

        if (($checkout->metadata->type ?? '') !== 'rebook' || $checkout->status !== 'paid') {
            return redirect()->route('booking.manage.show')->with('error', 'The rebooking payment was not completed.');
        }

        // Normally the webhook has settled it already; this covers a late webhook.
        $settled = PaymentGateway::settle($checkout);
        $booking = Booking::find($checkout->metadata->booking_id);

        // The sailing can fill up, or the ticket be used, while the customer is at the gateway
        if (! $settled || $booking?->schedule_id != $checkout->metadata->schedule_id) {
            return redirect()->route('booking.manage.show')
                ->with('error', 'Your payment was received, but your booking could not be moved to that sailing. Your trip has not changed. Please contact us about your payment.');
        }

        // settle() issued a new reference number for the rebooked trip.
        return redirect()->route('booking.seats', ['booking' => $booking->id, 'reference' => $booking->reference_number]);
    }
}
