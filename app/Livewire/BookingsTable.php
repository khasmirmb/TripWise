<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Booking;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Bookings list of the admin and staff back office: live search, status filter, pagination.
 */
class BookingsTable extends Component
{
    use BackOfficeTable;

    const STATUSES = ['Paid', 'Pending', 'Canceled'];

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    public function render()
    {
        $query = Booking::query();

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('reference_number', 'like', "%$word%")
                ->orWhereHas('contactPerson', fn ($c) => $c
                    ->where('name', 'like', "%$word%")
                    ->orWhere('email', 'like', "%$word%")));
        }

        // Bookings per status for the filter tabs: they follow the search, not the tab that is open
        $counts = (clone $query)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('livewire.bookings-table', [
            'bookings' => $query->with(['contactPerson', 'payment', 'schedule.ferries', 'passengers.seat'])
                ->when(in_array($this->status, self::STATUSES, true), fn ($q) => $q->where('status', $this->status))
                ->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate(10),
            'counts' => $counts->map(fn ($total) => (int) $total),
        ]);
    }
}
