@php
    $fullName = fn ($p) => ucfirst($p->first_name) . ' ' . ucfirst($p->last_name);
    // Open on the first passenger who still needs a seat
    $first = $closed ? null : ($booking->passengers->firstWhere('seat_id', null) ?? $booking->passengers->first());
    $start = max(0, (int) $decks->search(fn ($deck) => in_array(($first ?? $booking->passengers->first())?->accommodation, $deck['classes'])));
    $row = 'flex w-full items-center gap-4 rounded-2xl border-2 p-3 text-left';
@endphp

{{-- Alpine keeps what the clerk is doing (passenger, tapped seat, deck in front) across the 5 s poll --}}
<section class="rounded-3xl border border-base-300 bg-base-100 p-5 sm:p-7" wire:poll.5s aria-labelledby="seats-heading"
    x-data="{
        passenger: {{ $first?->id ?? 'null' }},
        classes: @js($booking->passengers->pluck('accommodation', 'id')),
        names: @js($booking->passengers->mapWithKeys(fn ($p) => [$p->id => $fullName($p)])),
        pick: null,
        get allow() { return this.classes[this.passenger] ?? null },
    }"
    x-init="$watch('passenger', () => pick = null)">
    <div class="grid gap-8 xl:grid-cols-[22rem_minmax(0,1fr)] xl:items-start">
        <div>
            <h2 id="seats-heading" class="font-display text-2xl font-bold leading-tight tracking-tight">Passengers and seats</h2>
            <p class="mt-1 text-base-content/70">{{ $closed ?? 'Pick a passenger, then tap a free seat on their deck.' }}</p>

            <ol class="mt-5 space-y-3 pr-1">
                @forelse ($booking->passengers as $passenger)
                    <li wire:key="passenger-{{ $passenger->id }}">
                        @if ($closed)
                            <div class="{{ $row }} border-base-300">
                        @else
                            <button type="button" @click="passenger = {{ $passenger->id }}"
                                aria-pressed="{{ $first?->id === $passenger->id ? 'true' : 'false' }}" :aria-pressed="passenger === {{ $passenger->id }}"
                                class="{{ $row }} border-base-300 transition duration-150 ease-out hover:border-base-content/50 active:scale-[.98] aria-pressed:border-base-content aria-pressed:[box-shadow:4px_4px_0_0_oklch(var(--bc))] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        @endif
                            @if ($passenger->seat)
                                <span class="grid size-12 shrink-0 place-items-center rounded-lg border-2 border-b-[7px] border-primary font-display font-bold tabular-nums"><span class="sr-only">Seat </span>{{ $passenger->seat->seat_number }}</span>
                            @else
                                <span class="size-12 shrink-0 rounded-lg border-2 border-b-[7px] border-dashed border-base-content/30" aria-hidden="true"></span>
                            @endif
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold">{{ $loop->iteration }}. {{ $fullName($passenger) }}</span>
                                <span class="block text-sm text-base-content/70">{{ $passenger->accommodation }}{{ $passenger->seat ? '' : ', no seat yet' }}</span>
                                <span class="block text-sm text-base-content/70">{{ $passenger->gender }}, born {{ \Carbon\Carbon::parse($passenger->birthdate)->format('M j, Y') }}</span>
                            </span>
                        @if ($closed)
                            </div>
                        @else
                            </button>
                        @endif
                    </li>
                @empty
                    <li class="rounded-2xl border-2 border-dashed border-base-300 p-4 text-base-content/70">This booking has no passengers.</li>
                @endforelse
            </ol>

            <div aria-live="polite">
                @error('seat')
                    <p class="mt-4 rounded-xl border-2 border-error px-4 py-3 font-semibold">{{ $message }}</p>
                @enderror
                @if ($notice)
                    <p class="mt-4 rounded-xl border-2 border-success px-4 py-3 font-semibold">{{ $notice }}</p>
                @endif
                <p wire:loading.delay wire:target="change" class="mt-4 font-semibold">Saving the seat</p>
            </div>
        </div>

        <div class="min-w-0">
            @if ($decks->isEmpty())
                <x-bo.empty title="No seats on this sailing yet" text="Its seat plan has to be added under Schedules before anyone can be seated." />
            @else
                <x-ferry-decks :decks="$decks" :start="$start" label="Deck plan of {{ $booking->schedule->ferries->name }}" />

                <ul class="ferry-key mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-base-content/70" aria-label="Seat legend">
                    <li class="flex items-center gap-2"><span class="ferry-seat size-7" data-state="available" aria-hidden="true"></span> Free</li>
                    <li class="flex items-center gap-2"><span class="ferry-seat size-7" data-state="yours" aria-hidden="true">1</span> This booking, by passenger number</li>
                    <li class="flex items-center gap-2">
                        <span class="ferry-seat size-7" data-state="taken" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg></span>
                        Taken
                    </li>
                </ul>
            @endif
        </div>
    </div>

    {{-- Confirm bar: follows the screen while a seat is tapped --}}
    <div x-show="pick" style="display: none"
        class="sticky bottom-4 z-20 mt-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-base-content bg-base-100 p-3 pl-5 [box-shadow:4px_4px_0_0_oklch(var(--bc))]">
        <p aria-live="polite">Seat <strong class="font-display text-2xl tabular-nums" x-text="pick?.number"></strong> for <strong x-text="names[passenger]"></strong></p>
        <div class="flex items-center gap-3 pr-1">
            <button type="button" class="btn btn-ghost" @click="pick = null">Not this one</button>
            <button type="button" class="btn btn-primary" @click="$wire.change(passenger, pick.id); pick = null">Assign seat</button>
        </div>
    </div>
</section>
