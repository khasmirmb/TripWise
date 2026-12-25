<?php

namespace App\Livewire;

use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\Schedules;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Booking step 1: choose a sailing and accommodation for each leg of the trip.
 *
 * The route, dates and party size come from the session SchedulesController::search filled
 * (not from the page, which may be an older search in another tab), and the choice is
 * written back to the session keys Schedules::chosen reads.
 * Prices and seat counts always come from the database, never from the browser.
 */
class SailingPicker extends Component
{
    // How many days from the searched date are offered
    const DAYS = 17;

    /** Day shown per leg (Y-m-d). Only filters sailings the customer may see anyway. */
    public array $day = [];

    /** Leg on screen for a round trip. Display only: every action names and re-checks its own leg. */
    public string $stage = 'depart';

    /** Runs on every request, the slow poll included. */
    public function boot(): void
    {
        if ($this->expired()) {
            session()->flash('error', 'Your search has expired. Please search for your trip again.');
            $this->redirectRoute('booking.search.show');
        }
    }

    private function expired(): bool
    {
        return ! session('passenger') || ! session('search_dates');
    }

    /** leg => [from port, to port, first date, session key prefix] */
    private function legs(): array
    {
        if ($this->expired()) {
            return [];
        }

        $legs = ['depart' => [session('origin'), session('destination'), session('search_dates.depart'), 'dep']];

        if (session('search_dates.return')) {
            $legs['return'] = [session('destination'), session('origin'), session('search_dates.return'), 'ret'];
        }

        return $legs;
    }

    /** Sailings of a route that can still be booked, fares eager-loaded. */
    private function sailings(string $from, string $to, string $date): Collection
    {
        return Schedules::with('ferries.fares')->openOnline()
            ->where('departure_port', $from)
            ->where('arrival_port', $to)
            ->whereBetween('departure_date', [$date, Carbon::parse($date)->addDays(self::DAYS - 1)->toDateString()])
            ->get();
    }

    /**
     * The unpaid online attempt of this same customer for a leg. It is replaced when they pay
     * (see PaymentController), so its places are still theirs to choose.
     */
    private function own(string $key): ?Booking
    {
        return Booking::where('status', 'Pending')
            ->whereHas('payment', fn ($query) => $query->where('payment_method', '!=', 'Otc'))
            ->find(session($key === 'dep' ? 'depart_book_id' : 'return_book_id'));
    }

    private function seatsLeft(Collection $sailings): array
    {
        return Schedules::seatsLeft($sailings, Booking::replaceable());
    }

    /** For a trip with vehicles or cargo, per sailing: what is left for them, and why they do not fit (null when they do). */
    private function cargoRoom(Collection $sailings, string $key): array
    {
        $cargo = CargoRate::priced(session('cargo'));

        return $cargo->isEmpty() ? [] : array_map(
            fn ($room) => ['left' => BookingCargo::left($room, $cargo), 'why' => BookingCargo::doesNotFit($room, $cargo)],
            BookingCargo::room($sailings, $this->own($key))
        );
    }

    /** Sailings by day, without those that cannot seat the whole party in one class or spread over several. */
    private function byDay(Collection $sailings, array $left): Collection
    {
        return $sailings
            ->filter(fn ($sailing) => array_sum($left[$sailing->id] ?? []) >= (int) session('passenger'))
            ->groupBy('departure_date');
    }

    /** What is chosen for a leg so far, as [class => passengers]. */
    private function counts(string $key): array
    {
        $type = session("{$key}_sched_type");

        return array_count_values(session("{$key}_classes") ?? ($type ? array_fill(0, (int) session('passenger'), $type) : []));
    }

    /** Puts the choice for a leg in the session: [class => passengers], all of them classes of this sailing's ferry. */
    private function keep(string $leg, string $key, Schedules $sailing, array $counts): void
    {
        // One fare per passenger, in the order the classes are listed
        $riders = $sailing->ferries->fares->flatMap(fn ($fare) => array_fill(0, $counts[$fare->type] ?? 0, $fare));

        if ($riders->isEmpty()) {
            session()->forget(["{$key}_sched_id", "{$key}_sched_type", "{$key}_sched_price", "{$key}_classes", "{$key}_total"]);

            return;
        }

        $done = $riders->count() === (int) session('passenger');

        session([
            "{$key}_sched_id" => $sailing->id,
            "{$key}_sched_type" => $riders[0]->type,
            "{$key}_sched_price" => $riders[0]->price,
            "{$key}_classes" => $done && $riders->unique('type')->count() === 1 ? null : $riders->pluck('type')->all(),
            "{$key}_total" => $riders->sum('price'),
            'totalDiscount' => 0,
        ]);

        // Round trip: with the departure chosen, the return leg comes on screen
        if ($done && $leg === 'depart' && isset($this->legs()['return']) && ! session('ret_sched_id')) {
            $this->stage = 'return';
        }
    }

    /** A day without a sailing for this party is refused: the day on screen stays. */
    public function showDay(string $leg, string $date): void
    {
        [$from, $to, $first, $key] = $this->legs()[$leg] ?? [null, null, null, null];

        if ($first) {
            $sailings = $this->sailings($from, $to, $first)->where('departure_date', $date);

            if ($this->byDay($sailings, $this->seatsLeft($sailings))->has($date)) {
                $this->day[$leg] = $date;
            }
        }
    }

    public function select(string $leg, int $scheduleId, int $fareId): void
    {
        if ($this->expired()) {
            return;
        }

        $this->resetErrorBag();

        [$from, $to, $date, $key] = $this->legs()[$leg] ?? abort(404);

        $passengers = (int) session('passenger');
        $sailing = $this->sailings($from, $to, $date)->find($scheduleId);
        $fare = $sailing?->ferries->fares->find($fareId);

        if (! $fare) {
            $this->addError($leg, 'That sailing is no longer available. Please choose another one.');

            return;
        }

        if ($this->seatsLeft(collect([$sailing]))[$sailing->id][$fare->type] < $passengers) {
            $this->addError($leg, "{$fare->type} on that sailing no longer has enough seats for your party. Please choose another option.");

            return;
        }

        if ($why = $this->cargoRoom(collect([$sailing]), $key)[$sailing->id]['why'] ?? null) {
            $this->addError($leg, "Your vehicles or cargo do not fit on that sailing. $why");

            return;
        }

        $this->keep($leg, $key, $sailing, [$fare->type => $passengers]);
    }

    /** One passenger more or fewer in a class, for a party that mixes classes. */
    public function step(string $leg, int $scheduleId, int $fareId, bool $more): void
    {
        if ($this->expired()) {
            return;
        }

        $this->resetErrorBag();

        [$from, $to, $date, $key] = $this->legs()[$leg] ?? abort(404);

        $passengers = (int) session('passenger');
        $sailing = $this->sailings($from, $to, $date)->find($scheduleId);
        $fare = $sailing?->ferries->fares->find($fareId);

        if (! $fare) {
            $this->addError($leg, 'That sailing is no longer available. Please choose another one.');

            return;
        }

        $counts = session("{$key}_sched_id") === $sailing->id ? $this->counts($key) : []; // another sailing starts over
        $count = ($counts[$fare->type] ?? 0) + ($more ? 1 : -1);

        if ($count < 0 || $count > $passengers) {
            return;
        }

        if ($more && $this->seatsLeft(collect([$sailing]))[$sailing->id][$fare->type] < $count) {
            $this->addError($leg, "{$fare->type} on that sailing has no more seats. Please choose another class for the others.");

            return;
        }

        if ($more && $why = $this->cargoRoom(collect([$sailing]), $key)[$sailing->id]['why'] ?? null) {
            $this->addError($leg, "Your vehicles or cargo do not fit on that sailing. $why");

            return;
        }

        $counts[$fare->type] = $count;

        // Everyone already had a class: this one moves over from the class that has the most of them
        if (array_sum($counts) > $passengers) {
            $others = array_diff_key($counts, [$fare->type => 0]);
            $counts[array_search(max($others), $others)]--;
        }

        $this->keep($leg, $key, $sailing, $counts);
    }

    public function proceed()
    {
        if ($this->expired()) {
            return;
        }

        $this->resetErrorBag();

        $trip = Schedules::chosen();

        if (is_string($trip)) {
            return $this->addError('proceed', $trip);
        }

        foreach ($trip as $key => $sailing) {
            $left = $this->seatsLeft(collect([$sailing]))[$sailing->id];

            if ($sailing->riders->countBy('type')->contains(fn ($count, $class) => $left[$class] < $count)) {
                return $this->addError('proceed', 'The selected accommodation is fully booked. Please choose a different accommodation or sailing.');
            }

            if ($why = $this->cargoRoom(collect([$sailing]), $key)[$sailing->id]['why'] ?? null) {
                return $this->addError('proceed', "Your vehicles or cargo do not fit on the {$sailing->departure_port} to {$sailing->arrival_port} sailing. $why");
            }
        }

        return $this->redirectRoute('booking.passenger.show');
    }

    public function render()
    {
        $passengers = (int) session('passenger');
        $legs = [];
        $live = []; // what is on screen, in the shape of Schedules::live(), for the page to compare with

        foreach ($this->legs() as $leg => [$from, $to, $date, $key]) {
            $sailings = $this->sailings($from, $to, $date);
            $left = $this->seatsLeft($sailings);
            $chosen = $sailings->find(session("{$key}_sched_id"));
            $counts = $chosen ? $this->counts($key) : [];
            $fares = $chosen?->ferries->fares->pluck('price', 'type');

            $byDay = $this->byDay($sailings, $left);
            // The day tapped, else that of the sailing chosen before a refresh or Back, else the first
            $day = collect([$this->day[$leg] ?? '', $chosen?->departure_date ?? '', $byDay->keys()->first()])
                ->first(fn ($day) => $byDay->has($day));

            foreach ($sailings->where('departure_date', $day)->push($chosen)->filter() as $sailing) {
                $live[$sailing->id] = ['left' => $left[$sailing->id], 'open' => true];
            }

            $legs[$leg] = [
                'label' => $leg === 'depart' ? 'Departure' : 'Return',
                'searched' => $date,
                'from' => $from,
                'to' => $to,
                'days' => collect(range(0, self::DAYS - 1))->map(fn ($i) => Carbon::parse($date)->addDays($i)->toDateString()),
                'byDay' => $byDay,
                // Days that do sail but have no room for the party
                'full' => $sailings->pluck('departure_date')->diff($byDay->keys())->flip(),
                'seats' => $byDay->map(fn ($day) => $day->sum(fn ($sailing) => array_sum($left[$sailing->id]))),
                // Lowest fare of each day, among the classes that can still seat the party; when none can, among the roomiest
                'cheapest' => $byDay->map(fn ($day) => $day->flatMap(
                    fn ($sailing) => $sailing->ferries->fares->filter(fn ($fare) => $left[$sailing->id][$fare->type] >= min($passengers, max($left[$sailing->id])))
                )->min('price')),
                'day' => $day,
                'left' => $left,
                'cargo' => $this->cargoRoom($sailings, $key),
                'chosen' => $chosen,
                'gone' => collect($counts)->map(fn ($count, $class) => $this->gone($chosen, $class, $left[$chosen->id][$class] ?? 0, $count))->filter()->implode(' ') ?: null,
                'counts' => $counts,
                'fares' => $fares,
                'without' => $chosen ? $passengers - array_sum($counts) : 0, // passengers still without a class
                'sum' => collect($counts)->map(fn ($count, $class) => $count * ($fares[$class] ?? 0))->sum(),
            ];
        }

        $liveUrl = Schedules::liveUrl(array_keys($live), Booking::replaceable());

        return view('livewire.sailing-picker', compact('legs', 'passengers', 'live', 'liveUrl'));
    }

    /** Why the class chosen earlier no longer fits the party, because others booked in the meantime; null when it does. */
    private function gone(Schedules $sailing, string $type, int $left, int $passengers): ?string
    {
        $who = $passengers === (int) session('passenger') ? "your party of $passengers" : "the $passengers you chose";
        $name = "$type on the {$sailing->departsAt()->format('g:i A')} sailing";

        return match (true) {
            $left >= $passengers => null,
            $left === 0 => "$name is now sold out. Please choose another class or sailing.",
            default => "$name now has only $left " . ($left === 1 ? 'seat' : 'seats') . " left, not enough for $who. Please choose another class or sailing.",
        };
    }
}
