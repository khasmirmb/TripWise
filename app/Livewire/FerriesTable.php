<?php

namespace App\Livewire;

use App\Models\Ferries;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class FerriesTable extends Component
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

        $ferries = Ferries::with('fares')
            ->withCount('schedules')
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$term}%")
                ->orWhere('capacity', 'like', "%{$term}%")))
            ->orderBy('id', 'desc')
            ->paginate(10);

        return view('livewire.ferries-table', compact('ferries'));
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->type === 'admin', 403);
    }
}
