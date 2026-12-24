<?php

namespace App\Livewire;

use App\Models\Booking;
use App\Models\Passenger;
use App\Models\Seat;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Live seat map of one booking: each passenger claims a seat, and seats taken by
 * other customers turn unavailable on the next poll.
 */
class SeatPicker extends Component
{
    #[Locked]
    public int $bookingId;

    /** The booking's reference number, when that is the caller's proof of ownership. */
    #[Locked]
    public ?string $reference = null;

    /** "Departure" / "Return" heading, display only. */
    #[Locked]
    public string $label = 'Departure';

    /** The passenger a seat is being chosen for; checked against the booking on every claim. */
    public ?int $passengerId = null;

    /**
     * The caller must own the booking: it was made in this session, or they know
     * its reference number (the proof the manage-booking pages ask for).
     */
    private function owns(?Booking $booking): bool
    {
        return $booking && (
            in_array($booking->id, [session('depart_book_id'), session('return_book_id')])
            || (is_string($this->reference) && hash_equals($booking->reference_number, $this->reference))
        );
    }

    public function claim(int $seatId): void
    {
        $this->resetErrorBag();

        $error = DB::transaction(function () use ($seatId) {
            // Row lock, so two requests cannot each claim a seat for the same passenger
            $passenger = Passenger::where('id', $this->passengerId)
                ->where('booking_id', $this->bookingId)
                ->lockForUpdate()
                ->first();
            $booking = $passenger?->booking;

            if (! $this->owns($booking)) {
                return 'We could not confirm this booking is yours. Open it again from Manage Booking.';
            }

            if ($booking->status !== 'Paid') {
                return 'Seats can be chosen once this booking is paid.';
            }

            // The conditional update is the claim: only one request can turn a free seat
            // of this trip and class into a booked one
            $claimed = Seat::where('id', $seatId)
                ->where('schedule_id', $booking->schedule_id)
                ->where('class', $passenger->accommodation)
                ->where('seat_status', 'available')
                ->update(['seat_status' => 'booked']);

            if (! $claimed) {
                return 'That seat has just been taken. Please choose another one.';
            }

            // Release the seat the passenger held before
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

        $this->passengerId = null; // render() moves on to the next passenger without a seat
    }

    public function render()
    {
        $booking = Booking::with('passengers.seat', 'schedule.ferries')->find($this->bookingId);

        if (! $this->owns($booking)) {
            return view('livewire.seat-picker', ['booking' => null]);
        }

        $waiting = $booking->status === 'Paid' ? $booking->passengers->whereNull('seat_id') : collect();
        $active = $waiting->firstWhere('id', $this->passengerId) ?? $waiting->first();
        $this->passengerId = $active?->id;

        // The number printed on a seat this booking holds: its passenger's place in the list
        $marks = $booking->passengers->values()->pluck('seat_id')->filter()->flip()->map(fn ($i) => $i + 1);

        // One deck per class, dearest class on top, the way the vessel's fares are laid out
        $order = $booking->schedule->ferries->fares->sortByDesc('price')->pluck('type')->values();
        $classes = Seat::where('schedule_id', $booking->schedule_id)->orderBy('id')->get()->groupBy('class')
            ->sortBy(fn ($seats, $class) => ($at = $order->search($class)) === false ? PHP_INT_MAX : $at);

        $decks = $classes->keys()->map(fn ($class, $i) => [
            'name' => match (true) {
                $i === $classes->count() - 1 => 'Main deck',
                $i === 0 => 'Upper deck',
                default => 'Deck ' . ($classes->count() - $i),
            },
            'class' => $class,
            'seats' => $classes[$class]->map(fn ($seat) => [
                'id' => $seat->id,
                'number' => $seat->seat_number,
                'state' => $marks->has($seat->id) ? 'yours' : ($seat->seat_status === 'available' ? 'available' : 'taken'),
                'mark' => $marks[$seat->id] ?? null,
            ]),
        ]);

        return view('livewire.seat-picker', [
            'booking' => $booking,
            'active' => $active,
            'decks' => $decks,
            // Open on the deck of the passenger being seated
            'start' => max(0, (int) $decks->search(fn ($deck) => $deck['class'] === ($active ?? $booking->passengers->first())?->accommodation)),
        ]);
    }
}
