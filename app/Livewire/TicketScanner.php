<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeScope;
use App\Models\Booking;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The gate: check one ticket at a time against the sailing being boarded, and let its passengers on. */
class TicketScanner extends Component
{
    use BackOfficeScope;

    /** The sailing being boarded. No type: the address may hold anything until mount() has looked it up. */
    #[Locked, Url(as: 'sailing')]
    public $sailingId = null;

    /** The last reference scanned; kept out of the address bar on purpose. */
    #[Locked]
    public ?string $checked = null;

    #[Locked]
    public ?int $bookingId = null;

    /** Passengers ticked on the ticket on screen. */
    public array $picked = [];

    /** Who this scan let on, so a fresh boarding is not reported as "already on board". */
    #[Locked]
    public array $justBoarded = [];

    protected function ability(): string
    {
        return 'scan';
    }

    public function mount(): void
    {
        $this->sailingId = BoardingList::sailingOrNext($this->sailingId)?->id;

        if ($reference = session('reference')) {
            $this->check($reference);
        }
    }

    public function choose(int $sailingId): void
    {
        // The ticket on screen stays and is judged again: it may be right for this sailing
        $this->sailingId = Schedules::findOrFail($sailingId)->id;
    }

    public function check(string $reference): void
    {
        $this->next();

        // Our references are 16 characters; anything much longer is some other barcode
        $this->checked = mb_substr(trim($reference), 0, 60);

        $booking = Booking::findByReference($this->checked);
        $this->bookingId = $booking?->id;
        $this->picked = $booking && Passenger::tracksBoarding()
            ? $booking->passengers()->whereNull('boarded_at')->pluck('id')->all()
            : [];
    }

    /** Clear the ticket on screen. */
    public function next(): void
    {
        $this->reset('checked', 'bookingId', 'picked', 'justBoarded');
    }

    public function board(): void
    {
        if (! Passenger::tracksBoarding() || ! $this->bookingId) {
            return;
        }

        DB::transaction(function () {
            // Two gates scanning the same ticket queue here; the second one then finds it already boarded
            $booking = Booking::lockForUpdate()->find($this->bookingId);

            if ($this->verdict($booking)['key'] !== 'go') {
                return;
            }

            $waiting = fn () => $booking->passengers()->whereKey($this->picked)->whereNull('boarded_at');
            $ids = $waiting()->pluck('id')->all();

            if ($waiting()->update(['boarded_at' => now()])) {
                $this->justBoarded = $ids;
            }
        });
    }

    /** What the officer should do with this ticket: [key, title, text]. Decided from the database on every request. */
    private function verdict(?Booking $booking): array
    {
        $say = fn (string $key, string $title, string $text) => compact('key', 'title', 'text');

        if (! $booking) {
            return $say('not-found', 'Not found', 'No booking has this reference. Scan the barcode again, or type the reference printed under it.');
        }

        if ($booking->status === 'Pending') {
            return $say('unpaid', 'Not paid', 'Send them to the ticket counter to pay before boarding.');
        }

        if ($booking->payment?->payment_status === Payment::REFUND_DUE) {
            return $say('refund', 'Not valid', 'This booking was cancelled and its payment has to be refunded. Send them to the ticket counter.');
        }

        if ($booking->status !== 'Paid') {
            return $say('unpaid', 'Not valid', 'This booking was cancelled. Send them to the ticket counter.');
        }

        if ($this->justBoarded) {
            $waiting = $booking->passengers()->whereNull('boarded_at')->count();

            return $say('done', 'On board', $waiting ? "{$waiting} on this ticket still to come. Scan it again when they arrive." : 'Everyone on this ticket is on board.');
        }

        $trip = $booking->schedule;
        $departs = $trip->departsAt();
        $route = BoardingList::place($trip->departure_port) . ' to ' . BoardingList::place($trip->arrival_port);

        if (in_array($trip->schedule_status, ['Canceled', 'Cancelled'])) {
            return $say('cancelled', 'Sailing cancelled', "The {$departs->format('g:i A')} from {$route} on {$departs->format('l, F j')} is not sailing. Send them to the ticket counter.");
        }

        $stage = $trip->stage();

        // A ferry just after midnight checks in and boards the evening before
        if (! $departs->isSameDay(Carbon::now('Asia/Manila')) && in_array($stage, ['Scheduled', 'Departed'])) {
            return $say('other-day', 'Wrong day', ($departs->isPast() ? 'This ticket was for ' : 'This ticket is for ') . "{$departs->format('l, F j, Y, g:i A')}, {$route}.");
        }

        if (! $trip->isOpen()) {
            return $say('departed', 'Sailing has left', "This ticket was for the {$departs->format('g:i A')} from {$route}. Send them to the ticket counter to rebook.");
        }

        if ($trip->id !== $this->sailingId) {
            return $say('wrong-sailing', 'Wrong sailing', "This ticket is for the {$departs->format('g:i A')} from {$route} on {$trip->ferries->name}, not the sailing you are boarding.");
        }

        $passengers = $booking->passengers()->get();

        // Said, not enforced: the officer decides on the ground
        $notice = match ($stage) {
            'Boarding' => null,
            'Boarding closed' => "Boarding closed at {$trip->stepTime('closes')}. Ask on board before you let them on.",
            default => "Boarding starts at {$trip->stepTime('boarding')}. Ask them to wait, unless you are letting people on early.",
        };

        if (! Passenger::tracksBoarding()) {
            return $say('go', 'Good to go', 'Paid, and for this sailing. Let them on.') + compact('notice');
        }

        $waiting = $passengers->whereNull('boarded_at')->count();

        if (! $waiting) {
            $at = $passengers->max('boarded_at')?->timezone('Asia/Manila')->format('g:i A');

            return $say('boarded', 'Already on board', $at ? "This ticket was used at {$at}. Do not let anyone else on with it." : 'There are no passengers on this ticket.');
        }

        return $say('go', 'Good to go', $waiting < $passengers->count()
            ? "{$waiting} of {$passengers->count()} still to board. The others are already on."
            : 'Paid, and for this sailing.') + compact('notice');
    }

    public function render()
    {
        $sailing = Schedules::with('ferries')->find($this->sailingId);
        $today = BoardingList::sailingsOn(Carbon::now('Asia/Manila')->toDateString());
        $booking = $this->bookingId ? Booking::with('passengers.seat', 'schedule.ferries')->find($this->bookingId) : null;
        $tracks = Passenger::tracksBoarding();

        return view('livewire.ticket-scanner', [
            'sailing' => $sailing,
            'sailings' => $today,
            'tally' => BoardingList::tally($today->pluck('id')->push($this->sailingId)->filter()->all()),
            'tracks' => $tracks,
            'booking' => $booking,
            'result' => $this->checked === null ? null : $this->verdict($booking),
            'lastOn' => $tracks && $sailing
                ? Passenger::with('seat')->whereNotNull('boarded_at')
                    ->whereHas('booking', fn ($q) => $q->where('schedule_id', $sailing->id)->where('status', 'Paid'))
                    ->latest('boarded_at')->latest('id')->limit(6)->get()
                : collect(),
        ]);
    }
}
