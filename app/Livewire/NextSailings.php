<?php

namespace App\Livewire;

use App\Models\Passenger;
use App\Models\Schedules;
use App\Models\Seat;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Component;

// The home page departures board. It polls, so a ferry drops off the list when it leaves.
class NextSailings extends Component
{
    // Origin filter chip. Client-tamperable, so it is only applied when it names a port sailings really leave from.
    public string $from = '';

    /** Trip times are stored as Manila wall-clock time. */
    public static function at(string $date, string $time): Carbon
    {
        return Carbon::parse("$date $time", 'Asia/Manila');
    }

    /** The board's status line. Only what the timetable supports: no "delayed", no "on time". */
    public static function status(Carbon $departs, Carbon $now): string
    {
        return match (true) {
            $departs->lte($now) => 'Sailed',
            $now->diffInMinutes($departs) < 60 => 'Boarding soon',
            $departs->isSameDay($now) => 'Leaves today',
            $departs->isSameDay($now->copy()->addDay()) => 'Leaves tomorrow',
            default => 'Leaves ' . $departs->format('D, M j'),
        };
    }

    /** "2 h 10 min", "42 min", "1 d 3 h". The page then ticks the seconds itself. */
    public static function duration(int $minutes): string
    {
        [$d, $h, $m] = [intdiv($minutes, 1440), intdiv($minutes % 1440, 60), $minutes % 60];

        return match (true) {
            $d > 0 => "$d d $h h",
            $h > 0 => $m ? "$h h $m min" : "$h h",
            default => "$m min",
        };
    }

    /**
     * Seats still for sale as [schedule id][class] => ['left' => n, 'of' => n].
     * Same sum as SailingPicker::seatsLeft, so the board never promises a seat the next page refuses:
     * the fare's seats, minus booked seats, minus paid passengers who have not picked a seat yet.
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
                $left[$sailing->id][$fare->type] = [
                    'left' => max(0, $fare->seats - ($taken[$sailing->id][$fare->type] ?? 0)),
                    'of' => $fare->seats,
                ];
            }
        }

        return $left;
    }

    public function render()
    {
        $origins = Schedules::upcoming()->reorder()->distinct()->orderBy('departure_port')->pluck('departure_port');

        $sailings = Schedules::with('ferries.fares')->upcoming()
            ->when($origins->contains($this->from), fn ($q) => $q->where('departure_port', $this->from))
            ->limit(6)->get();

        return view('livewire.next-sailings', [
            'origins' => $origins,
            'sailings' => $sailings,
            'seatsLeft' => $this->seatsLeft($sailings),
            'now' => Carbon::now('Asia/Manila'),
        ]);
    }
}
