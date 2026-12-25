<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Booking;
use App\Models\ContactPerson;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

class ContactsTable extends Component
{
    use BackOfficeTable;

    #[Url]
    public string $search = '';

    #[Url]
    public string $letter = '';

    protected function ability(): string
    {
        return 'contacts';
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'letter');
        $this->resetPage();
    }

    /** Every booking saves its own contact row, so one name and email is one person. */
    public static function key($contact): string
    {
        return mb_strtolower("{$contact->name}|{$contact->email}");
    }

    public function render()
    {
        // The latest row of each person: it has the phone and address they gave last
        $query = ContactPerson::whereIn('id', ContactPerson::selectRaw('max(id)')->groupByRaw('lower(name), lower(email)'));

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%$word%")
                ->orWhere('email', 'like', "%$word%")
                ->orWhere('phone', 'like', "%$word%")
                ->orWhere('address', 'like', "%$word%"));
        }

        $letters = (clone $query)->toBase()->selectRaw('upper(substr(name, 1, 1)) as letter, count(*) as total')->groupBy('letter')->orderBy('letter')->pluck('total', 'letter');

        $contacts = $this->paged($query->when($this->letter !== '', fn ($q) => $q->whereRaw('upper(substr(name, 1, 1)) = ?', [$this->letter]))
            ->orderBy('name')->orderBy('id'));

        return view('livewire.contacts-table', [
            'contacts' => $contacts,
            'letters' => $letters,
            'bookings' => $this->bookings($contacts->getCollection()),
        ]);
    }

    /** Per person on this page: how many bookings, their last trip and their next one. */
    private function bookings($contacts)
    {
        return Booking::query()->toBase()
            ->join('contact_persons', 'contact_persons.id', '=', 'bookings.contact_person_id')
            ->join('schedules', 'schedules.id', '=', 'bookings.schedule_id')
            ->whereIn(DB::raw('lower(contact_persons.email)'), $contacts->map(fn ($contact) => mb_strtolower($contact->email))->unique())
            ->orderBy('departure_date')->orderBy('departure_time')
            ->get(['name', 'email', 'bookings.id', 'status', 'departure_port', 'arrival_port', 'departure_date', 'departure_time'])
            ->groupBy(fn ($row) => self::key($row))
            ->map(function ($rows) {
                $trips = $rows->where('status', '!=', 'Canceled')
                    ->each(fn ($row) => $row->departs = Carbon::parse("{$row->departure_date} {$row->departure_time}", 'Asia/Manila'));

                return [
                    'count' => $rows->count(),
                    'last' => $trips->last(fn ($row) => $row->departs->isPast()),
                    'next' => $trips->first(fn ($row) => $row->departs->isFuture()),
                ];
            });
    }
}
