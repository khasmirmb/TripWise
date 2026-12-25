<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeScope;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\Ferries;
use App\Models\Message;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * The back-office home: what needs this role now, and the sections its abilities open. The view polls, so
 * everything is recomputed in render(). "Today" and "this month" are Manila days, as trip times are Manila time.
 */
class Dashboard extends Component
{
    use BackOfficeScope;

    /** Percent of seats taken from which a sailing is filling up, and below which it is nearly empty. */
    const FILLING = 80;
    const NEARLY_EMPTY = 10;

    /** Paid revenue per month of the current year, January first; empty without `payments`. Public so the chart can follow it. */
    public array $sales = [];

    protected function ability(): string
    {
        return 'office';
    }

    // Called by wire:poll. Nothing to do here: render() recomputes the page.
    public function refresh(): void
    {
    }

    public function render()
    {
        $now = Carbon::now('Asia/Manila');

        $today = Gate::allows('schedules')
            ? Schedules::with('ferries.fares')->where('departure_date', $now->toDateString())->orderBy('departure_time')->orderBy('id')->get()
            : collect();

        // shortcut: 100 sailings is about two weeks of the timetable, query by date once there are more than that a week
        $ahead = Schedules::upcoming()->with('ferries.fares')->limit(Gate::allows('sailings') ? 100 : 4)->get();

        $shown = $ahead->merge($today);
        $left = Schedules::seatsLeft($shown);
        // The seats each sailing was given; one without its own sells what its ferry's fares say, as in seatsLeft()
        $given = Seat::whereIn('schedule_id', $shown->pluck('id'))->selectRaw('schedule_id, class, count(*) as total')
            ->groupBy('schedule_id', 'class')->toBase()->get()->groupBy('schedule_id')->map->pluck('total', 'class');
        $describe = fn (Schedules $sailing) => $this->describe($sailing, $given[$sailing->id] ?? $sailing->ferries->fares->pluck('seats', 'type'), $left[$sailing->id] ?? [], $now);
        $today = $today->toBase()->map($describe);
        $ahead = $ahead->toBase()->map($describe);

        // Only the sections this role may see are computed, so nothing else is queried
        $sections = array_filter([
            'board' => Gate::allows('schedules') ? $today : null,
            'boarding' => Gate::allows('scan') && Passenger::tracksBoarding() ? $this->boarding($ahead->take(4)) : null,
            'vehicles' => Gate::allows('cargo') && CargoRate::ready() ? $this->vehicles($ahead->take(4)) : null,
            'money' => Gate::allows('payments') ? $this->money($now) : null,
            'unpaid' => Gate::any(['collect', 'payments']) ? $this->unpaid() : null,
            'bookings' => Gate::allows('bookings') ? $this->bookings($now) : null,
            'messages' => Gate::allows('messages') ? $this->messages() : null,
            'watch' => Gate::allows('sailings') ? $this->watch($ahead, $now) : null,
        ], fn ($section) => $section !== null);

        $this->sales = $sections['money']['year'] ?? [];

        return view('livewire.dashboard', [
            'now' => $now,
            'next' => $ahead->first(),
            'sections' => $sections,
            'rows' => $this->rows(array_keys($sections)),
            'needs' => $this->needs($sections, $now),
            'when' => fn (Carbon $time) => self::when($time, $now),
        ]);
    }

    /** Which sections share a row. A row keeps only the sections the role has, so nobody sees a hole. */
    private function rows(array $sections): array
    {
        // The counter list stands beside the revenue, or beside the bookings for who sells tickets but does not see revenue
        $rows = in_array('money', $sections)
            ? [['board'], ['boarding', 'vehicles'], ['money', 'unpaid'], ['bookings', 'messages'], ['watch']]
            : [['board'], ['boarding', 'vehicles'], ['bookings', 'unpaid', 'messages'], ['watch']];

        return array_values(array_filter(array_map(fn ($row) => array_values(array_intersect($row, $sections)), $rows)));
    }

    /** A sailing as the page shows it. $seats is [class => seats]; $left comes from Schedules::seatsLeft(). */
    private function describe(Schedules $sailing, Collection $seats, array $left, Carbon $now): object
    {
        $departs = $sailing->departsAt();
        // Only classes with a fare are for sale, so only those are in $left
        $seats = $seats->only(array_keys($left));
        $capacity = (int) $seats->sum();
        $taken = $capacity - array_sum($left);

        return (object) [
            'id' => $sailing->id,
            'number' => $sailing->schedule_number,
            'from' => $sailing->departure_port,
            'to' => $sailing->arrival_port,
            'vessel' => $sailing->ferries->name,
            'image' => $sailing->ferries->image ?: 'default.png',
            'deck' => (int) $sailing->ferries->vehicle_capacity,
            'departs' => $departs,
            'arrives' => NextSailings::at($sailing->arrival_date ?: $sailing->departure_date, $sailing->arrival_time),
            'taken' => $taken,
            'capacity' => $capacity,
            'percent' => $capacity ? (int) round($taken / $capacity * 100) : 0,
            'classes' => $sailing->ferries->fares->map(fn ($fare) => (object) [
                'type' => $fare->type,
                'seats' => (int) ($seats[$fare->type] ?? 0),
                'left' => $left[$fare->type] ?? 0,
            ])->all(),
            // Only what the timetable and the schedule's own status support: no "delayed", no "on time"
            'state' => match (true) {
                in_array($sailing->schedule_status, ['Canceled', 'Cancelled']) => 'Cancelled',
                $sailing->schedule_status === 'Completed' => 'Completed',
                default => $sailing->stage($now),
            },
            // For <x-trip-timeline>
            'trip' => $sailing,
        ];
    }

    /** What is waiting for this role right now, taken from its own sections: [number, title, detail, link]. */
    private function needs(array $sections, Carbon $now): array
    {
        $needs = [];

        foreach ($sections['boarding'] ?? [] as $sailing) {
            if (! in_array($sailing->state, ['Scheduled', 'Check-in open']) && $sailing->expected > $sailing->boarded) {
                $waiting = $sailing->expected - $sailing->boarded;
                $needs[] = [$waiting, ($waiting === 1 ? 'passenger' : 'passengers') . ' not on board yet', "{$sailing->vessel} leaves at {$sailing->departs->format('g:i A')}", route('admin.boarding')];
            }
        }

        if ($count = $sections['unpaid']['count'] ?? 0) {
            $needs[] = [$count, 'unpaid ' . str('booking')->plural($count) . ' to collect', 'The first hold lapses ' . self::when($sections['unpaid']['list'][0]->lapses, $now), $sections['unpaid']['href']];
        }

        if ($count = (int) ($sections['money']['refunds']->payments ?? 0)) {
            $needs[] = [$count, str('refund')->plural($count) . ' to send back', '₱ ' . number_format((float) $sections['money']['refunds']->amount, 2) . ' in all', route('admin.record.payment', ['status' => Payment::REFUND_DUE])];
        }

        if ($count = $sections['messages']['count'] ?? 0) {
            $needs[] = [$count, 'unread ' . str('message')->plural($count), 'The latest came ' . $sections['messages']['list'][0]->created_at->diffForHumans(), route('admin.message', ['filter' => 'unread'])];
        }

        if ($count = collect($sections['vehicles'] ?? [])->filter(fn ($sailing) => $sailing->deck > 0 && $sailing->vehicles >= $sailing->deck)->count()) {
            $needs[] = [$count, 'full cargo ' . str('deck')->plural($count), 'No more vehicles fit on ' . ($count === 1 ? 'this sailing' : 'these sailings'), route('admin.cargo')];
        }

        if ($count = count($sections['watch']['idle'] ?? [])) {
            $needs[] = [$count, str('vessel')->plural($count) . ' with no sailing ahead', $sections['watch']['idle']->take(3)->pluck('name')->join(', ') . ($count > 3 ? ' and more' : ''), route('admin.schedule.add')];
        }

        if ($count = count($sections['watch']['filling'] ?? [])) {
            $needs[] = [$count, str('sailing')->plural($count) . ' filling up', 'The first leaves ' . self::when($sections['watch']['filling'][0]->departs, $now), route('admin.schedule')];
        }

        return $needs;
    }

    /** "at 3:40 PM", "tomorrow at 8:00 AM", "on Mon, Dec 28 at 8:00 AM". */
    private static function when(Carbon $time, Carbon $now): string
    {
        return match (true) {
            $time->isSameDay($now) => '',
            $time->isSameDay($now->copy()->addDay()) => 'tomorrow ',
            default => 'on ' . $time->format('D, M j') . ' ',
        } . 'at ' . $time->format('g:i A');
    }

    /** Paid passengers expected on each sailing and how many have been checked in at the gate. */
    private function boarding(Collection $sailings): Collection
    {
        $counts = Passenger::join('bookings', 'bookings.id', '=', 'passengers.booking_id')
            ->whereIn('bookings.schedule_id', $sailings->pluck('id'))
            ->where('bookings.status', 'Paid')
            ->selectRaw('bookings.schedule_id, count(*) as expected, count(passengers.boarded_at) as boarded')
            ->groupBy('bookings.schedule_id')
            ->toBase()->get()->keyBy('schedule_id');

        return $sailings->map(function ($sailing) use ($counts) {
            $sailing->expected = (int) ($counts[$sailing->id]->expected ?? 0);
            $sailing->boarded = (int) ($counts[$sailing->id]->boarded ?? 0);

            return $sailing;
        });
    }

    /** Deck spaces taken on each sailing (a truck takes two, a motorcycle half); the vessel's own capacity is `deck`. */
    private function vehicles(Collection $sailings): Collection
    {
        $room = BookingCargo::room($sailings->pluck('trip'));

        return $sailings->each(fn ($sailing) => $sailing->vehicles = $room[$sailing->id]['deck']['spaces']['used']);
    }

    /** Paid money by payment_date: today, this month (and per method), last month, and each month of this year. */
    private function money(Carbon $now): array
    {
        $thisMonth = $now->format('Y-m');
        $lastMonth = $now->copy()->startOfMonth()->subMonth();

        // Per day here and per month in PHP: MONTH() is MySQL-only and the tests run on SQLite
        $payments = Payment::where('payment_status', 'Paid')
            ->where('payment_date', '>=', $now->copy()->startOfYear()->min($lastMonth)->toDateString())
            ->selectRaw('payment_date, payment_method, sum(payment_amount) as payment_amount')
            ->groupBy('payment_date', 'payment_method')
            ->toBase()->get();

        $year = array_fill(1, 12, 0.0);
        $today = $month = $last = 0.0;
        $methods = [];

        foreach ($payments as $payment) {
            $date = substr((string) $payment->payment_date, 0, 10);
            $amount = (float) $payment->payment_amount;

            if (str_starts_with($date, $now->format('Y'))) {
                $year[(int) substr($date, 5, 2)] += $amount;
            }
            if ($date === $now->toDateString()) {
                $today += $amount;
            }
            if (str_starts_with($date, $thisMonth)) {
                $month += $amount;
                // The column holds "gcash" and "Gcash" alike, so labels are merged
                $method = PaymentsTable::methodLabel($payment->payment_method) ?: 'Not recorded';
                $methods[$method] = ($methods[$method] ?? 0) + $amount;
            }
            if (str_starts_with($date, $lastMonth->format('Y-m'))) {
                $last += $amount;
            }
        }

        arsort($methods);

        return [
            'today' => $today,
            'month' => $month,
            'lastMonth' => $last,
            'lastMonthName' => $lastMonth->format('F'),
            // Percent against last month; null when last month had no paid revenue (nothing to compare with)
            'change' => $last > 0 ? (int) round(($month - $last) / $last * 100) : null,
            'year' => array_values($year),
            'yearTotal' => array_sum($year),
            'methods' => array_filter($methods),
            'refunds' => Gate::allows('refunds')
                ? Payment::where('payment_status', Payment::REFUND_DUE)->selectRaw('count(*) as payments, coalesce(sum(payment_amount), 0) as amount')->toBase()->first()
                : null,
        ];
    }

    /** Bookings to be paid at the counter whose hold still runs, the first to lapse on top. */
    private function unpaid(): array
    {
        $open = Booking::holding()->where('bookings.status', 'Pending')
            ->whereHas('payment', fn ($q) => $q->where('payment_method', 'Otc'))
            ->whereHas('schedule', fn ($q) => $q->upcoming());

        // A round trip is two bookings on one payment, collected once
        $total = Payment::whereIn('id', (clone $open)->select('bookings.payment_id'))
            ->selectRaw('count(*) as payments, coalesce(sum(payment_amount), 0) as amount')->toBase()->first();

        // A hold ends after its hours or when the ferry leaves, so the first to lapse are among the oldest and the
        // next to sail. Ten of each, as both halves of a round trip may be among them
        $departure = fn (string $column) => Schedules::select($column)->whereColumn('schedules.id', 'bookings.schedule_id');
        $with = ['contactPerson:id,name', 'payment', 'schedule'];
        $list = (clone $open)->with($with)->oldest()->take(10)->get()
            ->merge((clone $open)->with($with)->orderBy($departure('departure_date'))->orderBy($departure('departure_time'))->take(10)->get())
            ->each(fn (Booking $booking) => $booking->lapses = $booking->heldUntil())
            ->sortBy('lapses')->unique('payment_id')->take(5)->values();

        return [
            'count' => (int) $total->payments,
            'amount' => (float) $total->amount,
            'list' => $list,
            // Who takes money goes to the cashier counter, who only reads the ledger to its unpaid rows
            'href' => route('admin.record.payment', Gate::allows('collect') ? [] : ['status' => 'Pending']),
        ];
    }

    /** The newest bookings, and how many were made today and this month. */
    private function bookings(Carbon $now): array
    {
        $since = fn (Carbon $start) => Booking::where('created_at', '>=', $start->setTimezone(config('app.timezone')))->count();

        return [
            'today' => $since($now->copy()->startOfDay()),
            'month' => $since($now->copy()->startOfMonth()),
            'list' => Booking::with(['contactPerson:id,name', 'payment:id,payment_amount', 'schedule'])
                ->withCount('passengers')->latest()->latest('id')->take(6)->get(),
        ];
    }

    private function messages(): array
    {
        $unread = Message::where('read', false);

        return ['count' => $unread->count(), 'list' => $unread->latest()->latest('id')->take(4)->get()];
    }

    /** For whoever plans the sailings: what fills up, what leaves nearly empty within two days, which vessels are idle. */
    private function watch(Collection $ahead, Carbon $now): array
    {
        $sellable = $ahead->where('capacity', '>', 0);

        return [
            'filling' => $sellable->where('percent', '>=', self::FILLING)->values(),
            'empty' => $sellable->where('percent', '<', self::NEARLY_EMPTY)->filter(fn ($sailing) => $sailing->departs->lte($now->copy()->addDays(2)))->values(),
            'idle' => Ferries::whereDoesntHave('schedules', fn ($q) => $q->upcoming())->orderBy('name')->get(['id', 'name', 'image']),
        ];
    }
}
