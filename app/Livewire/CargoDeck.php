<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeScope;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\Schedules;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The cargo officer's page: one sailing's vehicle deck and its loading list.
 */
class CargoDeck extends Component
{
    use BackOfficeScope;

    /** Days on the strip, starting yesterday so last night's loading list can still be opened. */
    const DAYS = 15;

    #[Url(except: '')]
    public string $sailing = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** Show only what is paid and not on board yet. A search looks through everything. */
    #[Url(as: 'to_load', except: false)]
    public bool $waiting = false;

    protected function ability(): string
    {
        return 'cargo';
    }

    public function mount(): void
    {
        if (CargoRate::ready() && ! $this->current()) {
            $sailings = $this->sailings();
            $this->sailing = (string) $this->next($sailings, $this->booked($sailings->pluck('id')))?->id;
        }
    }

    public function choose(string $sailing): void
    {
        $this->sailing = $sailing;
        $this->reset('search');
        $this->resetErrorBag();
    }

    public function showDay(string $date): void
    {
        $sailings = $this->sailings()->where('departure_date', $date);

        $this->choose((string) ($this->next($sailings, $this->booked($sailings->pluck('id'))) ?? $sailings->first())?->id);
    }

    public function markLoaded(int $line): void
    {
        $this->setLoaded($line, true);
    }

    public function undoLoaded(int $line): void
    {
        $this->setLoaded($line, false);
    }

    private function setLoaded(int $id, bool $loaded): void
    {
        $this->resetErrorBag();
        abort_unless(CargoRate::ready() && BookingCargo::tracksLoading(), 404);

        $sailing = $this->current();
        $line = $this->lines($sailing)->firstWhere('id', $id);

        $problem = match (true) {
            ! $line => 'That booking is no longer on this sailing. The list has been refreshed.',
            ! $sailing->isOpen() => 'This sailing is closed, so its loading list can no longer change.',
            $line->booking->status !== 'Paid' => "$line->name on booking {$line->booking->reference_number} is not paid yet. Send the owner to the ticket counter first.",
            default => null,
        };

        // One conditional update decides, so two officers cannot both load it and a cancelled or moved booking is not touched
        if (! $problem && ! BookingCargo::whereKey($id)
            ->{$loaded ? 'whereNull' : 'whereNotNull'}('loaded_at')
            ->whereHas('booking', fn ($q) => $q->where('schedule_id', $sailing->id)->where('status', 'Paid'))
            ->update(['loaded_at' => $loaded ? now() : null])) {
            $problem = $loaded ? "$line->name is already marked as loaded." : "$line->name is not marked as loaded.";
        }

        if ($problem) {
            $this->addError('load', $problem);
        }
    }

    private function current(): ?Schedules
    {
        return Schedules::with('ferries')->find((int) $this->sailing);
    }

    /** Every sailing on the day strip. */
    private function sailings(): Collection
    {
        $from = Carbon::yesterday('Asia/Manila');

        return Schedules::with('ferries')
            ->whereBetween('departure_date', [$from->toDateString(), $from->copy()->addDays(self::DAYS - 1)->toDateString()])
            ->orderBy('departure_date')->orderBy('departure_time')->orderBy('id')->get();
    }

    /** The first sailing still to leave that carries vehicles, or simply the first still to leave. */
    private function next(Collection $sailings, array $booked): ?Schedules
    {
        $open = $sailings->filter->isOpen();

        return $open->first(fn ($s) => ! empty($booked[$s->id]['vehicle'])) ?? $open->first();
    }

    /** Pieces booked as [schedule id][category] => quantity, counted like BookingCargo::vehiclesOn(). */
    private function booked(Collection $ids): array
    {
        $booked = [];

        $rows = Booking::holding()->whereIn('bookings.schedule_id', $ids)
            ->join('booking_cargo', 'booking_cargo.booking_id', '=', 'bookings.id')
            ->selectRaw('bookings.schedule_id, booking_cargo.category, sum(booking_cargo.quantity) as total')
            ->groupBy('bookings.schedule_id', 'booking_cargo.category')
            ->toBase()->get();

        foreach ($rows as $row) {
            $booked[$row->schedule_id][$row->category] = (int) $row->total;
        }

        return $booked;
    }

    /** The loading list of a sailing, oldest booking first so nobody's place jumps around. */
    private function lines(?Schedules $sailing): Collection
    {
        return BookingCargo::with('booking.contactPerson', 'booking.payment', 'booking.schedule')
            ->whereHas('booking', fn ($q) => $q->where('schedule_id', $sailing?->id)->holding())
            ->orderBy('id')->get();
    }

    /** "ABC 1234", "abc-1234" and "ABC1234" are the same plate. */
    private static function plain(?string $text): string
    {
        return mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $text));
    }

    /** The same plate or reference on other sailings still to leave, for a driver who queued for the wrong ferry. */
    private function elsewhere(string $term): Collection
    {
        $plain = fn ($column) => "replace(replace($column, ' ', ''), '-', '') like ?";

        return BookingCargo::with('booking.schedule')
            ->whereHas('booking', fn ($q) => $q->holding()
                ->whereIn('schedule_id', Schedules::upcoming()->reorder()->where('schedule_status', 'In Progress')->select('id')))
            ->where(fn ($q) => $q
                ->whereRaw($plain('details'), ["%$term%"])
                ->orWhereHas('booking', fn ($b) => $b->whereRaw($plain('reference_number'), ["%$term%"])))
            ->limit(20)->get()->unique('booking_id')->take(3);
    }

    /** One entry per vehicle: a line of two cars is drawn twice, each with its own plate when both were given. */
    private function vehicles(Collection $lines): Collection
    {
        return $lines->where('category', 'vehicle')->flatMap(function ($line) {
            $plates = preg_split('/\s*(?:[,;\/&\n]|\band\b)\s*/i', (string) $line->details, -1, PREG_SPLIT_NO_EMPTY);

            return array_map(fn ($i) => [
                'line' => $line,
                'plate' => count($plates) === (int) $line->quantity ? $plates[$i] : $line->details,
            ], range(0, $line->quantity - 1));
        })->values();
    }

    /** The drawing: a truck is as long as its spaces, and two motorcycles of half a space share one. */
    private function cells(Collection $vehicles): Collection
    {
        [$small, $whole] = $vehicles->partition(fn ($vehicle) => $vehicle['line']->deck_spaces !== null && $vehicle['line']->deck_spaces <= .5);

        return $whole->map(fn ($vehicle) => ['span' => max(1, (int) ceil($vehicle['line']->deck_spaces ?? 1)), 'vehicles' => [$vehicle]])
            ->concat($small->chunk(2)->map(fn ($pair) => ['span' => 1, 'vehicles' => $pair->values()->all()]))
            ->values();
    }

    public function render()
    {
        if (! CargoRate::ready()) {
            return view('livewire.cargo-deck', ['ready' => false]);
        }

        $sailings = $this->sailings();
        $current = $this->current();
        $lines = $this->lines($current);
        $vehicles = $this->vehicles($lines);
        $rooms = BookingCargo::room($sailings->concat(array_filter([$current]))->unique('id'));
        $spaces = $rooms[$current?->id]['deck']['spaces'] ?? ['used' => 0, 'limit' => 0, 'left' => 0];
        $loadedKg = fn ($category) => $lines->where('category', $category)->whereNotNull('loaded_at')->sum('kg');

        $term = self::plain(mb_substr($this->search, 0, 100));
        $toLoad = $lines->where('booking.status', 'Paid')->whereNull('loaded_at');
        $found = $term === '' ? ($this->waiting ? $toLoad : $lines) : $lines->filter(fn ($line) => str_contains(self::plain($line->details), $term)
            || str_contains(self::plain($line->booking->reference_number), $term)
            || str_contains(self::plain($line->booking->contactPerson?->name), $term));

        return view('livewire.cargo-deck', [
            'ready' => true,
            'tracks' => BookingCargo::tracksLoading(),
            'days' => collect(range(0, self::DAYS - 1))->map(fn ($i) => Carbon::yesterday('Asia/Manila')->addDays($i)),
            'byDay' => $sailings->groupBy('departure_date'),
            'booked' => $this->booked($sailings->pluck('id')),
            'current' => $current,
            'lines' => $lines,
            'vehicles' => $vehicles,
            'cells' => $this->cells($vehicles),
            'rooms' => $rooms,
            'capacity' => $spaces['limit'],
            'free' => $spaces['left'],
            'over' => max(0, $spaces['used'] - $spaces['limit']),
            'weighs' => CargoRate::hasLimits(),
            'loadedKg' => ['deck' => $loadedKg('vehicle'), 'hold' => $loadedKg('cargo')],
            // Expected on the deck = paid for; an unpaid line may still lapse
            'tally' => collect(CargoRate::CATEGORIES)->map(fn ($label, $category) => [
                'label' => $label,
                'loaded' => (int) $lines->where('category', $category)->whereNotNull('loaded_at')->sum('quantity'),
                'expected' => (int) $lines->where('category', $category)->where('booking.status', 'Paid')->sum('quantity'),
                'unpaid' => (int) $lines->where('category', $category)->where('booking.status', '!=', 'Paid')->sum('quantity'),
            ]),
            'term' => $term,
            'found' => $found,
            'toLoad' => $toLoad,
            'elsewhere' => $term !== '' && $found->isEmpty() ? $this->elsewhere($term) : collect(),
        ]);
    }
}
