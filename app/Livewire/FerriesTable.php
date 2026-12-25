<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Ferries;
use App\Models\Ports;
use App\Models\Schedules;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The fleet: a list of vessels, and the page of the chosen one below it. */
class FerriesTable extends Component
{
    use BackOfficeTable;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    // Id of the vessel whose page is open; anything unknown is the first of the list.
    // Untyped: the address bar can put any text here.
    #[Url(as: 'vessel', except: 0)]
    public $ship = 0;

    protected function ability(): string
    {
        return 'fleet';
    }

    // A method, not $set: what the address keeps counts as a filter and would go back to page 1
    public function show(int $id): void
    {
        $this->ship = $id;
    }

    public function render()
    {
        $term = trim(mb_substr($this->search, 0, 100));

        $ferries = $this->paged(Ferries::query()
            ->when($term !== '', fn ($query) => $query->where('name', 'like', "%{$term}%"))
            ->orderBy('name'));

        // The open vessel stays when the list is on another page
        $ferry = (is_numeric($this->ship) ? Ferries::find($this->ship) : null) ?? $ferries->first();
        $ferry?->load('fares')->loadCount('schedules');

        $sailings = $ferry
            ? Schedules::upcoming()->where('ferry_id', $ferry->id)->limit(8)->get()
                ->each->setRelation('ferries', $ferry)
            : collect();

        return view('livewire.ferries-table', [
            'ferries' => $ferries,
            'ferry' => $ferry,
            'fleetSize' => $term === '' ? $ferries->total() : Ferries::count(),
            'crossings' => Ports::crossings()->groupBy('ferry_id'),
            'sailings' => $sailings,
            'seatsLeft' => Schedules::seatsLeft($sailings),
            'today' => $this->today(),
        ]);
    }

    /**
     * What each vessel is doing by the timetable, [ferry id => text]: at sea, or still to leave today.
     * Never a live position.
     */
    private function today()
    {
        $now = now('Asia/Manila');

        return Schedules::where('schedule_status', '!=', 'Canceled')
            ->where('departure_date', '<=', $now->toDateString())
            ->where('arrival_date', '>=', $now->toDateString())
            ->orderBy('departure_date')->orderBy('departure_time')
            ->get()
            ->filter(fn ($sailing) => NextSailings::at($sailing->arrival_date, $sailing->arrival_time)->gt($now))
            ->unique('ferry_id')
            ->mapWithKeys(fn ($sailing) => [$sailing->ferry_id => $sailing->departsAt()->lte($now)
                ? 'At sea, due in ' . Ports::place($sailing->arrival_port) . ' at ' . date('g:i A', strtotime($sailing->arrival_time))
                : 'Leaves ' . Ports::place($sailing->departure_port) . ' today at ' . $sailing->departsAt()->format('g:i A')]);
    }
}
