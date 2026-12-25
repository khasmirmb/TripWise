<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeScope;
use App\Models\Booking;
use App\Models\Passenger;
use App\Models\Schedules;
use App\Models\Seat;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The seat plan of one sailing: tap a seat to see who sits there, or to take it off sale. Changes go through AdminSeatController. */
class ScheduleSeats extends Component
{
    use BackOfficeScope;

    #[Locked]
    public int $scheduleId;

    /** The seat being looked at; in the address, so it is still open after its form was saved. */
    #[Url(as: 'seat')]
    public ?int $seatId = null;

    /** Finds a passenger by name or seat number. */
    public string $search = '';

    protected function ability(): string
    {
        return 'schedules';
    }

    public function render()
    {
        $schedule = Schedules::with('ferries.fares')->findOrFail($this->scheduleId);
        $seats = Seat::where('schedule_id', $schedule->id)->orderBy('id')->get(['id', 'seat_number', 'class', 'seat_status']);

        // Names only leave the server for roles that may see passengers
        $names = Gate::allows('passengers');
        $passengers = Passenger::with('booking')
            ->where(fn ($query) => $query
                ->whereIn('seat_id', $seats->pluck('id'))
                ->orWhere(fn ($query) => $query->whereNull('seat_id')
                    ->whereHas('booking', fn ($query) => $query->where('schedule_id', $schedule->id)->holding())))
            ->orderBy('last_name')->orderBy('first_name')->get();
        $sitting = $passengers->whereNotNull('seat_id')->keyBy('seat_id');

        $state = fn ($seat) => $sitting->has($seat->id) ? 'passenger' : ($seat->seat_status === 'booked' ? 'blocked' : 'free');
        $says = ['passenger' => 'taken', 'blocked' => 'off sale', 'free' => 'free'];

        $decks = $schedule->ferries->deckPlan($seats->groupBy('class')->map(fn ($list) => $list->map(fn ($seat) => [
            'id' => $seat->id,
            'number' => $seat->seat_number,
            'state' => $state($seat) === 'free' ? 'available' : 'taken',
            'title' => "Seat {$seat->seat_number}, {$says[$state($seat)]}",
        ])));

        $seat = $seats->firstWhere('id', $this->seatId);
        $words = mb_strtolower(trim($this->search));

        return view('livewire.schedule-seats', [
            'schedule' => $schedule,
            'seats' => $seats,
            'decks' => $decks,
            'start' => max(0, (int) $decks->search(fn ($deck) => collect($deck['seats'])->contains('id', $seat?->id))),
            'left' => Schedules::seatsLeft(collect([$schedule]))[$schedule->id] ?? [],
            'counts' => $seats->countBy($state),
            'seat' => $seat,
            'seatState' => $seat ? $state($seat) : null,
            'sitter' => $seat ? $sitting->get($seat->id) : null,
            'names' => $names,
            'waiting' => $passengers->whereNull('seat_id')->count(),
            'bookings' => Booking::holding()->where('schedule_id', $schedule->id)->count(),
            'people' => $names
                ? $passengers->filter(fn ($p) => $words === ''
                    || str_contains(mb_strtolower("{$p->first_name} {$p->last_name}"), $words)
                    || str_contains(mb_strtolower((string) $seats->firstWhere('id', $p->seat_id)?->seat_number), $words))->values()
                : collect(),
        ]);
    }
}
