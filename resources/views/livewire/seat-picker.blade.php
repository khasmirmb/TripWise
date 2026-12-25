@php
    $fullName = fn ($p) => trim(ucwords($p->first_name) . ' ' . ($p->middle_name ? strtoupper($p->middle_name[0]) . '. ' : '') . ucwords($p->last_name));
    $seated = $booking && $booking->passengers->isNotEmpty() && $booking->passengers->doesntContain('seat_id', null);
    // Nothing to choose any more: the picker turns into a plain plan of the vessel
    if ($booking && $closed) {
        $active = null;
    }
    // The site's main button: ink on a hard teal edge that it sinks into when pressed
    $go = 'flex min-h-12 items-center justify-center gap-2.5 rounded-2xl bg-base-content px-5 font-display font-bold text-base-100 shadow-[4px_4px_0_0_oklch(var(--p))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--p))] active:translate-x-1 active:translate-y-1 active:shadow-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content motion-reduce:transition-none';
@endphp

{{-- Alpine keeps what the visitor is doing (passenger, tapped seat, deck in front) across a refresh. liveSeatMap asks
     every 2 s whether a seat changed and refreshes only then; the slow poll is the safety net --}}
<section class="overflow-clip rounded-3xl border border-base-300 bg-base-100 [box-shadow:8px_8px_0_0_oklch(var(--b3))]"
    @if ($booking && ! $closed) wire:poll.30s data-seats="{{ $seats }}" data-seats-url="{{ $seatsUrl }}" @endif
    @if ($booking)
        x-data="{
            passenger: $wire.entangle('passengerId'),
            classes: @js($booking->passengers->pluck('accommodation', 'id')),
            names: @js($booking->passengers->mapWithKeys(fn ($p) => [$p->id => $fullName($p)])),
            pick: null,
            get allow() { return this.classes[this.passenger] ?? null },
            news: '',
            fade: null,
            say(text) { this.news = text; clearTimeout(this.fade); this.fade = setTimeout(() => this.news = '', 8000) },
        }"
        x-init="
            $watch('passenger', () => pick = null);
            const ask = liveSeatMap($root, $wire, $data);
            $watch('pick', (seat) => seat && ask()); // a tapped seat is checked at once
        "
    @endif>
    @if (! $booking)
        <div class="p-4 sm:p-6">
            <div role="alert" class="rounded-xl border-2 border-error px-4 py-3 font-medium text-error">We could not confirm this booking is yours. Open it again from My booking with your reference number.</div>
        </div>
    @else
        @php $schedule = $booking->schedule; $ferry = $schedule->ferries; @endphp
        <div class="flex h-1.5" aria-hidden="true">
            @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                <span class="flex-1" style="background:{{ $stripe }}"></span>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-4 border-b-2 border-dashed border-base-300 p-4 sm:p-7">
            <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="" class="hidden size-20 shrink-0 rounded-2xl object-cover sm:block">
            <div class="min-w-0 flex-1 basis-72">
                <h2 class="font-display text-2xl font-extrabold leading-tight tracking-tight sm:text-3xl">{{ trim(Str::replaceLast('Port', '', $schedule->departure_port)) }} to {{ trim(Str::replaceLast('Port', '', $schedule->arrival_port)) }}</h2>
                <p class="mt-1 text-base-content/70">{{ ucfirst(strtolower($label)) }}: {{ $ferry->name }}, {{ $schedule->departsAt()->format('D, M j, Y, g:i A') }}</p>
            </div>
            <div class="sm:text-right">
                <p class="text-sm text-base-content/60">Reference number</p>
                <p class="break-all font-mono text-lg font-semibold">{{ $booking->reference_number }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-8 p-4 sm:p-7 xl:grid-cols-[20rem_minmax(0,1fr)] xl:items-start">
            {{-- Passengers: pick one, then tap a seat --}}
            <div>
                <h3 class="font-display text-xl font-bold tracking-tight">Passengers</h3>
                <p class="text-sm text-base-content/70">
                    @if ($active) Pick a passenger, then tap a free seat on their deck. @else Their seats on this sailing. @endif
                </p>

                {{-- A big party scrolls in its own list, so the vessel stays in reach --}}
                <ol x-ref="party" class="relative mt-3 space-y-2 {{ $booking->passengers->count() > 5 ? 'max-h-[23rem] overflow-y-auto pb-1.5 pr-2 xl:max-h-[34rem]' : '' }}">
                    @foreach ($booking->passengers as $passenger)
                        @php $row = 'flex min-h-16 w-full items-center gap-3 rounded-2xl border-2 border-base-300 p-3 text-left'; @endphp
                        <li wire:key="passenger-{{ $passenger->id }}">
                            @if ($passenger->seat)
                                <div class="{{ $row }}">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary font-display font-bold text-primary-content" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block break-words font-medium leading-snug">{{ $fullName($passenger) }}</span>
                                        <span class="block text-sm text-base-content/70">{{ $passenger->accommodation }}</span>
                                    </span>
                                    <span class="shrink-0 text-right">
                                        <span class="block text-xs text-base-content/70">Seat</span>
                                        <span class="block font-display text-lg font-bold leading-none">{{ $passenger->seat->seat_number }}</span>
                                    </span>
                                </div>
                            @elseif ($active)
                                <button type="button" @click="passenger = {{ $passenger->id }}" x-effect="if (passenger === {{ $passenger->id }}) $refs.party.scrollTop = $el.offsetTop - 80"
                                    aria-pressed="{{ $active->id === $passenger->id ? 'true' : 'false' }}" :aria-pressed="passenger === {{ $passenger->id }}"
                                    class="{{ $row }} group transition duration-150 ease-out hover:border-base-content/50 active:scale-[.98] aria-pressed:border-base-content aria-pressed:[box-shadow:4px_4px_0_0_oklch(var(--p))] motion-reduce:transition-none">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-lg border-2 border-dashed border-base-content/40 font-display font-bold group-aria-pressed:border-solid group-aria-pressed:border-primary" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block break-words font-medium leading-snug">{{ $fullName($passenger) }}</span>
                                        <span class="block text-sm text-base-content/70">{{ $passenger->accommodation }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-medium text-primary group-aria-pressed:hidden">Choose seat</span>
                                    <span class="hidden shrink-0 text-sm font-semibold group-aria-pressed:inline">Choosing now</span>
                                </button>
                            @else
                                <div class="{{ $row }}">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-lg border-2 border-dashed border-base-content/40 font-display font-bold" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block break-words font-medium leading-snug">{{ $fullName($passenger) }}</span>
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

                @if ($seated && $booking->status === 'Paid')
                    <div class="mt-5 rounded-2xl border-2 border-dashed border-base-300 p-5">
                        <p class="font-display text-xl font-bold tracking-tight">All seats are chosen</p>
                        <p class="mt-1 text-base-content/70">{{ $closed ? 'Your e-ticket is still here if you need it.' : 'Your e-ticket is ready. Bring it to the port.' }}</p>
                        {{-- PdfController asks for the booking id plus proof of ownership: this session or the reference number --}}
                        <a href="{{ route('generate.pdf', ['booking' => $booking->id, 'reference' => $booking->reference_number]) }}" class="{{ $go }} mt-4 w-[calc(100%-4px)]">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                            Download e-ticket
                        </a>
                    </div>
                @elseif ($closed)
                    <div role="status" class="mt-5 rounded-2xl border-2 border-warning p-5">
                        <p class="font-display text-xl font-bold tracking-tight">Seats are closed</p>
                        <p class="mt-1 text-base-content/70">{{ $closed }}</p>
                        <a href="{{ route('booking.manage.show') }}" class="mt-2 inline-flex min-h-11 items-center font-semibold underline decoration-2 underline-offset-4 hover:decoration-primary">Go to My booking</a>
                    </div>
                @else
                    <p class="mt-4 text-sm text-base-content/70">Seats taken by other passengers update on their own. A seat cannot be changed once it is confirmed.</p>
                @endif
            </div>

            {{-- The vessel --}}
            <div class="min-w-0">
                @if ($decks->isEmpty())
                    <div role="alert" class="rounded-2xl border-2 border-warning p-5 font-medium">The seat map for this sailing is not available yet. Please try again later or contact us.</div>
                @else
                    <x-ferry-decks :decks="$decks" :start="$start" label="Deck plan of {{ $ferry->name }}" />

                    {{-- Follows the screen, so it is seen on a long deck too --}}
                    <div role="status" class="pointer-events-none sticky bottom-28 z-10 flex justify-center">
                        <p x-show="news" x-text="news" style="display: none" class="mt-3 rounded-xl border-2 border-error bg-base-100 px-4 py-2.5 font-semibold text-error [box-shadow:4px_4px_0_0_oklch(var(--er))]"></p>
                    </div>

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
                class="sticky bottom-3 z-10 mx-4 mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-base-content bg-base-100 p-3 [box-shadow:4px_4px_0_0_oklch(var(--bc))] sm:mx-7 sm:mb-7 sm:p-4">
                <p aria-live="polite">
                    Seat <strong class="font-display text-lg" x-text="pick?.number"></strong> for <strong x-text="names[passenger]"></strong>
                    <span class="block text-sm text-base-content/70">It cannot be changed once confirmed.</span>
                </p>
                <div class="flex items-center gap-2">
                    <button type="button" class="min-h-12 rounded-2xl px-4 font-semibold transition duration-150 ease-out hover:bg-base-200 active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-base-content" @click="pick = null">Cancel</button>
                    <button type="button" class="{{ $go }} mr-1" @click="$wire.claim(pick.id); pick = null">Confirm seat</button>
                </div>
            </div>
        @endif

        <p wire:loading.delay wire:target="claim" class="px-4 pb-4 text-sm font-medium text-primary sm:px-6" role="status">Saving your seat…</p>

        {{-- @assets: in the head before Alpine starts, and loaded too when the map arrives with a later update --}}
        @assets
            @include('booking.partials.seats-live-script')
        @endassets
    @endif
</section>
