<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeScope;
use App\Models\Booking;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * "Today at the harbour": the back-office home of both roles. The view polls, so everything is
 * recomputed in render(). "Today" and "this month" are Manila days, as trip times are Manila time.
 */
class Dashboard extends Component
{
    use BackOfficeScope;

    /** Paid revenue per month of the current year, January first. Public so the chart can follow it. */
    public array $sales = [];

    // Called by wire:poll. Nothing to do here: render() recomputes the page.
    public function refresh(): void
    {
    }

    public function render()
    {
        $now = Carbon::now('Asia/Manila');
        $revenue = $this->revenue($now);

        $this->sales = $revenue['year'];

        $sailings = $this->sailings($now);
        $capacity = $sailings->sum('capacity');

        return view('livewire.dashboard', [
            'now' => $now,
            'sailings' => $sailings,
            'axis' => $this->axis($sailings, $now),
            'next' => Schedules::upcoming()->where('schedule_status', 'In Progress')->with('ferries:id,name')->first(),
            'bookings' => $this->bookings($now),
            'revenue' => $revenue,
            'pending' => $this->pending(),
            'seats' => [
                'sold' => $sailings->sum('sold'),
                'capacity' => $capacity,
                'percent' => $capacity ? (int) round($sailings->sum('sold') / $capacity * 100) : 0,
            ],
            'statuses' => Booking::selectRaw('status, COUNT(*) as total')->groupBy('status')->orderByDesc('total')->pluck('total', 'status'),
            'methods' => $this->methods(),
            'recentBookings' => Booking::with(['contactPerson:id,name', 'payment:id,payment_amount', 'schedule:id,departure_port,arrival_port'])
                ->latest()->latest('id')->take(6)->get(),
        ]);
    }

    /**
     * Today's sailings in departure order, each with seats sold out of capacity.
     * Sold = booked seats + paid passengers who have not picked a seat yet (the same sum the public board uses);
     * capacity = the sailing's own seat rows, or the vessel's capacity while it has none.
     */
    private function sailings(Carbon $now): Collection
    {
        $sailings = Schedules::with('ferries:id,name,capacity')
            ->where('departure_date', $now->toDateString())
            ->orderBy('departure_time')
            ->orderBy('id')
            ->get();

        $seats = Seat::whereIn('schedule_id', $sailings->pluck('id'))
            ->selectRaw("schedule_id, count(*) as seats, sum(case when seat_status = 'booked' then 1 else 0 end) as booked")
            ->groupBy('schedule_id')
            ->toBase()->get()->keyBy('schedule_id');

        $unseated = Passenger::join('bookings', 'bookings.id', '=', 'passengers.booking_id')
            ->whereIn('bookings.schedule_id', $sailings->pluck('id'))
            ->where('bookings.status', 'Paid')
            ->whereNull('passengers.seat_id')
            ->selectRaw('bookings.schedule_id, count(*) as waiting')
            ->groupBy('bookings.schedule_id')
            ->toBase()->pluck('waiting', 'schedule_id');

        return $sailings->map(function (Schedules $sailing) use ($now, $seats, $unseated) {
            $departs = NextSailings::at($sailing->departure_date, $sailing->departure_time);
            $arrives = NextSailings::at($sailing->arrival_date, $sailing->arrival_time);
            $capacity = (int) ($seats[$sailing->id]->seats ?? 0) ?: (int) $sailing->ferries?->capacity;
            $sold = min((int) ($seats[$sailing->id]->booked ?? 0) + (int) ($unseated[$sailing->id] ?? 0), $capacity);

            return (object) [
                'id' => $sailing->id,
                'number' => $sailing->schedule_number,
                'from' => $sailing->departure_port,
                'to' => $sailing->arrival_port,
                'vessel' => $sailing->ferries?->name,
                'departs' => $departs,
                'arrives' => $arrives,
                'sold' => $sold,
                'capacity' => $capacity,
                'percent' => $capacity ? (int) round($sold / $capacity * 100) : 0,
                // Only what the timetable and the schedule's own status support: no "delayed", no "on time"
                'state' => match (true) {
                    in_array($sailing->schedule_status, ['Canceled', 'Cancelled']) => 'Cancelled',
                    $sailing->schedule_status === 'Completed' => 'Completed',
                    $departs->lte($now) => 'Departed',
                    $now->diffInMinutes($departs) < 60 => 'Boarding soon',
                    default => 'Scheduled',
                },
            ];
        });
    }

    /**
     * The hours the day chart spans (an hour before the first departure to an hour after the last one, at least
     * six hours), where "now" falls on it, and each sailing's bar, all as percentages of that span.
     */
    private function axis(Collection $sailings, Carbon $now): ?array
    {
        if ($sailings->isEmpty()) {
            return null;
        }

        $day = $now->copy()->startOfDay();
        $from = max(0, $sailings->min(fn ($s) => $s->departs->hour) - 1);
        $to = min(24, max($from + 6, $sailings->max(fn ($s) => $s->departs->hour) + 2));
        $at = fn (Carbon $time) => round(min(100, max(0, ($day->diffInMinutes($time, false) / 60 - $from) / ($to - $from) * 100)), 2);

        return [
            'hours' => collect(range($from, $to, $to - $from > 12 ? 3 : 2))
                ->map(fn ($hour) => ['label' => $day->copy()->addHours($hour)->format('g A'), 'left' => round(($hour - $from) / ($to - $from) * 100, 2)])
                ->all(),
            'now' => $now->hour + $now->minute / 60 >= $from && $now->hour + $now->minute / 60 <= $to ? $at($now) : null,
            'bars' => $sailings->mapWithKeys(fn ($s) => [$s->id => ['left' => $at($s->departs), 'width' => max(1.5, $at($s->arrives) - $at($s->departs))]])->all(),
        ];
    }

    /** Bookings made today and this month, and one count per day for the last 14 days (today last). */
    private function bookings(Carbon $now): array
    {
        $month = $now->copy()->startOfMonth();
        $fortnight = $now->copy()->startOfDay()->subDays(13);

        // shortcut: reads the created_at of every booking since the start of the month on each poll; group in SQL once that is tens of thousands
        $created = Booking::where('created_at', '>=', $month->min($fortnight)->copy()->setTimezone(config('app.timezone')))
            ->toBase()->pluck('created_at')
            ->map(fn ($at) => Carbon::parse($at, config('app.timezone'))->setTimezone('Asia/Manila'));

        $daily = array_fill_keys(collect(range(13, 0))->map(fn ($i) => $now->copy()->subDays($i)->toDateString())->all(), 0);

        foreach ($created as $at) {
            if (isset($daily[$at->toDateString()])) {
                $daily[$at->toDateString()]++;
            }
        }

        return [
            'today' => $daily[$now->toDateString()],
            'month' => $created->filter(fn ($at) => $at->gte($month))->count(),
            'daily' => array_values($daily),
        ];
    }

    /** Paid revenue by payment_date: each month of this year, this month, last month, and the last 14 days. */
    private function revenue(Carbon $now): array
    {
        $thisMonth = $now->format('Y-m');
        $lastMonth = $now->copy()->startOfMonth()->subMonth();
        $fortnight = $now->copy()->subDays(13);

        // Grouped in PHP: MONTH() is MySQL-only and the tests run on SQLite.
        // shortcut: reads every paid payment of the year on each poll, switch to a grouped query once that is thousands of rows
        $payments = Payment::where('payment_status', 'Paid')
            ->where('payment_date', '>=', $now->copy()->startOfYear()->min($lastMonth)->toDateString())
            ->toBase()->get(['payment_amount', 'payment_date']);

        $year = array_fill(1, 12, 0.0);
        $months = [$thisMonth => 0.0, $lastMonth->format('Y-m') => 0.0];
        $daily = array_fill_keys(collect(range(13, 0))->map(fn ($i) => $now->copy()->subDays($i)->toDateString())->all(), 0.0);

        foreach ($payments as $payment) {
            $date = substr((string) $payment->payment_date, 0, 10);
            $amount = (float) $payment->payment_amount;

            if (str_starts_with($date, $now->format('Y'))) {
                $year[(int) substr($date, 5, 2)] += $amount;
            }
            if (isset($months[substr($date, 0, 7)])) {
                $months[substr($date, 0, 7)] += $amount;
            }
            if (isset($daily[$date])) {
                $daily[$date] += $amount;
            }
        }

        $last = $months[$lastMonth->format('Y-m')];

        return [
            'year' => array_values($year),
            'yearTotal' => array_sum($year),
            'month' => $months[$thisMonth],
            'lastMonth' => $last,
            'lastMonthName' => $lastMonth->format('F'),
            // Percent against last month; null when last month had no paid revenue (nothing to compare with)
            'change' => $last > 0 ? (int) round(($months[$thisMonth] - $last) / $last * 100) : null,
            'daily' => array_values($daily),
        ];
    }

    /** Payments still waiting to be paid: how many, how much, since when, and their share of all payments. */
    private function pending(): array
    {
        $row = Payment::selectRaw("count(*) as payments, sum(case when payment_status = 'Pending' then 1 else 0 end) as pending, "
            . "sum(case when payment_status = 'Pending' then payment_amount else 0 end) as amount, "
            . "min(case when payment_status = 'Pending' then created_at end) as oldest")->toBase()->first();

        return [
            'count' => (int) $row->pending,
            'amount' => (float) $row->amount,
            'oldest' => $row->oldest ? Carbon::parse($row->oldest, config('app.timezone'))->setTimezone('Asia/Manila') : null,
            'percent' => $row->payments ? (int) round($row->pending / $row->payments * 100) : 0,
        ];
    }

    /** Payments per method, biggest first. The column holds "gcash" and "Gcash" alike, so labels are merged. */
    private function methods(): Collection
    {
        return Payment::selectRaw('payment_method, count(*) as total')->groupBy('payment_method')->toBase()->get()
            ->groupBy(fn ($row) => PaymentsTable::methodLabel($row->payment_method) ?: 'Not recorded')
            ->map(fn ($rows) => (int) $rows->sum('total'))
            ->sortDesc();
    }
}
