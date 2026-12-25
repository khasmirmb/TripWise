<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeScope;
use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\Payment;
use App\Services\CashDesk;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The cashier counter: the queue of unpaid bookings, and the till for the chosen one. CashDesk takes the money. */
class Till extends Component
{
    use BackOfficeScope;

    const QUEUE = 40;

    public string $search = '';

    /** Reference of the booking in the till. Links from the bookings desk and the walk-in desk fill it. */
    #[Url]
    public string $collect = '';

    /** The payment just taken, as CashDesk::take() returned it: the stamped receipt. */
    #[Locked]
    public ?array $done = null;

    /** The page chose the booking, not the cashier: a phone still shows the queue first. */
    #[Locked]
    public bool $auto = false;

    protected function ability(): string
    {
        return 'collect';
    }

    /** Opens on the first booking waiting to pay here, and stays on it however the queue moves. */
    public function mount(): void
    {
        $first = $this->collect === '' ? $this->queue()->first() : null;

        if ($first?->payment->payment_method === 'Otc') {
            $this->collect = $first->reference_number;
            $this->auto = true;
        }
    }

    public function choose(string $reference): void
    {
        $this->reset('done', 'search', 'auto');
        $this->resetErrorBag();
        $this->collect = $reference;
    }

    public function close(): void
    {
        $this->choose('');
    }

    /** A scanner types the whole reference: that booking opens at once. */
    public function updatedSearch(): void
    {
        if (strlen(trim($this->search)) >= 12 && $booking = Booking::findByReference($this->search)) {
            $this->choose($booking->reference_number);
        }
    }

    /** Enter in the search field: a scanned reference, or the only booking that matches. */
    public function find(string $typed): void
    {
        $this->search = mb_substr(trim($typed), 0, 100);

        if ($this->search === '') {
            return;
        }

        $found = Booking::findByReference($this->search);
        $matches = $found ? collect([$found]) : $this->queue();

        if ($matches->count() === 1) {
            $this->choose($matches->first()->reference_number);
        }
    }

    public function pay(string $method, string $shown, string $cash = '', string $reference = ''): void
    {
        $booking = Booking::findByReference($this->collect);

        if (! $booking || $this->done) {
            return;
        }

        $reference = trim($reference);
        $data = validator(compact('method', 'shown', 'cash', 'reference'), [
            'method' => 'required|in:' . implode(',', array_keys(PaymentsTable::METHODS)),
            'shown' => 'required|numeric',
            'cash' => $method === 'Otc' ? ['required', 'regex:/^\d[\d,]{0,11}(\.\d{1,2})?$/'] : 'nullable',
            'reference' => $method === 'Otc' ? 'nullable|string|max:40' : ['required', 'string', 'max:40', 'regex:/[\pL\pN]/u'],
        ], [
            'method.*' => 'Choose how they pay.',
            'cash.*' => 'Type the cash you received.',
            'reference.*' => 'Type the reference number of the payment, up to 40 characters.',
        ])->validate();

        try {
            $this->done = CashDesk::take($booking->id, $method, (float) $data['shown'], $method === 'Otc' ? (float) str_replace(',', '', $cash) : 0, $method === 'Otc' ? '' : $reference);
            $this->resetErrorBag();
        } catch (\DomainException $refused) {
            $this->addError('pay', $refused->getMessage());
        }
    }

    /**
     * Unpaid bookings, one per payment: those to be paid here first, the soonest hold on top, then those still
     * paying online. A search also finds bookings whose hold has run out.
     */
    private function queue()
    {
        $query = Booking::where('bookings.status', 'Pending')
            ->whereHas('payment', fn ($q) => $q->where('payment_status', 'Pending'))
            // The first leg stands for a round trip
            ->whereNotExists(fn ($q) => $q->from('bookings as first')->whereColumn('first.payment_id', 'bookings.payment_id')->whereColumn('first.id', '<', 'bookings.id'));

        $words = array_slice(preg_split('/\s+/', $this->search, -1, PREG_SPLIT_NO_EMPTY), 0, 5);

        foreach ($words as $word) {
            $query->where(fn ($q) => $q
                ->whereHas('legs', fn ($leg) => $leg->where('reference_number', 'like', "%$word%"))
                ->orWhereHas('contactPerson', fn ($c) => $c->where('name', 'like', "%$word%")->orWhere('phone', 'like', "%$word%")));
        }

        // shortcut: sorted here because the end of a hold is worked out in PHP, store it on the booking when thousands wait at once
        return ($words ? $query : $query->holding())
            ->with('payment', 'contactPerson:id,name,phone', 'schedule')->latest('id')->limit(1000)->get()
            ->sortBy(fn ($booking) => [$booking->payment->payment_method === 'Otc' ? 0 : 1, $booking->heldUntil()->timestamp])->values();
    }

    public function render()
    {
        $queue = $this->queue();
        $booking = $this->collect !== '' ? Booking::findByReference($this->collect) : null;
        $legs = $booking ? Booking::where('payment_id', $booking->payment_id)->orderBy('id')
            ->with(['schedule.ferries', 'passengers', 'contactPerson', 'payment', ...(CargoRate::ready() ? ['cargo'] : [])])->get() : collect();
        $taken = CashDesk::takenToday(auth()->user());

        return view('livewire.till', [
            'queue' => $queue->take(self::QUEUE),
            'waiting' => $queue->count(),
            'nextUp' => $queue->first(fn ($waiting) => $waiting->payment_id !== $booking?->payment_id && $waiting->payment->payment_method === 'Otc'),
            'legs' => $legs,
            'payment' => $legs->first()?->payment,
            'refusal' => $booking && ! $this->done ? CashDesk::refusal($legs->first()->payment, $legs) : null,
            'missing' => $this->collect !== '' && ! $booking,
            'taken' => $taken,
            'takenRows' => Payment::with('bookings.contactPerson:id,name')->findMany($taken->take(8)->pluck('payment_id'))->keyBy('id'),
        ]);
    }
}
