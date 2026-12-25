<?php

namespace App\Livewire;

use App\Models\Schedules;
use Carbon\Carbon;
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
    public static function status(Schedules $sailing, Carbon $now): string
    {
        $departs = $sailing->departsAt();
        $stage = $sailing->stage($now);

        return match (true) {
            $stage === 'Departed' => 'Sailed',
            $stage !== 'Scheduled' => $stage,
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

    public function render()
    {
        $origins = Schedules::openOnline()->reorder()->distinct()->orderBy('departure_port')->pluck('departure_port');

        $sailings = Schedules::with('ferries.fares')->openOnline()
            ->when($origins->contains($this->from), fn ($q) => $q->where('departure_port', $this->from))
            ->limit(6)->get();

        return view('livewire.next-sailings', [
            'origins' => $origins,
            'sailings' => $sailings,
            'seatsLeft' => Schedules::seatsLeft($sailings),
            'now' => Carbon::now('Asia/Manila'),
        ]);
    }
}
