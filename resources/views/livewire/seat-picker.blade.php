@php
    $fullName = fn ($p) => trim(ucfirst($p->first_name) . ' ' . ($p->middle_name ? strtoupper($p->middle_name[0]) . '. ' : '') . ucfirst($p->last_name));
@endphp

{{-- Alpine keeps what the visitor is doing (passenger, tapped seat, deck in front) across the 5 s poll --}}
<section class="rounded-box border border-base-300 bg-base-100" @if ($booking && $active) wire:poll.5s @endif
    @if ($booking)
        x-data="{
            passenger: $wire.entangle('passengerId'),
            classes: @js($booking->passengers->pluck('accommodation', 'id')),
            names: @js($booking->passengers->mapWithKeys(fn ($p) => [$p->id => $fullName($p)])),
            pick: null,
            get allow() { return this.classes[this.passenger] ?? null },
        }"
        x-init="$watch('passenger', () => pick = null)"
    @endif>
    @if (! $booking)
        <div class="p-4 sm:p-6">
            <div role="alert" class="alert alert-error">We could not confirm this booking is yours. Open it again from Manage Booking with your reference number.</div>
        </div>
    @else
        @php $schedule = $booking->schedule; $ferry = $schedule->ferries; @endphp
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-base-300 p-4 sm:p-6">
            <div>
                <p class="text-sm font-medium text-base-content/60">{{ $label }}</p>
                <h2 class="font-display text-2xl font-bold tracking-tight">{{ $schedule->departure_port }} to {{ $schedule->arrival_port }}</h2>
                <p class="text-sm text-base-content/70">
                    {{ $ferry->name }} &middot; {{ \Carbon\Carbon::parse("{$schedule->departure_date} {$schedule->departure_time}")->format('M j, Y · g:i A') }}
                </p>
            </div>
            <div class="text-sm sm:text-right">
                <p class="text-base-content/70">Reference number</p>
                <p class="font-mono text-base font-semibold">{{ $booking->reference_number }}</p>
            </div>
        </div>

        <div class="grid gap-6 p-4 sm:p-6 xl:grid-cols-[20rem_minmax(0,1fr)] xl:items-start">
            {{-- Passengers: pick one, then tap a seat --}}
            <div>
                <h3 class="font-display text-lg font-bold">Passengers</h3>
                <p class="text-sm text-base-content/70">
                    @if ($active) Pick a passenger, then tap a free seat on their deck. @else Their seats on this sailing. @endif
                </p>

                <ol class="mt-3 space-y-2">
                    @foreach ($booking->passengers as $passenger)
                        @php $row = 'flex w-full items-center gap-3 rounded-xl border border-base-300 p-3 text-left'; @endphp
                        <li wire:key="passenger-{{ $passenger->id }}">
                            @if ($passenger->seat)
                                <div class="{{ $row }}">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary font-display font-bold text-primary-content" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-medium">{{ $fullName($passenger) }}</span>
                                        <span class="block text-sm text-base-content/70">{{ $passenger->accommodation }}</span>
                                    </span>
                                    <span class="shrink-0 text-right">
                                        <span class="block text-xs text-base-content/70">Seat</span>
                                        <span class="block font-display text-lg font-bold leading-none">{{ $passenger->seat->seat_number }}</span>
                                    </span>
                                </div>
                            @elseif ($active)
                                <button type="button" @click="passenger = {{ $passenger->id }}"
                                    aria-pressed="{{ $active->id === $passenger->id ? 'true' : 'false' }}" :aria-pressed="passenger === {{ $passenger->id }}"
                                    class="{{ $row }} group transition duration-150 ease-out hover:border-base-content active:scale-[.98] aria-pressed:border-primary aria-pressed:bg-primary/10 motion-reduce:transition-none">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-lg border-2 border-dashed border-base-content/40 font-display font-bold group-aria-pressed:border-solid group-aria-pressed:border-primary" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-medium">{{ $fullName($passenger) }}</span>
                                        <span class="block text-sm text-base-content/70">{{ $passenger->accommodation }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-medium text-primary group-aria-pressed:hidden">Choose seat</span>
                                    <span class="hidden shrink-0 text-sm font-semibold group-aria-pressed:inline">Choosing now</span>
                                </button>
                            @else
                                <div class="{{ $row }}">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-lg border-2 border-dashed border-base-content/40 font-display font-bold" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-medium">{{ $fullName($passenger) }}</span>
                                        <span class="block text-sm text-base-content/70">{{ $passenger->accommodation }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm text-base-content/70">No seat yet</span>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>

                @error('seat')
                    <div role="alert" class="mt-4 rounded-xl border-2 border-error p-3 font-medium text-error">{{ $message }}</div>
                @enderror

                @if ($booking->status !== 'Paid')
                    <div role="alert" class="alert alert-warning mt-4">Seats can be chosen once this booking is paid. Its status is {{ $booking->status }}.</div>
                @elseif (! $active)
                    <div class="mt-4 rounded-xl border border-base-300 p-4">
                        <p class="font-medium">All seats are chosen. Your e-ticket is ready.</p>
                        {{-- PdfController asks for the booking id plus proof of ownership: this session or the reference number --}}
                        <a href="{{ route('generate.pdf', ['booking' => $booking->id, 'reference' => $booking->reference_number]) }}" class="btn btn-accent mt-3 w-full">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                            Download e-ticket
                        </a>
                    </div>
                @else
                    <p class="mt-4 text-sm text-base-content/70">Seats taken by other passengers update on their own. A seat cannot be changed once it is confirmed.</p>
                @endif
            </div>

            {{-- The vessel --}}
            <div class="min-w-0">
                @if ($decks->isEmpty())
                    <div role="alert" class="alert alert-warning">The seat map for this sailing is not available yet. Please try again later or contact us.</div>
                @else
                    <x-ferry-decks :decks="$decks" :start="$start" label="Deck plan of {{ $ferry->name }}" />

                    <ul class="ferry-key mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-base-content/70" aria-label="Seat legend">
                        <li class="flex items-center gap-2"><span class="ferry-seat size-7" data-state="available" aria-hidden="true"></span> Free</li>
                        <li class="flex items-center gap-2"><span class="ferry-seat size-7" data-state="available" aria-pressed="true" aria-hidden="true"></span> Tapped</li>
                        <li class="flex items-center gap-2"><span class="ferry-seat size-7" data-state="yours" aria-hidden="true">1</span> Yours, with the passenger's number</li>
                        <li class="flex items-center gap-2">
                            <span class="ferry-seat size-7" data-state="taken" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg></span>
                            Taken
                        </li>
                    </ul>
                @endif
            </div>
        </div>

        {{-- Confirm bar: follows the screen while a seat is tapped --}}
        @if ($active)
            <div x-show="pick" style="display: none" x-transition.opacity.duration.150ms
                class="sticky bottom-3 z-10 mx-4 mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border-2 border-base-content bg-base-100 p-3 shadow-[0_4px_0_0_oklch(var(--bc))] sm:mx-6 sm:p-4">
                <p aria-live="polite">
                    Seat <strong class="font-display text-lg" x-text="pick?.number"></strong> for <strong x-text="names[passenger]"></strong>
                    <span class="block text-sm text-base-content/70">It cannot be changed once confirmed.</span>
                </p>
                <div class="flex items-center gap-2">
                    <button type="button" class="btn btn-ghost" @click="pick = null">Cancel</button>
                    <button type="button" class="btn btn-accent" @click="$wire.claim(pick.id); pick = null">Confirm seat</button>
                </div>
            </div>
        @endif

        <p wire:loading.delay wire:target="claim" class="px-4 pb-4 text-sm font-medium text-primary sm:px-6" role="status">Saving your seat…</p>
    @endif
</section>
