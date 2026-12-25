<?php

namespace App\Http\Controllers;

use App\Livewire\BookingsTable;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\Fee;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminBookingController extends Controller
{
    public function editBookingForm($booking)
    {
        $booking = Booking::with('schedule.ferries.fares', 'payment.bookings.schedule', 'contactPerson', 'passengers')->find($booking);

        if (!$booking) {
            return redirect()->route('admin.booking')->with('error', 'Booking not found.');
        }

        $schedule = $booking->schedule;

        // Same vessel and route, so the same fares: moving only costs the rebooking fee
        $schedules = Schedules::with('ferries.fares')->upcoming()
            ->where('schedule_status', 'In Progress')
            ->where('departure_port', $schedule->departure_port)
            ->where('arrival_port', $schedule->arrival_port)
            ->where('ferry_id', $schedule->ferry_id)
            ->whereKeyNot($schedule->id)
            ->orderBy('departure_date')->orderBy('departure_time')
            ->limit(60) // shortcut: the next 60 sailings, add a date filter when people rebook further ahead
            ->get();
        $seatsLeft = Schedules::seatsLeft($schedules);
        $needed = $booking->passengers->countBy('accommodation');

        // Passengers and their seats are handled by the BookingSeats Livewire component
        return view('admin.bookings.crud.edit-booking', [
            'booking' => $booking,
            'schedules' => $schedules->filter(fn ($option) => $needed->every(fn ($count, $class) => ($seatsLeft[$option->id][$class] ?? 0) >= $count)),
            'seatsLeft' => $seatsLeft,
            'fee' => Fee::firstOrNew(),
            'readOnly' => BookingsTable::readOnly($booking),
        ]);
    }

    // Update Booking
    public function updateBooking(Request $request, $bookingId)
    {
        $found = Booking::findOrFail($bookingId);

        // Only what is sent changes: "Cancel booking" sends a status and nothing else
        $data = $request->validate([
            'booking-status' => 'sometimes|required|in:Pending,Canceled,Paid',
            'payment-method' => 'sometimes|required|in:otc,gcash,paymaya,card,grab_pay',
            'payment-date' => 'sometimes|nullable|date|before_or_equal:' . now('Asia/Manila')->toDateString(),
            'schedule' => 'sometimes|required|integer|exists:schedules,id',
            'contact-name' => 'sometimes|required|string|max:255',
            'contact-email' => 'sometimes|required|email|max:255',
            // An older number in another form stays valid until it is changed
            'contact-phone' => ['sometimes', 'required', 'string', 'max:255', ...($request->input('contact-phone') === $found->contactPerson?->phone ? [] : ['regex:/^09\d{9}$/'])],
            'contact-address' => 'sometimes|required|string|max:255',
        ], [
            'schedule.*' => 'Choose a sailing from the list.',
            'contact-phone.regex' => 'Use an 11-digit mobile number that starts with 09.',
            'payment-date.before_or_equal' => 'The payment date cannot be in the future.',
        ]);

        $refuse = fn (string $field, string $why) => throw ValidationException::withMessages([$field => $why]);

        $done = DB::transaction(function () use ($request, $found, $data, $refuse) {
            // Locks before any plain read, payment first like PaymentGateway::settle(): whoever is second sees the
            // other's result. The sailings are locked so two bookings cannot both take the last places.
            $payment = Payment::lockForUpdate()->findOrFail($found->payment_id);
            $legs = Booking::where('payment_id', $payment->id)->orderBy('id')->lockForUpdate()->get();
            $booking = $legs->firstWhere('id', $found->id);
            $sailings = Schedules::whereKey($legs->pluck('schedule_id')->push($data['schedule'] ?? $booking->schedule_id)->unique())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $legs->load(['passengers' => fn ($query) => $query->lockForUpdate(), 'schedule.ferries.fares', 'contactPerson']);

            $was = $booking->status;
            $status = $data['booking-status'] ?? $was;
            $method = $data['payment-method'] ?? strtolower($payment->payment_method);
            $target = $sailings[$data['schedule'] ?? $booking->schedule_id];
            $moving = $target->id !== $booking->schedule->id;
            $fee = $moving ? (float) Fee::firstOrNew()->rebooking_fee : 0.0;

            $restatus = $status !== $was;
            $dated = $payment->payment_date ? Carbon::parse($payment->payment_date)->toDateString() : null;
            $newDate = isset($data['payment-date']) ? Carbon::parse($data['payment-date'])->toDateString() : $dated;
            $newPayment = $method !== strtolower($payment->payment_method) || $newDate !== $dated;

            // Money we owe back or gave back is closed: only cancelling is left, and that keeps the refund record
            $refunded = in_array($payment->payment_status, [Payment::REFUND_DUE, 'Refunded'], true);
            $wasPaid = ! $refunded && in_array('Paid', [$was, $payment->payment_status], true);

            // Undoing or rewriting money already recorded is for whoever may refund.
            // Otherwise a clerk could take cash, cancel the booking and keep it.
            abort_if($wasPaid && ($restatus || $newPayment) && ! $request->user()->can('refunds'), 403, 'Ask a supervisor: your role cannot change or cancel a recorded payment.');
            abort_if($fee > 0 && ! $request->user()->can('collect'), 403, 'Your role cannot charge the rebooking fee.');

            if ($refunded && ($newPayment || $moving || ($restatus && $status !== 'Canceled'))) {
                $refuse('booking-status', 'The money for this booking was refunded or is waiting to be. Make a new booking.');
            }
            if ($was === 'Canceled' && $restatus) {
                $refuse('booking-status', 'A cancelled booking gave its places away. Make a new booking.');
            }
            // Money is taken at the counter on the Payments page only (App\Services\CashDesk)
            if (! $wasPaid && ($newPayment || ($restatus && $status === 'Paid'))) {
                $refuse('booking-status', 'Take the payment on the Payments page.');
            }

            // One payment covers both legs of a round trip, so it always changes for both
            $changed = $restatus || $newPayment ? $legs : collect([$booking]);

            if ($changed->contains(fn ($leg) => BookingsTable::readOnly($leg))) {
                $refuse('booking-status', 'This trip has departed or boarding has started. Only an administrator can change it.');
            }
            if ($payment->paymongo_id && (($restatus && $status === 'Pending') || $newPayment)) {
                $refuse($newPayment ? 'payment-method' : 'booking-status', 'This booking was paid online. The gateway has the money, so it cannot go back to unpaid or change its payment method or date.');
            }

            if ($moving) {
                if ($status === 'Canceled') {
                    $refuse('schedule', 'A cancelled booking cannot be moved to another sailing.');
                }
                if ($target->ferry_id !== $booking->schedule->ferry_id || $target->departure_port !== $booking->schedule->departure_port || $target->arrival_port !== $booking->schedule->arrival_port) {
                    $refuse('schedule', 'A booking can only move to a sailing of the same vessel on the same route.');
                }

                $times = $legs->map(fn ($leg) => ($leg->is($booking) ? $target : $leg->schedule)->departsAt());

                if ($times->count() > 1 && $times[0]->gte($times[1])) {
                    $refuse('schedule', 'The return trip has to leave after the departure trip.');
                }
                if ($why = self::doesNotFit($booking, $target, true)) {
                    $refuse('schedule', $why);
                }

                $this->freeSeats(collect([$booking]), Passenger::tracksBoarding() ? ['boarded_at' => null] : []);
                if (BookingCargo::tracksLoading()) {
                    $booking->cargo()->update(['loaded_at' => null]);
                }

                $booking->schedule_id = $target->id;
            }
            if ($restatus) {
                $this->freeSeats($legs);
                $legs->each(fn ($leg) => $leg->status = $status);
                $payment->payment_status = match (true) {
                    $refunded => $payment->payment_status,
                    $status === 'Canceled' && $wasPaid => Payment::REFUND_DUE,
                    default => $status,
                };
                $newDate = $status === 'Pending' ? null : $newDate;
            }

            $legs->each->save();
            $payment->fill([
                'payment_amount' => $payment->payment_amount + $fee,
                'service_total' => $payment->service_total + $fee,
                'payment_method' => ucfirst($method),
            ]);

            // Left alone when unchanged: a gateway payment stores the time as well
            if ($newDate !== $dated) {
                $payment->payment_date = $newDate;
            }

            $payment->save();

            $contact = collect(['name', 'email', 'phone', 'address'])
                ->filter(fn ($field) => isset($data["contact-$field"]))
                ->mapWithKeys(fn ($field) => [$field => $data["contact-$field"]]);

            if (isset($contact['name'])) {
                $contact['name'] = ucwords($contact['name']);
            }

            $booking->contactPerson->update($contact->all());

            return match (true) {
                $restatus && $status === 'Canceled' && $wasPaid => 'Booking cancelled. ₱ ' . number_format((float) $payment->payment_amount, 2) . ' is now listed as a refund to make.',
                $restatus && $status === 'Canceled' => 'Booking cancelled. Its seats and deck space are free again.',
                $moving => 'Booking moved. Choose new seats for its passengers.',
                default => 'Booking updated.',
            };
        });

        // Back to the list, with this booking open
        return redirect()->route('admin.booking', ['booking' => $found->id])->with('success', $done);
    }

    /** Why a booking that holds no places on this sailing cannot take them now; null when it fits. The sailing must be locked. */
    public static function doesNotFit(Booking $booking, Schedules $sailing, bool $moves = false): ?string
    {
        if (! $sailing->isOpen()) {
            return 'That sailing has left, was cancelled or is closed. Choose another sailing.';
        }

        $sailing->loadMissing('ferries.fares');
        $left = Schedules::seatsLeft(collect([$sailing]), $booking)[$sailing->id] ?? [];

        // A seat it still has on this sailing is already counted as taken
        $needed = $booking->passengers->filter(fn ($passenger) => $moves || ! $passenger->seat_id)->countBy('accommodation');

        foreach ($needed as $class => $count) {
            $free = $left[$class] ?? 0;

            if ($free < $count) {
                return "The {$sailing->departsAt()->format('M j, g:i A')} sailing has $free $class seats left and this booking needs $count.";
            }
        }

        return BookingCargo::doesNotFit(BookingCargo::room(collect([$sailing]), $booking)[$sailing->id], $booking->cargoLines());
    }

    private function freeSeats(Collection $bookings, array $also = []): void
    {
        $passengers = $bookings->flatMap->passengers;

        Seat::whereKey($passengers->pluck('seat_id')->filter())->update(['seat_status' => 'available']);
        Passenger::whereKey($passengers->pluck('id'))->update(['seat_id' => null] + $also);
    }

    /** The ticket counter; App\Livewire\WalkInBooking does the selling. */
    public function addBookingForm()
    {
        return view('admin.bookings.crud.add-booking');
    }
}
