<?php

namespace App\Livewire;

use App\Models\Schedules;
use Carbon\Carbon;
use Livewire\Component;

// The board beside the staff sign-in form. Anyone can see it, so it holds only what the public timetable says.
class PortBoard extends Component
{
    public function render()
    {
        $now = Carbon::now('Asia/Manila');

        [$gone, $left] = Schedules::with('ferries')
            ->where('departure_date', $now->toDateString())
            ->orderBy('departure_time')
            ->get()
            ->partition(fn ($sailing) => $sailing->departsAt()->lte($now));

        // The one that just left, then what is still to come
        $sailings = $gone->take(-1)->concat($left)->take(5);

        return view('livewire.port-board', [
            'now' => $now,
            'sailings' => $sailings,
            'next' => $left->isEmpty() ? Schedules::with('ferries')->upcoming()->first() : null,
        ]);
    }
}
