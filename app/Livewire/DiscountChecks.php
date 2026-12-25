<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\DiscountCheck;
use App\Services\DiscountDesk;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Discounts to check: the ID beside the passenger who claims a discount, one after the other, next departure first. */
class DiscountChecks extends Component
{
    use BackOfficeTable;

    const REASONS = [
        'The name on the ID is not the passenger\'s name.',
        'The photo cannot be read.',
        'The ID is no longer valid.',
        'This is not the ID for this discount.',
    ];

    /** The claim on screen. It stays when a colleague answers it, so a click never lands on a claim that just slid in. */
    #[Locked]
    public ?int $shown = null;

    public string $other = '';

    protected function ability(): string
    {
        return 'bookings';
    }

    public function open(int $id): void
    {
        $this->shown = $id;
        $this->reset('other');
        $this->resetErrorBag();
    }

    public function next(): void
    {
        $this->reset('shown', 'other');
        $this->resetErrorBag();
    }

    public function approve(int $id): void
    {
        $this->decide($id, fn ($check) => DiscountDesk::approve($check));
    }

    /** With one of REASONS, or the clerk's own words. */
    public function refuse(int $id, ?int $reason = null): void
    {
        $why = self::REASONS[$reason] ?? $this->validate(['other' => 'required|string|max:200'], ['other.required' => 'Write a short reason. The customer sees it.'])['other'];

        $this->decide($id, fn ($check) => DiscountDesk::refuse($check, $why));
    }

    private function decide(int $id, \Closure $do): void
    {
        abort_unless(DiscountCheck::ready() && $id === $this->shown, 404);

        try {
            session()->now('success', $do(DiscountCheck::findOrFail($id)));
            $this->next();
        } catch (\DomainException $e) {
            session()->now('error', $e->getMessage());
        }
    }

    public function render()
    {
        $with = ['passenger.booking.schedule.ferries', 'passenger.booking.passengers', 'passenger.booking.payment.bookings.schedule', 'passenger.booking.contactPerson'];
        $ready = DiscountCheck::ready();
        $claims = $ready ? $this->paged(DiscountCheck::queue()->with($with)) : new LengthAwarePaginator([], 0, $this->rows);

        // The next departure, whichever page of the list is open
        $this->shown ??= $ready ? DiscountCheck::queue()->value('discount_checks.id') : null;

        return view('livewire.discount-checks', [
            'claims' => $claims,
            'check' => $this->shown ? DiscountCheck::with($with)->find($this->shown) : null,
        ]);
    }
}
