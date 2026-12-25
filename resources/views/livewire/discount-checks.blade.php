{{-- The ID and the claim side by side; the clerk answers and the next one opens. Keys: A approves, R opens the reasons, 1-4 pick one. --}}
@php
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $money = fn ($amount) => '₱ ' . number_format((float) $amount, 2);
    $types = \App\Models\Passenger::FARE_TYPES;
    $place = fn ($port) => \App\Livewire\BoardingList::place($port);
    $leaves = fn ($departs) => match (true) {
        $departs->isPast() => 'Left ' . $departs->format('M j, g:i A'),
        $departs->diffInMinutes(now()) < 180 => 'Leaves in ' . $departs->diffForHumans(['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]),
        default => 'Leaves ' . $departs->format('D, M j, g:i A'),
    };
@endphp
<div class="space-y-8" wire:poll.15s>
    <x-bo.page title="Discounts to check" :lede="match (true) {
        $claims->total() === 0 => 'Every claim has an answer. New ones appear here by themselves.',
        $claims->total() === 1 => 'One passenger is waiting. Compare the name on the ID, then approve or refuse.',
        default => $claims->total() . ' passengers are waiting, the next departure first. Compare the name on the ID, then approve or refuse.',
    }" />

    @include('admin.components.flash')

    @if (! $check)
        <x-bo.empty title="Nothing to check" text="When the system cannot read a senior, PWD or student ID, the customer can ask you to look at it. It will show here." />
    @else
        @php
            $person = $check->passenger;
            $booking = $person?->booking;
        @endphp
        <article wire:key="check-{{ $check->id }}" class="overflow-hidden rounded-3xl border-2 border-base-content bg-base-100 [box-shadow:4px_4px_0_0_oklch(var(--bc))] lg:grid lg:grid-cols-[minmax(0,1fr)_26rem]"
            x-data="{ refusing: false, big: false }"
            @if ($check->state === 'waiting' && $booking)
            x-on:keydown.window="
                if ($event.target.closest?.('input, textarea, select, dialog') || $event.ctrlKey || $event.metaKey || $event.altKey || $event.repeat) return;
                const key = $event.key.toLowerCase();
                if (key === 'a' && ! refusing) $refs.approve?.click();
                if (key === 'r') refusing = true;
                if (key === 'escape') refusing = false;
                if (refusing && '1234'.includes(key)) $refs['reason' + key]?.click();"
            @endif>
            {{-- The ID --}}
            <div class="relative min-h-64 border-base-content bg-base-200 max-lg:border-b-2 lg:min-h-[34rem] lg:border-r-2">
                @if ($check->path)
                    <button type="button" class="flex size-full items-start justify-center p-4 {{ $focus }}" x-on:click="big = ! big" :aria-pressed="big" aria-label="Enlarge the picture"
                        :class="big ? 'cursor-zoom-out overflow-auto' : 'cursor-zoom-in'">
                        <img src="{{ route('admin.discounts.photo', $check->id) }}" alt="Uploaded ID for {{ $check->first_name }} {{ $check->last_name }}"
                            class="mx-auto rounded-xl" :class="big ? 'max-w-none' : 'max-h-[32rem] max-w-full object-contain'">
                    </button>
                @else
                    <p class="grid size-full min-h-64 place-items-center p-8 text-center text-base-content/70">There is no picture any more. Pictures are deleted after the trip or when a claim is refused.</p>
                @endif
            </div>

            {{-- The claim --}}
            <div class="flex min-w-0 flex-col">
                <div class="flex-1 p-5 sm:p-7">
                    <p class="font-semibold text-primary">{{ $types[$check->type]['label'] ?? $check->type }} fare</p>
                    <h2 class="mt-1 break-words font-display text-3xl font-extrabold capitalize leading-tight tracking-tight">{{ $person ? trim("$person->first_name $person->middle_name $person->last_name") : "$check->first_name $check->last_name" }}</h2>

                    @if ($booking)
                        @php
                            $departs = $booking->schedule->departsAt();
                            $payment = $booking->payment;
                            $born = \Carbon\Carbon::parse($person->birthdate);
                            $closed = $payment->bookings->contains(fn ($leg) => \App\Livewire\BookingsTable::readOnly($leg));
                        @endphp
                        <dl class="mt-5 divide-y divide-base-300 border-y border-base-300 [&_dd]:min-w-0 [&_dd]:text-right [&_dd]:font-semibold [&_dt]:shrink-0 [&_dt]:text-base-content/70 [&>div]:flex [&>div]:justify-between [&>div]:gap-4 [&>div]:py-3">
                            <div><dt>Born</dt><dd>{{ $born->format('F j, Y') }}<span class="block font-normal text-base-content/70">{{ $born->diffInYears($departs) }} years old on the trip</span></dd></div>
                            <div><dt>Trip</dt><dd>{{ $place($booking->schedule->departure_port) }} to {{ $place($booking->schedule->arrival_port) }}{{ $payment->bookings->count() > 1 ? ' and back' : '' }}<span class="block font-normal text-base-content/70">{{ $leaves($departs) }}</span></dd></div>
                            <div><dt>Booking</dt><dd class="break-all"><a href="{{ route('admin.booking', ['booking' => $booking->id]) }}" class="rounded underline decoration-2 underline-offset-4 hover:decoration-primary {{ $focus }}">{{ $booking->reference_number }}</a><span class="block font-normal text-base-content/70">{{ $payment->payment_status === 'Paid' ? 'Paid' : 'Not paid yet' }}, {{ $money($payment->payment_amount) }}</span></dd></div>
                            <div><dt>Discount</dt><dd class="tabular-nums">{{ $money($check->amount) }}<span class="block font-normal text-base-content/70">{{ $payment->payment_status === 'Paid' ? 'becomes a refund' : 'comes off the total' }}</span></dd></div>
                        </dl>
                        <p class="mt-4 text-sm text-base-content/70">{{ $check->kind_seen ? 'The scan recognised this kind of ID but could not find the name.' : 'The scan could not read this ID.' }}</p>
                    @endif
                </div>

                <div class="border-t-2 border-base-300 p-5 sm:p-7">
                    @if ($check->state !== 'waiting' || ! $booking || $booking->status === 'Canceled')
                        <p class="font-semibold">{{ $booking && $check->state !== 'waiting' ? ($check->state === 'approved' ? 'Approved' : 'Refused') . ($check->decided_name ? " by $check->decided_name" : '') . '.' : 'This booking was cancelled.' }}</p>
                        <button type="button" wire:click="next" class="btn btn-primary mt-4 w-full">Show the next one</button>
                    @elseif ($closed)
                        <p class="text-base-content/70">This trip has departed or boarding has started. Only an administrator can still decide.</p>
                    @else
                        <div x-show="! refusing" class="grid grid-cols-2 gap-3 pb-1 pr-1">
                            <button type="button" x-on:click="refusing = true" aria-keyshortcuts="r" class="btn btn-outline min-h-14 text-lg text-error">Refuse</button>
                            <button type="button" x-ref="approve" wire:click="approve({{ $check->id }})" wire:loading.attr="disabled" aria-keyshortcuts="a" class="btn btn-primary min-h-14 text-lg">
                                <span wire:loading wire:target="approve" class="loading loading-spinner loading-sm" aria-hidden="true"></span>
                                Approve
                            </button>
                        </div>
                        <p x-show="! refusing" class="mt-3 text-sm text-base-content/60 max-lg:hidden">Keys: A to approve, R to refuse.</p>

                        <div x-show="refusing" x-cloak>
                            <p class="font-semibold">Why? The customer sees this.</p>
                            <div class="mt-3 grid gap-2">
                                @foreach (\App\Livewire\DiscountChecks::REASONS as $i => $reason)
                                    <button type="button" x-ref="reason{{ $i + 1 }}" wire:click="refuse({{ $check->id }}, {{ $i }})" wire:loading.attr="disabled"
                                        class="flex min-h-12 items-center gap-3 rounded-xl border-2 border-base-300 px-4 py-2 text-left font-semibold transition duration-150 ease-out hover:border-base-content active:scale-[.98] {{ $focus }}">
                                        <span class="font-display text-base-content/60 max-lg:hidden" aria-hidden="true">{{ $i + 1 }}</span>{{ $reason }}
                                    </button>
                                @endforeach
                            </div>
                            <form wire:submit="refuse({{ $check->id }})" class="mt-3 flex gap-2">
                                <label class="min-w-0 flex-1">
                                    <span class="sr-only">Another reason</span>
                                    <input type="text" wire:model="other" maxlength="200" placeholder="Another reason" class="input w-full">
                                </label>
                                <button type="submit" class="btn btn-outline text-error" wire:loading.attr="disabled">Refuse</button>
                            </form>
                            @error('other') <p class="mt-1 text-sm font-semibold text-error">{{ $message }}</p> @enderror
                            <button type="button" x-on:click="refusing = false" class="btn btn-ghost mt-2 w-full">Back</button>
                        </div>
                    @endif
                </div>
            </div>
        </article>
    @endif

    @if ($claims->total() > 1 || ($claims->total() === 1 && $claims->first()?->id !== $check?->id))
        <section aria-labelledby="waiting" data-list>
            <h2 id="waiting" class="font-display text-2xl font-bold tracking-tight">Waiting</h2>
            <ul class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($claims as $claim)
                    <li wire:key="claim-{{ $claim->id }}">
                        <button type="button" wire:click="open({{ $claim->id }})" x-data x-on:click="scrollTo({ top: 0 })" @if ($claim->id === $check?->id) aria-current="true" @endif
                            class="flex min-h-20 w-full flex-col justify-center rounded-2xl border-2 bg-base-100 px-5 py-3 text-left transition duration-150 ease-out active:scale-[.98] {{ $focus }} {{ $claim->id === $check?->id ? 'border-base-content' : 'border-base-300 hover:border-base-content' }}">
                            <span class="flex w-full items-baseline justify-between gap-3">
                                <span class="truncate font-display text-lg font-bold capitalize">{{ $claim->first_name }} {{ $claim->last_name }}</span>
                                <span class="shrink-0 font-semibold text-primary">{{ $types[$claim->type]['label'] ?? $claim->type }}</span>
                            </span>
                            <span class="mt-0.5 text-base-content/70">{{ $leaves($claim->passenger->booking->schedule->departsAt()) }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">@include('livewire.fleet.pagination', ['paginator' => $claims])</div>
        </section>
    @endif
</div>
