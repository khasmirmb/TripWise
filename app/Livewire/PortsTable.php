<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Ferries;
use App\Models\Ports;
use App\Models\Schedules;
use App\Support\PortTowns;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The ports: a list to choose from, and the card of the chosen one. Adding or editing one takes the page. */
class PortsTable extends Component
{
    use BackOfficeTable;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    // The form: empty shows the list, "new" adds a port, an id edits that port.
    // Untyped: the address bar can put any text here.
    #[Url(as: 'edit', except: '', history: true)]
    public $form = '';

    // Id of the port whose card is open; anything unknown is the first of the list. Untyped for the same reason.
    #[Url(as: 'port', except: 0)]
    public $shown = 0;

    protected function ability(): string
    {
        return 'fleet';
    }

    public function mount(): void
    {
        // A rejected form comes back here: reopen it with what was typed
        if (session()->has('errors')) {
            $this->form = old('id') ?: 'new';
        }
    }

    public function show(int $id): void
    {
        $this->shown = $id;
    }

    public function open(?int $id = null): void
    {
        $this->resetErrorBag();
        $this->form = $id ?: 'new';
        $this->shown = $id ?: $this->shown;
    }

    public function close(): void
    {
        $this->form = '';
    }

    public function render()
    {
        $port = is_numeric($this->form) ? Ports::find($this->form) : null;

        if ($this->form === 'new' || $port) {
            return view('livewire.ports-table', [
                'editing' => true,
                'port' => $port,
                // With the town a rejected form had, which may be one that was typed
                'cities' => PortTowns::options(is_string(old('location')) ? old('location') : $port?->location),
                'others' => $this->others($port),
            ]);
        }

        $term = trim(mb_substr($this->search, 0, 100));

        $ports = $this->paged(Ports::query()
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$term}%")
                ->orWhere('location', 'like', "%{$term}%")))
            ->orderBy('name'));

        // The open card stays when the list is on another page
        $place = (is_numeric($this->shown) ? Ports::find($this->shown) : null) ?? $ports->first();
        $today = now('Asia/Manila')->toDateString();
        $running = fn () => Schedules::where('schedule_status', '!=', 'Canceled');

        return view('livewire.ports-table', [
            'editing' => false,
            'ports' => $ports,
            'total' => $term === '' ? $ports->total() : Ports::count(),
            'place' => $place,
            'leaving' => $running()->where('departure_date', $today)->whereIn('departure_port', $ports->pluck('name')->push($place?->name))
                ->toBase()->selectRaw('departure_port, count(*) as total')->groupBy('departure_port')->pluck('total', 'departure_port'),
            'arriving' => $place ? $running()->where('arrival_date', $today)->where('arrival_port', $place->name)->count() : 0,
            'next' => $place ? Schedules::upcoming()->where('departure_port', $place->name)->first() : null,
            'crossings' => $place ? Ports::crossings($place->name) : collect(),
            'ferries' => Ferries::get(['id', 'name', 'image'])->keyBy('id'),
            // Past schedules count too: any of them keeps the port from being deleted
            'used' => $place && Schedules::where('departure_port', $place->name)->orWhere('arrival_port', $place->name)->exists(),
        ]);
    }

    /** Every other port as a possible destination, with the route that already goes there or what was just typed. */
    private function others(?Ports $port): Collection
    {
        if (! Ports::ready()) {
            return collect();
        }

        $out = $port ? DB::table('port_routes')->where('from_port_id', $port->id)->get()->keyBy('to_port_id') : collect();
        $back = $port ? DB::table('port_routes')->where('to_port_id', $port->id)->get()->keyBy('from_port_id') : collect();
        $upcoming = $port ? Schedules::upcoming()->reorder()->where('departure_port', $port->name)
            ->toBase()->selectRaw('arrival_port, count(*) as total')->groupBy('arrival_port')->pluck('total', 'arrival_port') : collect();
        $posted = session()->hasOldInput() ? (array) old('routes') : null;

        return Ports::whereKeyNot($port?->id ?? 0)->orderBy('name')->get()->map(function ($other) use ($out, $back, $upcoming, $posted) {
            $route = $out[$other->id] ?? null;
            $return = $back[$other->id] ?? null;
            $typed = $posted[$other->id] ?? null;
            $minutes = ($route ?? $return)?->crossing_minutes;

            return [
                'id' => $other->id,
                'place' => Ports::place($other->name),
                'city' => $other->location,
                'latitude' => $other->latitude,
                'longitude' => $other->longitude,
                'closed' => $other->isClosed(),
                'on' => $posted !== null ? $typed !== null : $route !== null,
                'open' => $typed ? ! empty($typed['open']) : (bool) ($route->is_active ?? true),
                // On for a new route, and while the way back is the same: the one form then keeps both in step
                'both' => $typed ? ! empty($typed['both']) : (! $route || ($return
                    && $return->crossing_minutes == $route->crossing_minutes && $return->is_active == $route->is_active)),
                'hours' => $typed['hours'] ?? ($minutes === null ? '' : intdiv($minutes, 60)),
                'minutes' => $typed['minutes'] ?? ($minutes === null ? 0 : $minutes % 60),
                'upcoming' => (int) ($upcoming[$other->name] ?? 0),
            ];
        });
    }
}
