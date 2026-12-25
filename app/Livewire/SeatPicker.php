<?php

namespace App\Livewire;

use App\Models\Booking;
use App\Models\Passenger;
use App\Models\Schedules;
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
            || $booking->matchesReference($this->reference)
        );
    }

    /** Why seats cannot be chosen on this booking now; null when they can. */
    private function closedBecause(Booking $booking): ?string
    {
        return match (true) {
            $booking->status !== 'Paid' => 'Seats can be chosen once this booking is paid.',
            ! $booking->schedule->isOpen() => 'Seats can no longer be chosen: this sailing has departed or was cancelled.',
            default => null,
        };
    }

    public function claim(int $seatId): void
    {
        $this->resetErrorBag();

        $error = DB::transaction(function () use ($seatId) {
            // Row locks: a rebooking cannot move the booking, nor a second request seat the
            // same passenger, between these checks and the claim
            $booking = Booking::lockForUpdate()->find($this->bookingId);
            $passenger = Passenger::where('id', $this->passengerId)
                ->where('booking_id', $this->bookingId)
                ->lockForUpdate()
                ->first();

            if (! $passenger || ! $this->owns($booking)) {
                return 'We could not confirm this booking is yours. Open it again from My booking.';
            }

            if ($closed = $this->closedBecause($booking)) {
                return $closed;
            }

            if ($passenger->boarded_at) {
                return 'This passenger has already boarded, so the seat can no longer change.';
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

        $seats = Seat::where('schedule_id', $booking->schedule_id)->orderBy('id')->get();
        $decks = $booking->schedule->ferries->deckPlan($seats->groupBy('class')
            ->map(fn ($seats) => $seats->map(fn ($seat) => [
                'id' => $seat->id,
                'number' => $seat->seat_number,
                'state' => $marks->has($seat->id) ? 'yours' : ($seat->seat_status === 'available' ? 'available' : 'taken'),
                'mark' => $marks[$seat->id] ?? null,
            ])));

        return view('livewire.seat-picker', [
            'booking' => $booking,
            'active' => $active,
            'closed' => $this->closedBecause($booking),
            'decks' => $decks,
            // The page compares this with what Schedules::live() answers
            'seats' => Schedules::seatMark($seats->where('seat_status', '!=', 'available')->pluck('id')),
            'seatsUrl' => Schedules::liveUrl([$booking->schedule_id]),
            // Open on the deck of the passenger being seated
            'start' => max(0, (int) $decks->search(fn ($deck) => in_array(($active ?? $booking->passengers->first())?->accommodation, $deck['classes']))),
        ]);
    }
}
