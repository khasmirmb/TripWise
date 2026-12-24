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
 * Passengers of one booking with their seats, on the admin and staff edit-booking page.
 * The deck plan refreshes on every poll; a seat change is claimed atomically.
 */
class BookingSeats extends Component
{
    use BackOfficeScope;

    #[Locked]
    public int $bookingId;

    /** Passenger id => seat id picked in the dropdown, not saved until "Change" is pressed. */
    public array $choice = [];

    public string $notice = '';

    /** $seat is the seat tapped on the deck plan; without it the seat picked in $choice is used. */
    public function change(int $passengerId, ?int $seat = null): void
    {
        $this->resetErrorBag();
        $this->notice = '';

        $picked = $seat ?? $this->choice[$passengerId] ?? 0;
        $seatId = is_numeric($picked) ? (int) $picked : 0;
        unset($this->choice[$passengerId]);

        // Nothing selected: nothing to do
        if (! $seatId) {
            return;
        }

        $error = DB::transaction(function () use ($passengerId, $seatId) {
            // Row lock, so two requests cannot each claim a seat for the same passenger
            $passenger = Passenger::where('id', $passengerId)
                ->where('booking_id', $this->bookingId)
                ->lockForUpdate()
                ->first();

            if (! $passenger) {
                return 'That passenger is not on this booking.';
            }

            if ($passenger->booking->status === 'Canceled') {
                return 'This booking is cancelled, so it cannot hold seats.';
            }

            if ($passenger->seat_id == $seatId) {
                return null;
            }

            // The conditional update is the claim: only one request can turn a free seat
            // of this trip and class into a booked one
            $claimed = Seat::where('id', $seatId)
                ->where('schedule_id', $passenger->booking->schedule_id)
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

        // One deck per class, dearest class on top (the same drawing as the public seat picker)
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

        return view('livewire.booking-seats', [
            'booking' => $booking,
            'decks' => $decks,
        ]);
    }
}
