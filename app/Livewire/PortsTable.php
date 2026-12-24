<?php

namespace App\Livewire;

use App\Models\Ports;
use App\Models\Schedules;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class PortsTable extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        // Runs on every request, so a session that lost the role stops getting data
        $this->authorizeAdmin();

        $term = trim($this->search);

        $ports = Ports::query()
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$term}%")
                ->orWhere('location', 'like', "%{$term}%")))
            ->orderBy('name')
            ->paginate(10);

        // Sailings that leave from and arrive at each port of the page, keyed by port name
        $sailings = fn (string $column) => Schedules::whereIn($column, $ports->pluck('name'))
            ->toBase()
            ->selectRaw("$column as port, count(*) as total")
            ->groupBy($column)
            ->pluck('total', 'port');

        return view('livewire.ports-table', [
            'ports' => $ports,
            'departures' => $sailings('departure_port'),
            'arrivals' => $sailings('arrival_port'),
        ]);
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->type === 'admin', 403);
    }
}
