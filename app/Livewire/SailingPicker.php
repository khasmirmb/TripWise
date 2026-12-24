<?php

namespace App\Livewire;

use App\Models\Passenger;
use App\Models\Schedules;
use App\Models\Seat;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Booking step 1: choose a sailing and accommodation for each leg of the trip.
 *
 * The route and party size come from the session SchedulesController::search filled,
 * and the choice is written back to the session keys PaymentController reads.
 * Prices and seat counts always come from the database, never from the browser.
 */
class SailingPicker extends Component
{
    // How many days from the searched date are offered
    const DAYS = 17;

    #[Locked]
    public string $departDate;

    #[Locked]
    public ?string $returnDate = null;

    /** Day shown per leg (Y-m-d). Only filters sailings the customer may see anyway. */
    public array $day = [];

    /** Leg on screen for a round trip. Display only: every action names and re-checks its own leg. */
    public string $stage = 'depart';

    /** leg => [from port, to port, first date, session key prefix] */
    private function legs(): array
    {
        $legs = ['depart' => [session('origin'), session('destination'), $this->departDate, 'dep']];

        if ($this->returnDate) {
            $legs['return'] = [session('destination'), session('origin'), $this->returnDate, 'ret'];
        }

        return $legs;
    }

    /** Sailings of a route that can still be booked, fares eager-loaded. */
    private function sailings(?string $from, ?string $to, string $date): Collection
    {
        return Schedules::with('ferries.fares')
            ->where('departure_port', $from)
            ->where('arrival_port', $to)
            ->whereBetween('departure_date', [$date, Carbon::parse($date)->addDays(self::DAYS - 1)->toDateString()])
            ->where('schedule_status', 'In Progress')
            ->whereRaw("CONCAT(departure_date, ' ', departure_time) > ?", [Carbon::now('Asia/Manila')->toDateTimeString()])
            ->orderBy('departure_date')
            ->orderBy('departure_time')
            ->get();
    }

    /**
     * Seats still for sale as [schedule id][class]: the fare's seats, minus booked seats,
     * minus paid passengers who have not picked a seat yet (or the trip gets oversold).
     */
    private function seatsLeft(Collection $sailings): array
    {
        $ids = $sailings->pluck('id');

        $booked = Seat::whereIn('schedule_id', $ids)
            ->where('seat_status', 'booked')
            ->selectRaw('schedule_id, class, count(*) as taken')
            ->groupBy('schedule_id', 'class')
            ->toBase()->get();

        $unseated = Passenger::join('bookings', 'bookings.id', '=', 'passengers.booking_id')
            ->whereIn('bookings.schedule_id', $ids)
            ->where('bookings.status', 'Paid')
            ->whereNull('passengers.seat_id')
            ->selectRaw('bookings.schedule_id, passengers.accommodation as class, count(*) as taken')
            ->groupBy('bookings.schedule_id', 'passengers.accommodation')
            ->toBase()->get();

        $taken = [];

        foreach ($booked->concat($unseated) as $row) {
            $taken[$row->schedule_id][$row->class] = ($taken[$row->schedule_id][$row->class] ?? 0) + $row->taken;
        }

        $left = [];

        foreach ($sailings as $sailing) {
            foreach ($sailing->ferries->fares as $fare) {
                $left[$sailing->id][$fare->type] = $fare->seats - ($taken[$sailing->id][$fare->type] ?? 0);
            }
        }

        return $left;
    }

    public function showDay(string $leg, string $date): void
    {
        if (isset($this->legs()[$leg]) && Carbon::canBeCreatedFromFormat($date, 'Y-m-d')) {
            $this->day[$leg] = $date;
        }
    }

    public function select(string $leg, int $scheduleId, int $fareId): void
    {
        $this->resetErrorBag();

        [$from, $to, $date, $key] = $this->legs()[$leg] ?? abort(404);

        // No passenger count means the search session expired, so there is nothing to price
        $passengers = (int) session('passenger');
        $sailing = $passengers ? $this->sailings($from, $to, $date)->find($scheduleId) : null;
        $fare = $sailing?->ferries->fares->find($fareId);

        if (! $fare) {
            $this->addError($leg, 'That sailing is no longer available. Please choose another one.');

            return;
        }

        if ($this->seatsLeft(collect([$sailing]))[$sailing->id][$fare->type] < $passengers) {
            $this->addError($leg, "{$fare->type} on that sailing no longer has enough seats for your party. Please choose another option.");

            return;
        }

        session([
            "{$key}_sched_id" => $sailing->id,
            "{$key}_sched_type" => $fare->type,
            "{$key}_sched_price" => $fare->price,
            // Kept in step with the selection, so /booking/process cannot be posted
            // with totals left over from an earlier, cheaper choice
            "{$key}_total" => $fare->price * $passengers,
            'totalDiscount' => 0,
        ]);

        // Round trip: with the departure chosen, the return leg comes on screen
        if ($leg === 'depart' && $this->returnDate && ! session('ret_sched_id')) {
            $this->stage = 'return';
        }
    }

    public function proceed()
    {
        $this->resetErrorBag();

        $passengers = (int) session('passenger');

        if (! $passengers) {
            return $this->redirectRoute('booking.search.show'); // search session expired
        }

        $chosen = [];

        foreach ($this->legs() as $leg => [$from, $to, $date, $key]) {
            $sailing = $this->sailings($from, $to, $date)->find(session("{$key}_sched_id"));

            if (! $sailing) {
                return $this->addError('proceed', $leg === 'depart' ? 'Please choose a departure sailing.' : 'Please choose a return sailing.');
            }

            if (($this->seatsLeft(collect([$sailing]))[$sailing->id][session("{$key}_sched_type")] ?? 0) < $passengers) {
                return $this->addError('proceed', 'The selected accommodation is fully booked. Please choose a different accommodation or sailing.');
            }

            $chosen[$leg] = $sailing;
        }

        if (isset($chosen['return']) && "{$chosen['return']->departure_date} {$chosen['return']->departure_time}" <= "{$chosen['depart']->arrival_date} {$chosen['depart']->arrival_time}") {
            return $this->addError('proceed', 'The return sailing must leave after the departure sailing arrives.');
        }

        return $this->redirectRoute('booking.passenger.show');
    }

    public function render()
    {
        $passengers = (int) session('passenger');
        $legs = [];

        foreach ($this->legs() as $leg => [$from, $to, $date, $key]) {
            $sailings = $this->sailings($from, $to, $date);
            $left = $this->seatsLeft($sailings);

            // Sailings where no class can seat the whole party are not offered
            $byDay = $sailings
                ->filter(fn ($sailing) => max($left[$sailing->id] ?? [0]) >= $passengers)
                ->groupBy('departure_date');

            $legs[$leg] = [
                'label' => $leg === 'depart' ? 'Departure' : 'Return',
                'searched' => $date,
                'from' => $from,
                'to' => $to,
                'days' => collect(range(0, self::DAYS - 1))->map(fn ($i) => Carbon::parse($date)->addDays($i)->toDateString()),
                'byDay' => $byDay,
                // Lowest fare of each day, among the classes that can still seat the party
                'cheapest' => $byDay->map(fn ($day) => $day->flatMap(
                    fn ($sailing) => $sailing->ferries->fares->filter(fn ($fare) => $left[$sailing->id][$fare->type] >= $passengers)
                )->min('price')),
                'day' => $byDay->has($this->day[$leg] ?? '') ? $this->day[$leg] : $byDay->keys()->first(),
                'left' => $left,
                'chosen' => $sailings->find(session("{$key}_sched_id")),
                'type' => session("{$key}_sched_type"),
                'price' => session("{$key}_sched_price"),
            ];
        }

        return view('livewire.sailing-picker', compact('legs', 'passengers'));
    }
}
