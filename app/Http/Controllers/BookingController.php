<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\Fee;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Seat;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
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
            'checkout_id', 'cargo',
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

        $booking = Booking::where('reference_number', $request->input('booking_reference'))->first();

        // One message for both failures, so the form cannot be used to probe which references exist.
        if (! $booking || strcasecmp($booking->contactPerson->email, $request->input('email')) !== 0) {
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

        return $booking && hash_equals($booking->reference_number, (string) $reference) ? $booking : null;
    }

    /**
     * Schedules a booking may be moved to: same route and ferry (so the same fare), not yet departed.
     */
    private function rebookOptions(Booking $booking)
    {
        $current = $booking->schedule;
        $now = Carbon::now('Asia/Manila');

        return Schedules::where('departure_port', $current->departure_port)
            ->where('arrival_port', $current->arrival_port)
            ->where('ferry_id', $current->ferry_id)
            ->where(fn ($q) => $q
                ->where('departure_date', '>', $now->toDateString())
                ->orWhere(fn ($q) => $q
                    ->where('departure_date', $now->toDateString())
                    ->where('departure_time', '>', $now->toTimeString())))
            ->orderBy('departure_date')
            ->orderBy('departure_time');
    }

    /**
     * Seat selection for an existing booking.
     */
    public function bookingSeat($booking, $reference)
    {
        if (! $booking = $this->ownedBooking($booking, $reference)) {
            return back()->with('error', 'Booking not found.');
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
    public function bookingRebook($booking, $reference, $schedule)
    {
        if (! $booking = $this->ownedBooking($booking, $reference)) {
            return back()->with('error', 'Booking not found.');
        }

        if ($booking->schedule->schedule_number != $schedule) {
            return back()->with('error', 'Schedule Number not the same.');
        }

        $schedule = $booking->schedule;
        $sched_list = $this->rebookOptions($booking)->get();

        return view('manage.rebook', compact('booking', 'schedule', 'sched_list'));
    }

    /**
     * Rebooking: payment page for the rebooking fee.
     */
    public function processBooking(Request $request, $booking, $reference, $schedule)
    {
        $request->validate(['schedule' => 'required|integer']);

        if (! $booking = $this->ownedBooking($booking, $reference)) {
            return back()->with('error', 'Booking not found.');
        }

        if ($booking->schedule->schedule_number != $schedule) {
            return back()->with('error', 'Schedule Number not the same.');
        }

        $schedule = $this->rebookOptions($booking)->findOrFail($request->input('schedule'));
        $fee = Fee::firstOrNew();

        return view('manage.payment', compact('booking', 'schedule', 'fee'));
    }

    /**
     * Rebooking: hand off to the payment gateway for the fee.
     */
    public function processPayment(Request $request, $booking, $schedule)
    {
        $request->validate([
            'payment_method' => ['required', Rule::in(PaymentGateway::METHODS)],
            'reference' => 'required|string',
        ]);

        if (! $booking = $this->ownedBooking($booking, $request->input('reference'))) {
            return back()->with('error', 'Booking not found.');
        }

        // Otherwise paying just the rebooking fee would be the way to get an unpaid trip.
        if ($booking->status !== 'Paid') {
            return back()->with('error', 'Only paid bookings can be rebooked.');
        }

        if (! $schedule = $this->rebookOptions($booking)->find($schedule)) {
            return back()->with('error', 'Schedule not found.');
        }

        // The booking's vehicles move with it, so the new sailing needs deck space for them.
        $vehicles = $booking->cargoLines()->where('category', 'vehicle')->sum('quantity');

        if ($vehicles && BookingCargo::vehiclesOn($schedule->id) + $vehicles > $schedule->ferries->vehicle_capacity) {
            return back()->with('error', 'The vehicle deck on that sailing is full. Please choose another sailing.');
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

        session(['checkout_id' => $checkout->id, 'booking_id' => $booking->id]);

        return redirect()->away($checkout->checkout_url);
    }

    /**
     * Rebooking: the customer returns from the gateway.
     */
    public function rebookSuccess()
    {
        $checkout = PaymentGateway::retrieve(session('checkout_id'));

        // Normally the webhook has settled it already; this covers a late webhook.
        if (! $checkout || ! PaymentGateway::settle($checkout) || ! $booking = Booking::find(session('booking_id'))) {
            return redirect()->route('booking.manage.show')->with('error', 'The rebooking payment was not completed.');
        }

        // settle() issued a new reference number for the rebooked trip.
        return redirect()->route('booking.seats', ['booking' => $booking->id, 'reference' => $booking->reference_number]);
    }
}
