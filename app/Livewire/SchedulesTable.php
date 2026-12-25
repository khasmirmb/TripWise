<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\Ferries;
use App\Models\Ports;
use App\Models\Schedules;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

/** A week of sailings over the departures board of one day; searching or filtering lists sailings of every day. */
class SchedulesTable extends Component
{
    use BackOfficeTable;

    const WHEN = ['upcoming' => 'Upcoming', 'past' => 'Past', 'canceled' => 'Cancelled'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $origin = '';

    #[Url(except: '')]
    public string $destination = '';

    /** Day on the board (Y-m-d), today when empty. */
    #[Url(except: '')]
    public string $date = '';

    /** '' shows the day board; a key of WHEN lists sailings across all days. */
    #[Url(as: 'list', except: '')]
    public string $when = '';

    protected function ability(): string
    {
        return 'schedules';
    }

    // Choosing a day goes back to its board, which shows every sailing of that day
    public function updatedDate(): void
    {
        $this->clearFilters();
    }

    public function showDay(string $date): void
    {
        $this->date = $date;
        $this->clearFilters();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'origin', 'destination', 'when');
        $this->resetPage();
    }

    public function render()
    {
        // Public properties come from the browser: anything malformed falls back to today and the day board
        $now = Carbon::now('Asia/Manila');
        $day = Carbon::canBeCreatedFromFormat($this->date, 'Y-m-d') ? Carbon::parse($this->date, 'Asia/Manila') : $now->copy()->startOfDay();
        // Looking for something is a question about every day, not just the one on the board
        $when = isset(self::WHEN[$this->when]) ? $this->when : (trim($this->search . $this->origin . $this->destination) !== '' ? 'upcoming' : '');
        $monday = $day->copy()->startOfWeek();
        $this->date = $day->toDateString(); // so the date field shows the day on the board

        // From the Sunday before, whose overnight sailings land on Monday
        $week = Schedules::with('ferries.fares')
            ->whereBetween('departure_date', [$monday->copy()->subDay()->toDateString(), $monday->copy()->addDays(6)->toDateString()])
            ->orderBy('departure_date')->orderBy('departure_time')->get();

        $list = $when ? $this->paged($this->within($this->filtered(), $when, $now)->with('ferries.fares')) : null;
        $sailings = $list ? $list->getCollection() : $week->where('departure_date', $day->toDateString())->values();

        $everyone = $week->concat($sailings)->unique('id');
        $loads = $this->loads($everyone);

        return view('livewire.schedules-table', [
            'now' => $now,
            'day' => $day,
            'mode' => $when,
            'days' => collect(range(0, 6))->map(function ($i) use ($monday, $week, $loads) {
                $date = $monday->copy()->addDays($i);
                $running = $week->where('departure_date', $date->toDateString())->where('schedule_status', '!=', 'Canceled');
                $seats = $running->sum(fn ($sailing) => $loads[$sailing->id]['seats']);
                $sold = $running->sum(fn ($sailing) => $loads[$sailing->id]['sold']);

                return [
                    'date' => $date,
                    'sailings' => $running->count(),
                    'canceled' => $week->where('departure_date', $date->toDateString())->count() - $running->count(),
                    'seats' => $seats,
                    'sold' => $sold,
                    'percent' => $seats ? (int) round($sold / $seats * 100) : 0,
                ];
            }),
            'list' => $list,
            'sailings' => $sailings,
            'loads' => $loads,
            'vehicles' => $this->vehicles($sailings),
            // [schedule id => deck spaces taken and in all]: a truck takes two, a motorcycle half
            'spaces' => array_map(fn ($room) => $room['deck']['spaces'], BookingCargo::room($sailings)),
            // Only sailings without any booking may be deleted
            'booked' => Booking::whereIn('schedule_id', $sailings->pluck('id'))->distinct()->pluck('schedule_id')->flip(),
            // What each vessel does on this day, with the crossings that run in from the night before
            'crossings' => $week->where('schedule_status', '!=', 'Canceled')
                ->filter(fn ($sailing) => $sailing->departure_date <= $day->toDateString() && $sailing->arrival_date >= $day->toDateString())
                ->groupBy('ferry_id'),
            'fleet' => $when ? collect() : Ferries::orderBy('name')->get(['id', 'name', 'image']),
            'counts' => $when ? collect(self::WHEN)->map(fn ($label, $key) => $this->within($this->filtered(), $key, $now)->count()) : [],
            'ports' => Ports::orderBy('location')->get(['name', 'location']),
        ]);
    }

    private function filtered()
    {
        $query = Schedules::query()
            ->when($this->origin !== '', fn ($query) => $query->where('departure_port', $this->origin))
            ->when($this->destination !== '', fn ($query) => $query->where('arrival_port', $this->destination));

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($query) => $query
                ->whereHas('ferries', fn ($ferry) => $ferry->where('name', 'like', "%{$word}%"))
                ->orWhere('departure_port', 'like', "%{$word}%")
                ->orWhere('arrival_port', 'like', "%{$word}%")
                ->orWhere('schedule_number', 'like', "%{$word}%"));
        }

        return $query;
    }

    private function within($query, string $when, Carbon $now)
    {
        if ($when === 'upcoming') {
            return $query->upcoming()->where('schedule_status', '!=', 'Canceled');
        }

        return $query
            ->when($when === 'canceled', fn ($query) => $query->where('schedule_status', 'Canceled'))
            ->when($when === 'past', fn ($query) => $query
                ->where('schedule_status', '!=', 'Canceled')
                ->where(fn ($query) => $query
                    ->where('departure_date', '<', $now->toDateString())
                    ->orWhere(fn ($query) => $query
                        ->where('departure_date', $now->toDateString())
                        ->where('departure_time', '<=', $now->toTimeString()))))
            ->orderByDesc('departure_date')->orderByDesc('departure_time');
    }

    /** [schedule id => seats, sold, percent, classes [type => [seats, sold]]], from the app's one seat count. */
    private function loads(Collection $sailings): array
    {
        $left = Schedules::seatsLeft($sailings);

        return $sailings->mapWithKeys(function ($sailing) use ($left) {
            $classes = $sailing->ferries->fares->sortByDesc('price')->mapWithKeys(fn ($fare) => [
                $fare->type => ['seats' => $fare->seats, 'sold' => $fare->seats - ($left[$sailing->id][$fare->type] ?? $fare->seats)],
            ]);
            $seats = $classes->sum('seats');
            $sold = $classes->sum('sold');

            return [$sailing->id => compact('classes', 'seats', 'sold') + ['percent' => $seats ? (int) round($sold / $seats * 100) : 0]];
        })->all();
    }

    /** [schedule id => vehicles booked], or null until the cargo tables exist. */
    private function vehicles(Collection $sailings): ?Collection
    {
        if (! CargoRate::ready()) {
            return null;
        }

        return BookingCargo::where('category', 'vehicle')
            ->join('bookings', 'bookings.id', '=', 'booking_cargo.booking_id')
            ->whereIn('bookings.schedule_id', $sailings->pluck('id'))
            ->whereHas('booking', fn ($query) => $query->holding())
            ->groupBy('bookings.schedule_id')
            ->selectRaw('bookings.schedule_id, sum(booking_cargo.quantity) as total')
            ->pluck('total', 'schedule_id');
    }
}
