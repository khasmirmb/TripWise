<?php

namespace App\Livewire;

use App\Models\Schedules;
use App\Models\Seat;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class ScheduleSeats extends Component
{
    #[Locked]
    public int $scheduleId;

    // 'admin' can click a seat to edit it, 'staff' is read-only
    #[Locked]
    public string $scope = 'admin';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'class', except: '')]
    public string $seatClass = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(int $scheduleId, string $scope = 'admin'): void
    {
        abort_unless(in_array($scope, ['admin', 'staff'], true), 404);

        $this->scheduleId = $scheduleId;
        $this->scope = $scope;
        $this->authorizeScope();
    }

    public function clearFilters(): void
    {
        $this->authorizeScope();
        $this->reset('search', 'seatClass', 'status');
    }

    public function render()
    {
        // Runs on every request (each poll included), so a session that lost the role stops getting data
        $this->authorizeScope();

        $schedule = Schedules::with('ferries')->findOrFail($this->scheduleId);

        // One query per poll; a ferry has a few hundred seats at most, so the filters run in PHP
        $all = Seat::where('schedule_id', $this->scheduleId)->get(['id', 'seat_number', 'class', 'seat_status']);

        $term = trim($this->search);

        // The deck plan keeps every seat of a class in place; seats outside the search or status are dimmed, not removed
        $plan = $all
            ->filter(fn ($seat) => $this->seatClass === '' || $seat->class === $this->seatClass)
            ->sortBy('seat_number', SORT_NATURAL)
            ->groupBy('class')
            ->sortKeys();

        $matches = $plan->flatten()
            ->filter(fn ($seat) => ($term === '' || stripos($seat->seat_number, $term) !== false)
                && ($this->status === '' || $seat->seat_status === $this->status))
            ->pluck('id')
            ->flip();

        return view('livewire.schedule-seats', [
            'schedule' => $schedule,
            'plan' => $plan,
            'matches' => $matches,
            'classes' => $all->pluck('class')->unique()->sort()->values(),
            'total' => $all->count(),
            'booked' => $all->where('seat_status', 'booked')->count(),
            'available' => $all->where('seat_status', 'available')->count(),
        ]);
    }

    private function authorizeScope(): void
    {
        $allowed = $this->scope === 'admin' ? ['admin'] : ['admin', 'staff'];

        abort_unless(in_array(auth()->user()?->type, $allowed, true), 403);
    }
}
