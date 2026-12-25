@php
    $board = \App\Livewire\NextSailings::class;

    // "Zamboanga Port" reads better as "Zamboanga" in a timetable
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));
    $chip = 'rounded-full border px-4 py-2 text-sm font-semibold transition duration-150 ease-out active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content';
    $chipOn = 'border-base-content bg-base-content text-base-100';
    $chipOff = 'border-base-content/25 text-base-content/80 hover:border-base-content/60 hover:text-base-content';
@endphp

{{-- A terminal departures board; it follows the site theme --}}
<div wire:poll.30s x-data="departuresBoard" data-now="{{ $now->getTimestampMs() }}"
    class="overflow-hidden rounded-3xl border border-base-300 bg-base-100 text-base-content">
    <style>
        @media (prefers-reduced-motion: no-preference) {
            /* The tiles flip when the row is pointed at, never by themselves */
            .group:hover .flap { animation: flap .45s cubic-bezier(.2, .7, .3, 1) both; transform-origin: 50% 0; }
            @keyframes flap { from { transform: perspective(12rem) rotateX(-88deg); opacity: .2 } to { transform: none; opacity: 1 } }
        }
    </style>

    {{-- Vinta sail stripes --}}
    <div class="flex h-1.5" aria-hidden="true">
        @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
        <span class="flex-1" style="background:{{ $stripe }}"></span>
        @endforeach
    </div>

    <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-4 border-b border-base-content/10 px-5 py-4 lg:px-8">
        @if ($origins->count() > 1)
        <div class="-mx-1 flex gap-2 overflow-x-auto px-1 py-1" role="group" aria-label="Show departures from">
            <button type="button" wire:click="$set('from', '')" aria-pressed="{{ $origins->contains($from) ? 'false' : 'true' }}"
                class="{{ $chip }} {{ $origins->contains($from) ? $chipOff : $chipOn }} shrink-0">All ports</button>
            @foreach ($origins as $origin)
            <button type="button" wire:click="$set('from', @js($origin))" aria-pressed="{{ $from === $origin ? 'true' : 'false' }}"
                class="{{ $chip }} {{ $from === $origin ? $chipOn : $chipOff }} shrink-0">{{ $place($origin) }}</button>
            @endforeach
        </div>
        @endif

        <p class="ml-auto flex items-baseline gap-3">
            <span class="text-sm text-base-content/60">Manila time</span>
            <span class="font-display text-2xl font-bold tabular-nums" wire:ignore x-text="clock(now)">{{ $now->format('g:i:s A') }}</span>
        </p>
    </div>

    @if ($sailings->isEmpty())
    <p class="px-5 py-14 text-base-content/70 lg:px-8">No sailings are scheduled right now. Check back soon, or <a href="{{ route('contact') }}" class="underline underline-offset-4">ask us about a trip</a>.</p>
    @else
    <ul class="divide-y divide-base-content/10 transition-opacity duration-150" wire:loading.class="opacity-40" wire:target="from">
        @foreach ($sailings as $sailing)
        @php
            $ferry = $sailing->ferries;
            $departs = $board::at($sailing->departure_date, $sailing->departure_time);
            $arrives = $board::at($sailing->arrival_date ?: $sailing->departure_date, $sailing->arrival_time);
            $minutes = max(0, (int) $now->diffInMinutes($departs, false));
            $seats = $seatsLeft[$sailing->id] ?? [];
            $label = $board::status($sailing, $now);
            // From when each state holds, so the board turns over between two refreshes
            $steps = $sailing->timeline();
            $states = [[$steps['checkin'], 'Check-in open'], [$steps['boarding'], 'Boarding'], [$steps['closes'], 'Boarding closed'], [$departs, 'Sailed']];
            $route = $place($sailing->departure_port) . ' to ' . $place($sailing->arrival_port);
        @endphp
        <li wire:key="sailing-{{ $sailing->id }}" class="group"
            x-data="{ open: false, departs: {{ $departs->getTimestampMs() }}, asked: false, states: @js(array_map(fn ($state) => [$state[0]->getTimestampMs(), $state[1]], $states)), get state() { return this.states.filter(([from]) => from <= this.now).pop()?.[1] } }"
            x-effect="if (departs <= now && ! asked) { asked = true; $wire.$refresh() }">
            <div class="grid grid-cols-2 items-center gap-x-4 gap-y-5 px-5 py-6 lg:grid-cols-[9rem_minmax(0,1.25fr)_minmax(0,1fr)_12.5rem_8.5rem_auto] lg:gap-x-7 lg:px-8">

                {{-- Departure time on split-flap tiles --}}
                <div class="order-1">
                    <div class="flex items-end gap-1.5">
                        <span class="flex gap-0.5" aria-hidden="true">
                            @foreach (str_split($departs->format('g:i')) as $i => $char)
                            @if ($char === ':')
                            <span class="flex h-11 items-center font-display text-3xl font-bold text-base-content/50">:</span>
                            @else
                            <span class="flap relative flex h-11 w-7 items-center justify-center rounded-md bg-base-content/10 font-display text-3xl font-bold tabular-nums after:absolute after:inset-x-0 after:top-1/2 after:h-px after:bg-base-100" style="animation-delay: {{ $i * 70 }}ms">{{ $char }}</span>
                            @endif
                            @endforeach
                        </span>
                        <span class="pb-1 text-sm font-semibold" aria-hidden="true">{{ $departs->format('A') }}</span>
                        <span class="sr-only">Departs {{ $departs->format('g:i A') }}</span>
                    </div>
                    <p class="mt-2 text-sm text-base-content/60">{{ $departs->format('D, M j') }}</p>
                </div>

                {{-- Route: the ferry waits at the origin and crosses when you point at the row --}}
                <div class="order-3 col-span-2 lg:order-2 lg:col-span-1">
                    <p class="flex items-baseline justify-between gap-3 font-display text-xl font-bold leading-tight">
                        <span class="truncate">{{ $place($sailing->departure_port) }}</span>
                        <span class="sr-only">to</span>
                        <span class="truncate text-right">{{ $place($sailing->arrival_port) }}</span>
                    </p>
                    <div class="relative mt-2 h-6" aria-hidden="true">
                        <span class="absolute inset-x-1 top-1/2 border-t-2 border-dotted border-base-content/30"></span>
                        <span class="absolute left-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full bg-base-content"></span>
                        <span class="absolute right-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full border-2 border-base-content bg-base-100"></span>
                        <span class="absolute left-4 top-0 transition-[left] duration-[1600ms] ease-in-out group-hover:left-[calc(100%-2.5rem)] motion-reduce:transition-none"
                            :style="open ? 'left: calc(100% - 2.5rem)' : ''">
                            <svg class="size-6 bg-base-100" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M2.5 15h19l-2.3 4.3a1.5 1.5 0 0 1-1.3.7H6.1a1.5 1.5 0 0 1-1.3-.7L2.5 15Z" />
                                <path d="M6 10h12a1 1 0 0 1 1 1v2.5H5V11a1 1 0 0 1 1-1Z" />
                                <path d="M9 6h5.5a1 1 0 0 1 1 1v1.5H8V7a1 1 0 0 1 1-1Z" />
                                <path d="M11 2.5h2V5h-2z" />
                            </svg>
                        </span>
                    </div>
                    @if ($arrives->gt($departs))
                    <p class="mt-1 text-sm text-base-content/60">{{ $board::duration($departs->diffInMinutes($arrives)) }}, arrives {{ $arrives->format('g:i A') }}</p>
                    @endif
                </div>

                {{-- Vessel --}}
                <div class="order-4 flex min-w-0 items-center gap-3 lg:order-3">
                    <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="" class="size-10 shrink-0 rounded-xl object-cover sm:size-12" loading="lazy">
                    <div class="min-w-0">
                        <p class="truncate font-semibold">{{ $ferry->name }}</p>
                        <p class="truncate text-sm text-base-content/60">Trip {{ $sailing->schedule_number }}</p>
                    </div>
                </div>

                {{-- Live status: label from the timetable, countdown ticked by the browser --}}
                <div class="order-2 text-right lg:order-4 lg:text-left">
                    <p class="flex items-center justify-end gap-2 font-semibold lg:justify-start">
                        <span class="size-2 shrink-0 rounded-full" style="background:#f2b705{{ $label === 'Boarding' ? '' : ';display:none' }}" x-show="state === 'Boarding'" aria-hidden="true"></span>
                        <span data-label="{{ $label }}" x-text="state ?? $el.dataset.label">{{ $label }}</span>
                    </p>
                    <p class="mt-0.5 text-sm tabular-nums text-base-content/60" wire:ignore x-text="departs > now ? 'in ' + countdown(departs - now) : ''">in {{ $board::duration($minutes) }}</p>
                    {{-- Fills over the 12 hours before departure --}}
                    <div class="ml-auto mt-2 h-1 w-full max-w-[10rem] overflow-hidden rounded-full bg-base-content/10 lg:ml-0" aria-hidden="true">
                        <div class="h-full rounded-full bg-base-content/70" style="width: {{ max(0, min(100, 100 - $minutes / 7.2)) }}%" :style="'width:' + Math.max(0, Math.min(100, 100 - (departs - now) / 432000)) + '%'"></div>
                    </div>
                </div>

                {{-- Fares and seats --}}
                <div class="order-5 text-right lg:text-left">
                    @if ($ferry->fares->isNotEmpty())
                    <p class="text-sm text-base-content/60">from</p>
                    <p class="font-display text-xl font-bold tabular-nums leading-tight">₱ {{ number_format($ferry->fares->min('price'), 2) }}</p>
                    <p class="mt-0.5 text-sm text-base-content/60">{{ ($free = array_sum($seats)) ? $free . ' ' . Str::plural('seat', $free) . ' left' : 'Sold out' }}</p>
                    @endif
                </div>

                <div class="order-6 col-span-2 flex items-center justify-between gap-2 lg:col-span-1 lg:justify-end">
                    <button type="button" @click="open = ! open" :aria-expanded="open" aria-controls="sailing-{{ $sailing->id }}-classes"
                        class="flex h-11 items-center gap-2 rounded-xl px-3 text-sm font-semibold text-base-content/80 transition duration-150 ease-out hover:bg-base-content/10 hover:text-base-content active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-base-content">
                        <span class="lg:sr-only">Classes and seats<span class="sr-only"> on the {{ $departs->format('g:i A') }} sailing, {{ $route }}</span></span>
                        <svg class="size-5 transition-transform duration-200" :class="open && 'rotate-180'" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                    </button>
                    <a href="{{ route('booking.search.show') }}"
                        class="flex h-11 items-center rounded-xl bg-base-content px-5 font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content">Book<span class="sr-only"> the {{ $departs->format('g:i A') }} sailing, {{ $route }}</span></a>
                </div>
            </div>

            {{-- Classes on this sailing: one square per seat, solid while it is still for sale --}}
            <div id="sailing-{{ $sailing->id }}-classes" x-show="open" x-collapse x-cloak>
                <div class="grid gap-x-10 gap-y-6 border-t border-dashed border-base-content/15 bg-base-content/5 px-5 py-6 sm:grid-cols-2 lg:px-8">
                    @forelse ($ferry->fares as $fare)
                    @php $free = $seats[$fare->type] ?? 0; @endphp
                    <div>
                        <div class="flex items-baseline justify-between gap-4">
                            <h3 class="font-display text-lg font-bold">{{ $fare->type }}</h3>
                            <p class="font-display text-lg font-bold tabular-nums">₱ {{ number_format($fare->price, 2) }}</p>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-1" aria-hidden="true">
                            @for ($i = 0; $i < $fare->seats; $i++)
                            <span class="size-2.5 rounded-[3px] {{ $i < $free ? 'bg-base-content' : 'border border-base-content/40' }}"></span>
                            @endfor
                        </div>
                        <p class="mt-2 text-sm text-base-content/70">
                            @if ($free > 0) {{ $free }} of {{ $fare->seats }} seats left @else Sold out @endif
                        </p>
                    </div>
                    @empty
                    <p class="text-base-content/70">Fares for this vessel have not been published yet.</p>
                    @endforelse
                </div>
            </div>
        </li>
        @endforeach
    </ul>
    @endif

    <p class="flex flex-wrap justify-between gap-x-6 gap-y-1 border-t border-base-content/10 px-5 py-3 text-sm text-base-content/60 lg:px-8">
        <span>Refreshes every 30 seconds. Last checked {{ $now->format('g:i:s A') }}.</span>
    </p>
</div>

@script
<script>
    // One clock for the whole board, corrected to the server's time so a wrong phone clock cannot skew the countdowns
    Alpine.data('departuresBoard', () => ({
        now: 0,
        init() {
            const skew = Number(this.$el.dataset.now) - Date.now();
            this.now = Date.now() + skew;
            setInterval(() => this.now = Date.now() + skew, 1000);
        },
        clock: (ms) => new Date(ms).toLocaleTimeString('en-US', { timeZone: 'Asia/Manila' }),
        countdown(ms) {
            const s = Math.floor(ms / 1000), d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
            return d ? `${d} d ${h} h` : (h ? `${h} h ` : '') + `${m} min ${String(s % 60).padStart(2, '0')} s`;
        },
    }));
</script>
@endscript
