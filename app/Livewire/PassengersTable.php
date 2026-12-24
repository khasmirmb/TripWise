<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Passenger;
use Livewire\Attributes\Url;
use Livewire\Component;

class PassengersTable extends Component
{
    use BackOfficeTable;

    #[Url]
    public string $search = '';

    #[Url]
    public string $accommodation = '';

    public function clearFilters(): void
    {
        $this->reset('search', 'accommodation');
        $this->resetPage();
    }

    public function render()
    {
        // The values passengers actually carry (a free-text column), not the accommodations table
        $accommodations = Passenger::query()->distinct()->orderBy('accommodation')->pluck('accommodation');

        // Relationships instead of a join: a join would overwrite the passenger's own id / created_at
        $query = Passenger::with('booking:id,reference_number')
            ->when($accommodations->contains($this->accommodation), fn ($q) => $q->where('accommodation', $this->accommodation));

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('first_name', 'like', "%$word%")
                ->orWhere('middle_name', 'like', "%$word%")
                ->orWhere('last_name', 'like', "%$word%")
                ->orWhereHas('booking', fn ($b) => $b->where('reference_number', 'like', "%$word%")));
        }

        return view('livewire.passengers-table', [
            'passengers' => $query->latest()->latest('id')->paginate(10),
            'accommodations' => $accommodations,
        ]);
    }
}
