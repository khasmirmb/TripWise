<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeScope;
use App\Models\Booking;
use App\Models\Passenger;
use App\Models\Seat;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Passengers of one booking with their seats, on the edit-booking page.
 * The deck plan refreshes on every poll; a seat change is claimed atomically.
 */
class BookingSeats extends Component
{
    use BackOfficeScope;

    #[Locked]
    public int $bookingId;

    public string $notice = '';

    protected function ability(): string
    {
        return 'bookings';
    }

    /** Why this booking's seats cannot be changed now, or null. */
    private function closedBecause(Booking $booking): ?string
    {
        return match (true) {
            $booking->status === 'Canceled' => 'This booking is cancelled, so it holds no seats.',
            // An unpaid booking lapses on its own; a seat claimed for it would stay taken
            $booking->status !== 'Paid' => 'Seats can be chosen once this booking is paid.',
            $booking->schedule->schedule_status === 'Canceled' => 'This sailing was cancelled. Move the booking to another sailing first.',
            BookingsTable::readOnly($booking) => 'This trip has departed or boarding has started. Only an administrator can change its seats.',
            default => null,
        };
    }

    /** The clerk tapped a seat on the deck plan for this passenger. */
    public function change(int $passengerId, int $seatId): void
    {
        $this->resetErrorBag();
        $this->notice = '';

        $error = DB::transaction(function () use ($passengerId, $seatId) {
            // Row locks, booking first like AdminBookingController::updateBooking(): it cannot be cancelled or
            // moved half way, and two requests cannot each claim a seat for the same passenger
            $booking = Booking::lockForUpdate()->findOrFail($this->bookingId);
            $passenger = Passenger::where('id', $passengerId)
                ->where('booking_id', $booking->id)
                ->lockForUpdate()
                ->first();

            if (! $passenger) {
                return 'That passenger is not on this booking.';
            }

            if ($closed = $this->closedBecause($booking)) {
                return $closed;
            }

            if ($passenger->seat_id == $seatId) {
                return null;
            }

            // The conditional update is the claim: only one request can turn a free seat
            // of this trip and class into a booked one
            $claimed = Seat::where('id', $seatId)
                ->where('schedule_id', $booking->schedule_id)
                ->where('class', $passenger->accommodation)
                ->where('seat_status', 'available')
                ->update(['seat_status' => 'booked']);

            if (! $claimed) {
                return 'That seat has just been taken or is not in this passenger\'s class. Choose another one.';
            }

            // Release the old seat only once the new one is secured
            if ($passenger->seat_id) {
                Seat::where('id', $passenger->seat_id)->update(['seat_status' => 'available']);
            }

            $passenger->seat_id = $seatId;
            $passenger->save();

            return null;
        });

        if ($error) {
            $this->addError('seat', $error);

            return;
        }

        $this->notice = 'Seat updated.';
    }

    public function render()
    {
        $booking = Booking::with('passengers.seat', 'schedule.ferries.fares')->findOrFail($this->bookingId);

        // The number printed on a seat this booking holds: its passenger's place in the list
        $marks = $booking->passengers->values()->pluck('seat_id')->filter()->flip()->map(fn ($i) => $i + 1);

        $decks = $booking->schedule->ferries->deckPlan(Seat::where('schedule_id', $booking->schedule_id)->orderBy('id')->get()->groupBy('class')
            ->map(fn ($seats) => $seats->map(fn ($seat) => [
                'id' => $seat->id,
                'number' => $seat->seat_number,
                'state' => $marks->has($seat->id) ? 'yours' : ($seat->seat_status === 'available' ? 'available' : 'taken'),
                'mark' => $marks[$seat->id] ?? null,
            ])));

        return view('livewire.booking-seats', [
            'booking' => $booking,
            'closed' => $this->closedBecause($booking),
            'decks' => $decks,
        ]);
    }
}
