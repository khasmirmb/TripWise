<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeScope;
use App\Models\Passenger;
use App\Models\Schedules;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The manifest of one sailing: who is on board, who is not yet, and the printed list for the coast guard. */
class BoardingList extends Component
{
    use BackOfficeScope;

    // No type: the address may hold anything until mount() has looked it up
    #[Locked, Url(as: 'sailing')]
    public $sailingId = null;

    /** Day whose sailings are offered (Y-m-d). */
    public string $date = '';

    // Not in the address bar: a search is usually somebody's name
    public string $search = '';

    /** '' everyone, 'boarded' or 'waiting'. */
    public string $show = '';

    protected function ability(): string
    {
        return 'scan';
    }

    /** The sailing the address asks for, or the next departure. */
    public static function sailingOrNext(mixed $id): ?Schedules
    {
        return (is_numeric($id) ? Schedules::find((int) $id) : null)
            ?? Schedules::upcoming()->where('schedule_status', 'In Progress')->first();
    }

    /** "Zamboanga Port" reads better as "Zamboanga" on a board. */
    public static function place(string $port): string
    {
        return trim(Str::replaceLast('Port', '', $port));
    }

    public static function sailingsOn(string $date): Collection
    {
        return Schedules::with('ferries')->where('departure_date', $date)->orderBy('departure_time')->orderBy('id')->get();
    }

    /** Paid passengers per sailing and class: [schedule id][class] => ['total' => 64, 'boarded' => 38]. */
    public static function tally(array $sailingIds): array
    {
        $boarded = Passenger::tracksBoarding() ? 'count(passengers.boarded_at)' : '0';
        $tally = [];

        Passenger::join('bookings', 'bookings.id', '=', 'passengers.booking_id')
            ->where('bookings.status', 'Paid')
            ->whereIn('bookings.schedule_id', $sailingIds)
            ->selectRaw("bookings.schedule_id, passengers.accommodation as class, count(*) as total, {$boarded} as boarded")
            ->groupBy('bookings.schedule_id', 'passengers.accommodation')
            ->orderBy('passengers.accommodation')
            ->toBase()->get()
            ->each(function ($row) use (&$tally) {
                $tally[$row->schedule_id][$row->class] = ['total' => (int) $row->total, 'boarded' => (int) $row->boarded];
            });

        return $tally;
    }

    public function mount(): void
    {
        $sailing = static::sailingOrNext($this->sailingId);

        $this->sailingId = $sailing?->id;
        $this->date = $sailing->departure_date ?? Carbon::now('Asia/Manila')->toDateString();
    }

    public function choose(int $sailingId): void
    {
        $this->sailingId = Schedules::findOrFail($sailingId)->id;
        $this->reset('search', 'show');
    }

    public function updatedDate(): void
    {
        if (! Carbon::canBeCreatedFromFormat($this->date, 'Y-m-d')) {
            $this->date = Carbon::now('Asia/Manila')->toDateString();
        }

        $sailings = static::sailingsOn($this->date);

        $this->sailingId = ($sailings->first(fn ($sailing) => $sailing->isOpen()) ?? $sailings->first())?->id;
        $this->reset('search', 'show');
    }

    /** Take somebody off the boarded list again, only while the ferry is still here. */
    public function undo(int $passengerId): void
    {
        $this->resetErrorBag();

        if (! Passenger::tracksBoarding()) {
            return;
        }

        if (! Schedules::findOrFail($this->sailingId)->isOpen()) {
            $this->addError('undo', 'This sailing has left or was cancelled, so its boarding list can no longer change.');

            return;
        }

        Passenger::whereKey($passengerId)
            ->whereHas('booking', fn ($q) => $q->where('schedule_id', $this->sailingId))
            ->update(['boarded_at' => null]);
    }

    public function render()
    {
        $sailing = Schedules::with('ferries')->find($this->sailingId);
        $sailings = static::sailingsOn($this->date);

        // One ferry carries a few hundred people, so search and filter run in PHP and the printed list stays complete
        $everyone = $sailing
            ? Passenger::with('seat', 'booking')
                ->whereHas('booking', fn ($q) => $q->where('schedule_id', $sailing->id)->where('status', 'Paid'))
                ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get()
            : collect();

        $words = preg_split('/\s+/', mb_strtolower(mb_substr($this->search, 0, 100)), -1, PREG_SPLIT_NO_EMPTY);

        $shown = $everyone->filter(function ($passenger) use ($words) {
            if ($this->show !== '' && ($passenger->boarded_at !== null) !== ($this->show === 'boarded')) {
                return false;
            }

            $text = mb_strtolower("{$passenger->first_name} {$passenger->middle_name} {$passenger->last_name} {$passenger->seat?->seat_number} {$passenger->booking->reference_number}");

            return collect($words)->every(fn ($word) => str_contains($text, $word));
        });

        return view('livewire.boarding-list', [
            'sailing' => $sailing,
            'sailings' => $sailings,
            'tally' => static::tally($sailings->pluck('id')->push($this->sailingId)->filter()->all()),
            'tracks' => Passenger::tracksBoarding(),
            'everyone' => $everyone,
            'classes' => $shown->groupBy('accommodation')->sortKeys(),
        ]);
    }
}
