@php
    $fullName = fn ($p) => ucfirst($p->first_name) . ' ' . ucfirst(substr((string) $p->middle_name, 0, 1)) . ' ' . ucfirst($p->last_name);
    $locked = $booking->status === 'Canceled';
    // Open on the first passenger who still needs a seat
    $first = $locked ? null : ($booking->passengers->firstWhere('seat_id', null) ?? $booking->passengers->first());
    $start = max(0, (int) $decks->search(fn ($deck) => $deck['class'] === ($first ?? $booking->passengers->first())?->accommodation));
    $row = 'flex w-full items-center gap-3 rounded-xl border border-base-300 p-3 text-left';
@endphp

{{-- Alpine keeps what the clerk is doing (passenger, tapped seat, deck in front) across the 5 s poll --}}
<section class="rounded-2xl border border-base-300 bg-base-100" wire:poll.5s
    x-data="{
        passenger: {{ $first?->id ?? 'null' }},
        classes: @js($booking->passengers->pluck('accommodation', 'id')),
        names: @js($booking->passengers->mapWithKeys(fn ($p) => [$p->id => $fullName($p)])),
        pick: null,
        get allow() { return this.classes[this.passenger] ?? null },
    }"
    x-init="$watch('passenger', () => pick = null)">
    <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-base-300 px-4 py-3.5 sm:px-5">
        <h2 class="font-display text-lg font-semibold">Passengers and seats</h2>
        <p class="text-sm text-base-content/60">Free seats update every 5 seconds</p>
    </header>

    <div class="grid gap-6 p-4 sm:p-5 xl:grid-cols-[21rem_minmax(0,1fr)] xl:items-start">
        <div>
            <p class="text-sm text-base-content/70">
                @if ($locked)
                    This booking is cancelled, so it holds no seats.
                @else
                    Pick a passenger, then tap a free seat on their deck.
                @endif
            </p>

            <ol class="mt-3 space-y-2">
                @forelse ($booking->passengers as $passenger)
                    <li wire:key="passenger-{{ $passenger->id }}">
                        @if ($locked)
                            <div class="{{ $row }}">
                        @else
                            <button type="button" @click="passenger = {{ $passenger->id }}"
                                aria-pressed="{{ $first?->id === $passenger->id ? 'true' : 'false' }}" :aria-pressed="passenger === {{ $passenger->id }}"
                                class="{{ $row }} transition duration-150 ease-out hover:border-base-content/40 active:scale-[.99] aria-pressed:border-primary aria-pressed:bg-primary/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        @endif
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-base-200 font-display font-bold tabular-nums" aria-hidden="true">{{ $loop->iteration }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">{{ $fullName($passenger) }}</span>
                                <span class="block text-sm text-base-content/60">{{ $passenger->accommodation }}, {{ $passenger->gender }}, born {{ \Carbon\Carbon::parse($passenger->birthdate)->format('M j, Y') }}</span>
                            </span>
                            <span class="shrink-0 text-right">
                                @if ($passenger->seat)
                                    <span class="block text-xs text-base-content/60">Seat</span>
                                    <span class="block font-display text-lg font-bold leading-none tabular-nums">{{ $passenger->seat->seat_number }}</span>
                                @else
                                    <span class="text-sm text-base-content/60">No seat</span>
                                @endif
                            </span>
                        @if ($locked)
                            </div>
                        @else
                            </button>
                        @endif
                    </li>
                @empty
                    <li class="rounded-xl border border-dashed border-base-300 p-4 text-sm text-base-content/70">This booking has no passengers.</li>
                @endforelse
            </ol>

            @error('seat')
                <div role="alert" class="alert alert-error mt-4">{{ $message }}</div>
            @enderror
            @if ($notice)
                <div role="alert" class="alert alert-success mt-4">{{ $notice }}</div>
            @endif
            <p wire:loading.delay wire:target="change" class="mt-4 text-sm font-medium text-primary" role="status">Saving the seat…</p>
        </div>

        <div class="min-w-0">
            @if ($decks->isEmpty())
                <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-base-300 px-4 py-10 text-center">
                    @include('livewire.fleet.icon', ['name' => 'seats', 'class' => 'size-6 text-base-content/50'])
                    <p class="max-w-sm text-sm text-base-content/70">This sailing has no seats yet, so there is nothing to assign.</p>
                </div>
            @else
                <x-ferry-decks :decks="$decks" :start="$start" label="Deck plan of {{ $booking->schedule->ferries->name }}" />

                <ul class="ferry-key mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-base-content/70" aria-label="Seat legend">
                    <li class="flex items-center gap-2"><span class="ferry-seat size-7" data-state="available" aria-hidden="true"></span> Free</li>
                    <li class="flex items-center gap-2"><span class="ferry-seat size-7" data-state="yours" aria-hidden="true">1</span> This booking, with the passenger's number</li>
                    <li class="flex items-center gap-2">
                        <span class="ferry-seat size-7" data-state="taken" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg></span>
                        Taken
                    </li>
                </ul>
            @endif
        </div>
    </div>

    {{-- Confirm bar: follows the screen while a seat is tapped --}}
    <div x-show="pick" style="display: none" x-transition.opacity.duration.150ms
        class="sticky bottom-4 z-20 mx-4 mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-base-content bg-base-100 p-3 shadow-sm sm:mx-5">
        <p aria-live="polite">Seat <strong class="font-display text-lg tabular-nums" x-text="pick?.number"></strong> for <strong x-text="names[passenger]"></strong></p>
        <div class="flex items-center gap-2">
            <button type="button" class="btn btn-ghost btn-sm" @click="pick = null">Cancel</button>
            <button type="button" class="btn btn-primary btn-sm" @click="$wire.change(passenger, pick.id); pick = null">Assign seat</button>
        </div>
    </div>
</section>
