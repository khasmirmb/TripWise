<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\Passenger;
use App\Models\Schedules;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The bookings desk: a list of tickets, filters that count, and the chosen booking open beside the list.
 */
class BookingsTable extends Component
{
    use BackOfficeTable;

    const STATUSES = ['Pending', 'Paid', 'Canceled'];
    const DAYS = ['' => 'Any day', 'today' => 'Today', 'tomorrow' => 'Tomorrow', 'week' => 'This week'];
    const CHANNELS = ['' => 'All', 'online' => 'Online', 'counter' => 'Counter'];

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    /** Sailing day, a key of DAYS. */
    #[Url]
    public string $day = '';

    #[Url]
    public string $channel = '';

    /** Id of the booking the clerk opened; survives polls, filters and page changes. */
    #[Url(as: 'booking')]
    public string $open = '';

    /** With nothing opened, wide screens show the first ticket. Kept, so a new booking arriving cannot swap the panel. */
    #[Locked]
    public ?int $first = null;

    protected function ability(): string
    {
        return 'bookings';
    }

    /** Once the ferry has left, or someone or something is on board, only an administrator may change the booking. */
    public static function readOnly(Booking $booking): bool
    {
        if ((auth()->user()?->role()['key'] ?? null) === 'admin') {
            return false;
        }

        $sailing = $booking->schedule;

        // A cancelled sailing never left: its passengers still need help
        return ($sailing->schedule_status !== 'Canceled' && $sailing->departsAt()->isPast())
            || (Passenger::tracksBoarding() && $booking->passengers->contains(fn ($passenger) => $passenger->boarded_at !== null))
            || (BookingCargo::tracksLoading() && $booking->cargoLines()->contains(fn ($line) => $line->loaded_at !== null));
    }

    public function show(int $booking): void
    {
        $this->open = (string) $booking;
    }

    public function close(): void
    {
        $this->first = (int) $this->open ?: $this->first;
        $this->open = '';
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'day', 'channel', 'first');
        $this->resetPage();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'status', 'day', 'channel'], true)) {
            $this->first = null;
        }
    }

    /** The list's query; leave one filter out to count what each of its choices would show. */
    private function bookings(string $without = ''): Builder
    {
        $query = Booking::query();

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('reference_number', 'like', "%$word%")
                ->orWhereHas('contactPerson', fn ($c) => $c
                    ->where('name', 'like', "%$word%")
                    ->orWhere('email', 'like', "%$word%")));
        }

        if ($without !== 'status' && in_array($this->status, self::STATUSES, true)) {
            $query->where('status', $this->status);
        }

        if ($without !== 'day') {
            $this->sailing($query, $this->day);
        }

        return $without === 'channel' ? $query : $this->paidAt($query, $this->channel);
    }

    private function sailing(Builder $query, string $day): Builder
    {
        $today = now('Asia/Manila');

        $dates = match ($day) {
            'today' => [$today, $today],
            'tomorrow' => [$today->copy()->addDay(), $today->copy()->addDay()],
            'week' => [$today->copy()->startOfWeek(), $today->copy()->endOfWeek()],
            default => null,
        };

        return $dates
            ? $query->whereIn('schedule_id', Schedules::select('id')->whereBetween('departure_date', array_map(fn ($date) => $date->toDateString(), $dates)))
            : $query;
    }

    private function paidAt(Builder $query, string $channel): Builder
    {
        return match ($channel) {
            'online' => $query->whereHas('payment', fn ($q) => $q->where('payment_method', '!=', 'Otc')),
            'counter' => $query->whereHas('payment', fn ($q) => $q->where('payment_method', 'Otc')),
            default => $query,
        };
    }

    /**
     * Unpaid bookings by how soon their hold ends, the ended ones last. heldUntil() has rules SQL cannot repeat.
     * shortcut: orders the newest 500 unpaid bookings, store the hold's end in a column when there are more at once.
     */
    private function soonestFirst(): string
    {
        $rank = $this->bookings()->with('payment:id,payment_method', 'schedule:id,departure_date,departure_time')
            ->latest('id')->limit(500)->get(['id', 'payment_id', 'schedule_id', 'created_at'])
            ->sortBy(fn ($booking) => [$booking->heldUntil()->isPast(), $booking->heldUntil()->timestamp])
            ->pluck('id')->values()
            ->map(fn ($id, $place) => 'when ' . (int) $id . ' then ' . $place);

        return $rank->isEmpty() ? '1' : "case bookings.id {$rank->implode(' ')} else 500 end";
    }

    public function render()
    {
        $statuses = $this->bookings('status')->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $anyDay = $this->bookings('day');
        $anyChannel = $this->bookings('channel');

        $bookings = $this->paged($this->bookings()
            ->with(['contactPerson', 'payment', 'schedule.ferries', 'passengers', ...(CargoRate::ready() ? ['cargo'] : [])])
            ->when($this->status === 'Pending', fn ($query) => $query->orderByRaw($this->soonestFirst()))
            ->orderBy('created_at', 'desc')->orderBy('id', 'desc'));

        $this->first ??= $bookings->first()?->id;

        $with = ['contactPerson', 'schedule.ferries', 'passengers.seat', 'payment.bookings.schedule'];
        $opened = (int) $this->open ? Booking::with($with)->find((int) $this->open) : null;

        return view('livewire.bookings-table', [
            'bookings' => $bookings,
            'counts' => [
                'status' => ['' => $statuses->sum()] + $statuses->all(),
                'day' => collect(self::DAYS)->map(fn ($label, $day) => $this->sailing(clone $anyDay, $day)->count())->all(),
                'channel' => collect(self::CHANNELS)->map(fn ($label, $channel) => $this->paidAt(clone $anyChannel, $channel)->count())->all(),
            ],
            'opened' => $opened,
            'shown' => $opened ?? ($this->first ? Booking::with($with)->find($this->first) : null),
        ]);
    }
}
