<?php

namespace App\Livewire;

use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Seat;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SchedulesTable extends Component
{
    use WithPagination;

    // 'admin' gets the manage actions, 'staff' is read-only
    #[Locked]
    public string $scope = 'admin';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $origin = '';

    #[Url(except: '')]
    public string $destination = '';

    #[Url(except: '')]
    public string $date = '';

    #[Url(except: '')]
    public string $month = '';

    public function mount(string $scope = 'admin'): void
    {
        abort_unless(in_array($scope, ['admin', 'staff'], true), 404);

        $this->scope = $scope;
        $this->authorizeScope();
    }

    // Any search/filter change starts again from the first page
    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->authorizeScope();
        $this->reset('search', 'origin', 'destination', 'date', 'month');
        $this->resetPage();
    }

    public function render()
    {
        // Runs on every request, so a session that lost the role stops getting data
        $this->authorizeScope();

        // Public properties come from the browser: anything malformed is ignored
        $term = trim($this->search);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) ? $this->date : null;
        $month = ctype_digit($this->month) && $this->month >= 1 && $this->month <= 12 ? (int) $this->month : null;

        $schedules = Schedules::with('ferries.fares')
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereHas('ferries', fn ($ferry) => $ferry->where('name', 'like', "%{$term}%"))
                ->orWhere('departure_port', 'like', "%{$term}%")
                ->orWhere('arrival_port', 'like', "%{$term}%")
                ->orWhere('schedule_status', 'like', "%{$term}%")
                ->orWhere('schedule_number', 'like', "%{$term}%")))
            ->when($this->origin !== '', fn ($query) => $query->where('departure_port', $this->origin))
            ->when($this->destination !== '', fn ($query) => $query->where('arrival_port', $this->destination))
            ->when($date, fn ($query) => $query->whereDate('departure_date', $date))
            ->when($month, fn ($query) => $query->whereMonth('departure_date', $month))
            ->orderBy('departure_date')
            ->orderBy('departure_time')
            ->paginate(24);

        // One grouped query for the whole page: [schedule_id => [seat_status => count]]
        $seatCounts = Seat::whereIn('schedule_id', $schedules->pluck('id'))
            ->selectRaw('schedule_id, seat_status, count(*) as total')
            ->groupBy('schedule_id', 'seat_status')
            ->get()
            ->groupBy('schedule_id')
            ->map(fn ($rows) => $rows->pluck('total', 'seat_status'));

        return view('livewire.schedules-table', [
            'schedules' => $schedules,
            // The page's sailings under one heading per departure day
            'days' => $schedules->getCollection()->groupBy('departure_date'),
            'loads' => $schedules->getCollection()->mapWithKeys(fn ($schedule) => [
                $schedule->id => self::load($seatCounts[$schedule->id] ?? collect()),
            ]),
            'ports' => Ports::orderBy('name')->get(['name', 'location']),
        ]);
    }

    /** Seats sold out of the seats on sale: the numbers behind a sailing's load bar. */
    public static function load($counts): array
    {
        $total = (int) collect($counts)->sum();
        $booked = (int) ($counts['booked'] ?? 0);

        return [
            'booked' => $booked,
            'available' => (int) ($counts['available'] ?? 0),
            'total' => $total,
            'percent' => $total ? (int) round($booked / $total * 100) : 0,
        ];
    }

    private function authorizeScope(): void
    {
        $allowed = $this->scope === 'admin' ? ['admin'] : ['admin', 'staff'];

        abort_unless(in_array(auth()->user()?->type, $allowed, true), 403);
    }
}
