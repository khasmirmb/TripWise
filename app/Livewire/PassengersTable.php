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
    public string $day = '';

    #[Url]
    public string $accommodation = '';

    #[Url]
    public string $discount = '';

    /** 'yes', 'no' or '' for everyone. */
    #[Url]
    public string $boarded = '';

    /** The passenger whose details are open. */
    public ?int $person = null;

    protected function ability(): string
    {
        return 'passengers';
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'day', 'accommodation', 'discount', 'boarded');
        $this->resetPage();
    }

    /** One name and birthday is one person, however many bookings they are on. */
    public static function key($passenger): string
    {
        return mb_strtolower("{$passenger->first_name}|{$passenger->last_name}|" . substr((string) $passenger->birthdate, 0, 10));
    }

    /** Passengers with their sailing, narrowed by every filter except the one named. */
    private function filtered(string $except = '')
    {
        $query = Passenger::query()->select('passengers.*')
            ->join('bookings', 'bookings.id', '=', 'passengers.booking_id')
            ->join('schedules', 'schedules.id', '=', 'bookings.schedule_id')
            ->when($except !== 'day' && validator(['day' => $this->day], ['day' => 'required|date_format:Y-m-d'])->passes(), fn ($q) => $q->where('schedules.departure_date', $this->day))
            ->when($except !== 'accommodation' && $this->accommodation !== '', fn ($q) => $q->where('passengers.accommodation', $this->accommodation))
            ->when($except !== 'discount' && $this->discount !== '', fn ($q) => $q->where('passengers.discount_type', $this->discount));

        if ($except !== 'boarded' && $this->boarded !== '' && Passenger::tracksBoarding()) {
            // Only a paid ticket can still be missing at the gate
            $this->boarded === 'yes' ? $query->whereNotNull('passengers.boarded_at') : $query->whereNull('passengers.boarded_at')->where('bookings.status', 'Paid');
        }

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('passengers.first_name', 'like', "%$word%")
                ->orWhere('passengers.middle_name', 'like', "%$word%")
                ->orWhere('passengers.last_name', 'like', "%$word%")
                ->orWhere('bookings.reference_number', 'like', "%$word%"));
        }

        return $query;
    }

    /** How many passengers there are per value of a column, with that column's own filter left out. */
    private function counts(string $column, string $filter)
    {
        return $this->filtered($filter)->toBase()->select($column)->selectRaw('count(*) as total')->groupBy($column)->orderBy($column);
    }

    public function render()
    {
        $today = now('Asia/Manila')->toDateString();
        $tracks = Passenger::tracksBoarding();

        // Coming sailings first, soonest on top; then past ones, latest on top
        $passengers = $this->paged($this->filtered()->with(['booking:id,reference_number,status,schedule_id', 'booking.schedule.ferries:id,name,image', 'seat:id,seat_number'])
            ->orderByRaw('case when schedules.departure_date >= ? then schedules.departure_date else ? end', [$today, '9999-12-31'])
            ->orderByDesc('schedules.departure_date')->orderBy('schedules.departure_time')->orderBy('schedules.id')
            ->orderBy('passengers.last_name')->orderBy('passengers.first_name')->orderBy('passengers.id'));

        // Everyone booked on each sailing shown here, whatever the filters and the page
        $sailings = Passenger::query()->toBase()->join('bookings', 'bookings.id', '=', 'passengers.booking_id')
            ->where('bookings.status', '!=', 'Canceled')
            ->whereIn('schedule_id', $passengers->pluck('booking.schedule_id')->unique())
            ->selectRaw('schedule_id, count(*) as people, ' . ($tracks ? 'count(passengers.boarded_at)' : '0') . ' as boarded')
            ->groupBy('schedule_id')->get()->keyBy('schedule_id');

        $person = $this->person ? Passenger::with(['booking.contactPerson', 'seat:id,seat_number'])->find($this->person) : null;

        return view('livewire.passengers-table', [
            'passengers' => $passengers,
            'sailings' => $sailings,
            'tracks' => $tracks,
            'trips' => $this->trips($passengers->getCollection()),
            'days' => $this->counts('schedules.departure_date', 'day')->where('schedules.departure_date', '>=', $today)->limit(6)->pluck('total', 'departure_date'),
            'classes' => $this->counts('passengers.accommodation', 'accommodation')->pluck('total', 'accommodation'),
            'discounts' => $this->counts('passengers.discount_type', 'discount')->pluck('total', 'discount_type'),
            'gate' => $tracks ? $this->filtered('boarded')->toBase()->select([])
                ->selectRaw("count(passengers.boarded_at) as yes, sum(case when passengers.boarded_at is null and bookings.status = 'Paid' then 1 else 0 end) as no")->first() : null,
            'opened' => $person,
            'personTrips' => $person ? Passenger::with(['booking.schedule', 'seat:id,seat_number'])
                ->where($person->only('first_name', 'last_name', 'birthdate'))->latest('id')->limit(10)->get() : collect(),
        ]);
    }

    /** Trips per person on this page, as [key() => count]; cancelled bookings are not trips. */
    private function trips($passengers)
    {
        return Passenger::query()->toBase()
            ->join('bookings', 'bookings.id', '=', 'passengers.booking_id')
            ->where('bookings.status', '!=', 'Canceled')
            ->whereIn('last_name', $passengers->pluck('last_name')->unique())
            ->whereIn('birthdate', $passengers->pluck('birthdate')->unique())
            ->selectRaw('first_name, last_name, birthdate, count(*) as total')
            ->groupBy('first_name', 'last_name', 'birthdate')->get()
            ->groupBy(fn ($row) => self::key($row))
            ->map(fn ($rows) => (int) $rows->sum('total'));
    }
}
