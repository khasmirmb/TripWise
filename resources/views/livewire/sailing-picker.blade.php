@php
    $money = fn ($amount) => '₱ ' . number_format($amount, 2);
    $short = fn ($amount) => '₱ ' . number_format($amount, $amount == floor($amount) ? 0 : 2);
    $roundTrip = count($legs) > 1;
    $stage = isset($legs[$stage ?? '']) ? $stage : 'depart';

    // Vehicles and cargo from the search form: they travel, and are charged, on every leg
    $cargo = \App\Models\CargoRate::priced(session('cargo'));

    // What is chosen so far, and the first leg still to choose
    $total = 0;
    $missing = null;
    foreach ($legs as $leg => $l) {
        if ($l['chosen']) {
            $total += $l['sum'] + $cargo->sum('total');
        }
        if (! $l['chosen'] || $l['without']) {
            $missing ??= $leg;
        }
    }
    // What the button says instead of Continue: a leg to choose, or passengers of it still without a class
    $without = $missing ? $legs[$missing]['without'] : 0;
    $placeFor = $without ? 'Choose a class for ' . $without . ' more' : null;
    $mixes = fn ($counts) => count($counts) > 1 || array_sum($counts) < $passengers
        ? collect($counts)->map(fn ($count, $class) => "$count $class")->join(', ') : array_key_first($counts);
    $gone = collect($legs)->contains(fn ($l) => $l['gone']); // a chosen class no longer fits: Continue is off
    $party = $passengers . ' ' . ($passengers === 1 ? 'passenger' : 'passengers');

    $ferryIcon = '<path d="M2.5 15h19l-2.3 4.3a1.5 1.5 0 0 1-1.3.7H6.1a1.5 1.5 0 0 1-1.3-.7L2.5 15Z" /><path d="M6 10h12a1 1 0 0 1 1 1v2.5H5V11a1 1 0 0 1 1-1Z" /><path d="M9 6h5.5a1 1 0 0 1 1 1v1.5H8V7a1 1 0 0 1 1-1Z" />';
    $press = 'transition duration-150 ease-out active:scale-[.98] motion-reduce:transition-none motion-reduce:active:scale-100';
    // Teal on a hard ink edge that it sinks into when pressed, like "Book a trip" in the navbar
    $go = 'btn btn-primary shadow-[3px_3px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[5px_5px_0_0_oklch(var(--bc))] active:!translate-x-[3px] active:!translate-y-[3px] active:shadow-none disabled:shadow-none motion-reduce:transition-none';
    // The week buttons: the same ink edge on paper, flat and pale when there is nothing further that way
    $key = 'flex h-12 min-w-12 shrink-0 items-center justify-center gap-2 rounded-xl border-2 border-base-content bg-base-100 px-3 font-semibold shadow-[3px_3px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out enabled:hover:-translate-x-0.5 enabled:hover:-translate-y-0.5 enabled:hover:shadow-[5px_5px_0_0_oklch(var(--bc))] enabled:active:!translate-x-[3px] enabled:active:!translate-y-[3px] enabled:active:shadow-none disabled:cursor-not-allowed disabled:border-base-300 disabled:text-base-content/40 disabled:shadow-none motion-reduce:transition-none sm:h-14 sm:px-5';
@endphp

{{-- Alpine holds which leg is on screen (and tells the server on the next request); everything else is server-rendered.
     liveSailings asks every 2.5 s for the seats left on the sailings in view and renders again only when they changed;
     the slow poll covers the other days --}}
<div wire:poll.30s data-seats="{{ json_encode((object) $live) }}" data-seats-url="{{ $live ? $liveUrl : '' }}"
    x-data="{
        stage: $wire.entangle('stage'),
        calm: matchMedia('(prefers-reduced-motion: reduce)').matches,
        // A jump, not a glide: the list has just been swapped for the other leg's
        show(leg) { this.stage = leg; this.$nextTick(() => this.$refs.top.scrollIntoView({ block: 'start' })) },
    }"
    x-init="$watch('stage', leg => show(leg)); liveSailings($root, $wire)">
    {{-- @assets: in the head before Alpine starts --}}
    @assets
        @include('booking.partials.seats-live-script')
    @endassets
    <style>
        /* A whole week across on a desktop; on smaller screens the next day shows its edge */
        .day-strip { --across: 3.35; }
        @media (min-width: 640px) { .day-strip { --across: 4.4; } }
        @media (min-width: 768px) { .day-strip { --across: 5.4; } }
        @media (min-width: 1024px) { .day-strip { --across: 7; } }
        .day-strip > * { flex: 0 0 calc((100% - (var(--across) - 1) * .75rem) / var(--across)); }
        @media (prefers-reduced-motion: no-preference) {
            .fare-tick { animation: fare-tick .35s cubic-bezier(.2, .7, .3, 1) both; }
            @keyframes fare-tick { from { transform: translateY(.5em); opacity: 0 } }
        }
    </style>

    {{-- Days across the full width, then the sailings beside the summary --}}
    <div x-ref="top" class="grid scroll-mt-24 grid-cols-[minmax(0,1fr)] gap-x-8 gap-y-8 pb-8 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start lg:gap-y-12 lg:pb-0 xl:grid-cols-[minmax(0,1fr)_26rem] xl:gap-x-10">
        {{-- Round trip: two stages, each tab says what is chosen for it --}}
        @if ($roundTrip)
            <div role="tablist" aria-label="Legs of your trip" class="grid grid-cols-2 gap-2 sm:gap-4 lg:col-span-full">
                @foreach ($legs as $leg => $l)
                    @php $other = $leg === 'depart' ? 'return' : 'depart'; @endphp
                    <button type="button" role="tab" id="tab-{{ $leg }}" aria-controls="leg-{{ $leg }}" wire:key="tab-{{ $leg }}"
                        aria-selected="{{ $stage === $leg ? 'true' : 'false' }}" :aria-selected="stage === '{{ $leg }}'" :tabindex="stage === '{{ $leg }}' ? 0 : -1"
                        @click="stage = '{{ $leg }}'"
                        @keydown.arrow-right.prevent="stage = '{{ $other }}'; $nextTick(() => document.getElementById('tab-{{ $other }}').focus())"
                        @keydown.arrow-left.prevent="stage = '{{ $other }}'; $nextTick(() => document.getElementById('tab-{{ $other }}').focus())"
                        class="{{ $press }} flex min-h-[4.5rem] min-w-0 items-center gap-3 rounded-2xl border-2 border-base-300 bg-base-100 p-3 text-left hover:border-base-content/50 aria-selected:border-base-content aria-selected:shadow-[4px_4px_0_0_oklch(var(--bc))] sm:gap-4 sm:p-5">
                        <span class="grid size-8 shrink-0 place-items-center rounded-full font-display text-sm font-bold sm:size-10 sm:text-base {{ $l['chosen'] ? 'bg-primary text-primary-content' : 'border-2 border-dashed border-base-content/40' }}" aria-hidden="true">
                            @if ($l['chosen'])
                                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                            @else
                                {{ $loop->iteration }}
                            @endif
                        </span>
                        <span class="min-w-0">
                            <span class="block font-display text-base font-bold leading-tight sm:text-xl">{{ $l['label'] }}</span>
                            <span class="block text-xs leading-snug text-base-content/70 sm:text-base">
                                @if ($l['chosen'])
                                    {{ \Carbon\Carbon::parse("{$l['chosen']->departure_date} {$l['chosen']->departure_time}")->format('D, M j, g:i A') }}, {{ $mixes($l['counts']) }}
                                @else
                                    Choose a sailing
                                @endif
                            </span>
                        </span>
                    </button>
                @endforeach
            </div>
        @endif

        @foreach ($legs as $leg => $l)
            @php $sailings = $l['byDay'][$l['day']] ?? collect(); @endphp
            {{-- A class, not x-show: the server draws the right leg before Alpine starts, and the swap needs no animation frame.
                 "contents" puts its two parts, the days and the sailings, straight into the page grid --}}
            <section wire:key="leg-{{ $leg }}" id="leg-{{ $leg }}" aria-labelledby="{{ $leg }}-heading" class="{{ ! $roundTrip || $stage === $leg ? 'contents' : 'hidden' }}"
                @if ($roundTrip) role="tabpanel" :class="{ hidden: stage !== '{{ $leg }}', contents: stage === '{{ $leg }}' }" @endif>
                {{-- The days: swipe, jump a week, or use the arrow keys --}}
                <div class="min-w-0 lg:col-span-full" x-effect="stage, $nextTick(() => settle())" @resize.window="look()"
                    x-data="{
                        first: true, last: false,
                        look() {
                            const strip = this.$refs.strip;
                            this.first = strip.scrollLeft < 4;
                            this.last = strip.scrollLeft + strip.clientWidth > strip.scrollWidth - 4;
                        },
                        week(by) {
                            const [one, two] = this.$refs.strip.children;
                            this.$refs.strip.scrollBy({ left: by * 7 * (two.offsetLeft - one.offsetLeft), behavior: this.calm ? 'auto' : 'smooth' });
                        },
                        // The chosen day may be further along than the screen shows
                        settle() {
                            const strip = this.$refs.strip, day = strip.querySelector('[aria-pressed=true]');
                            if (day) strip.scrollLeft = day.offsetLeft - strip.firstElementChild.offsetLeft;
                            this.look();
                        },
                        step(event, way) {
                            let day = event.target.closest('button');
                            do day = day?.[way]; while (day?.disabled);
                            day?.focus();
                        },
                    }">
                    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
                        <div class="min-w-0">
                            <p class="font-medium text-base-content/70">{{ $l['label'] }}</p>
                            <h2 id="{{ $leg }}-heading" class="mt-1 flex flex-wrap items-center gap-x-3 font-display text-3xl font-bold leading-tight tracking-tight sm:text-4xl">
                                {{ $l['from'] }}
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-7 text-base-content/40" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                                <span class="sr-only">to</span>
                                {{ $l['to'] }}
                            </h2>
                        </div>
                        <div class="flex w-full gap-3 sm:w-auto">
                            {{-- The search card's own calendar, filled in with this trip. Opening it starts the trip over --}}
                            <a href="{{ route('booking.search.show', array_filter(['type' => $roundTrip ? 'Round Trip' : 'One Way', 'origin' => $legs['depart']['from'], 'destination' => $legs['depart']['to'], 'depart_date' => $legs['depart']['searched'], 'return_date' => $legs['return']['searched'] ?? null, 'passenger' => $passengers])) }}"
                                @if ($cargo->isNotEmpty()) @click="confirm('The calendar starts a new search. You will need to add your vehicles and cargo again.') || $event.preventDefault()" @endif
                                class="{{ $press }} flex h-12 flex-1 items-center justify-center gap-2 rounded-xl border-2 border-base-content/30 bg-base-100 px-3 text-sm font-semibold leading-tight hover:border-base-content sm:h-14 sm:flex-none sm:px-5 sm:text-base">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="size-5 shrink-0" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" /></svg>
                                Choose from the calendar
                            </a>
                            <button type="button" @click="week(-1)" :disabled="first" aria-label="Back 7 days" class="{{ $key }}">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" /></svg>
                                <span class="hidden sm:inline">7 days</span>
                            </button>
                            <button type="button" @click="week(1)" :disabled="last" aria-label="Ahead 7 days" class="{{ $key }}">
                                <span class="hidden sm:inline">7 days</span>
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                            </button>
                        </div>
                    </div>

                    {{-- One tab stop, like the calendar: the arrow keys go from day to day --}}
                    <div x-ref="strip" role="group" aria-label="{{ $l['label'] }} date" @scroll.passive="look()"
                        class="day-strip -mx-4 mt-4 flex snap-x scroll-px-4 gap-3 overflow-x-auto px-4 py-2 [scrollbar-width:none] lg:-mx-2 lg:mt-5 lg:scroll-px-2 lg:px-2 [&::-webkit-scrollbar]:hidden"
                        @keydown.arrow-right.prevent="step($event, 'nextElementSibling')" @keydown.arrow-left.prevent="step($event, 'previousElementSibling')">
                        @foreach ($l['days'] as $d)
                            @php
                                $date = \Carbon\Carbon::parse($d);
                                $sails = $l['byDay']->has($d);
                                $shown = $d === $l['day'];
                                $trips = $sails ? $l['byDay'][$d]->count() . ' ' . \Illuminate\Support\Str::plural('sailing', $l['byDay'][$d]->count()) : '';
                                $few = $sails && $l['seats'][$d] <= 10 ? $l['seats'][$d] . ' ' . \Illuminate\Support\Str::plural('seat', $l['seats'][$d]) . ' left' : '';
                                // Said only when some other day costs more
                                $lowest = $sails && $l['cheapest'][$d] == $l['cheapest']->min() && $l['cheapest']->min() < $l['cheapest']->max();
                                $none = $l['full']->has($d) ? ($passengers === 1 ? 'Full' : "No room for {$passengers}") : 'No sailings';
                            @endphp
                            <button type="button" wire:key="{{ $leg }}-day-{{ $d }}" wire:click="showDay('{{ $leg }}', '{{ $d }}')" wire:loading.class="!border-base-content" wire:target="showDay('{{ $leg }}', '{{ $d }}')"
                                @click="$el.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: calm ? 'auto' : 'smooth' })"
                                aria-pressed="{{ $shown ? 'true' : 'false' }}" tabindex="{{ $shown ? 0 : -1 }}" @disabled(! $sails)
                                aria-label="{{ $date->format('l, F j, Y') }}, {{ $sails ? implode(', ', array_filter([($lowest ? 'lowest fare ' : 'from ') . $short($l['cheapest'][$d]), $trips, $few])) : lcfirst($none) }}"
                                class="flex snap-start flex-col rounded-2xl border-2 p-3 text-left sm:p-4 xl:p-5
                                    {{ $shown ? $press . ' border-base-content bg-primary text-primary-content shadow-[4px_4px_0_0_oklch(var(--bc))]' : ($sails ? $press . ' border-base-300 bg-base-100 hover:border-base-content' : 'cursor-not-allowed border-dashed border-base-300 text-base-content/60') }}">
                                <span class="flex w-full items-baseline justify-between gap-2 text-sm font-semibold lg:text-base">
                                    <span>{{ $date->format('D') }}<span class="hidden xl:inline">{{ substr($date->format('l'), 3) }}</span></span>
                                    @if ($loop->first || $date->day === 1)
                                        <span class="font-bold">{{ $date->format('M') }}</span>
                                    @endif
                                </span>
                                <span class="mt-1 font-display text-5xl font-extrabold leading-none tracking-tight tabular-nums lg:text-6xl xl:text-7xl {{ $sails ? '' : 'text-base-content/30' }}">{{ $date->format('j') }}</span>
                                @if ($sails)
                                    <span class="mt-4 whitespace-nowrap text-xs sm:text-sm xl:text-base {{ $lowest ? 'font-bold' . ($shown ? '' : ' text-primary') : 'font-medium' }}">{{ $lowest ? 'Lowest fare' : 'From' }}</span>
                                    <span class="whitespace-nowrap font-display text-lg font-bold leading-tight tabular-nums sm:text-xl xl:text-2xl 2xl:text-3xl {{ $lowest && ! $shown ? 'text-primary' : '' }}">{{ $short($l['cheapest'][$d]) }}</span>
                                    <span class="mt-2 text-xs sm:text-sm xl:text-base">{{ $trips }}</span>
                                    @if ($few)
                                        <span class="text-xs font-bold sm:text-sm xl:text-base {{ $shown ? '' : 'text-error' }}">{{ $few }}</span>
                                    @endif
                                @else
                                    <span class="mt-4 text-xs font-medium sm:text-sm xl:text-base">{{ $none }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- The sailings of that day --}}
                <div class="min-w-0">
                @error($leg)
                    <div role="alert" class="mb-6 flex items-start gap-3 rounded-2xl border border-error bg-error/10 p-4 font-medium">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5 shrink-0 text-error" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" /></svg>
                        {{ $message }}
                    </div>
                @enderror

                @if ($l['gone'])
                    <p role="alert" wire:key="gone-{{ $leg }}" class="mb-6 rounded-2xl border-2 border-error bg-base-100 p-4 font-semibold sm:p-5 sm:text-lg">{{ $l['gone'] }}</p>
                @endif

                @if ($l['day'])
                    <div class="mb-5 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                        <h3 class="font-display text-2xl font-bold tracking-tight sm:text-3xl">{{ \Carbon\Carbon::parse($l['day'])->format('l, F j') }}</h3>
                        <p class="flex items-center gap-2 text-base-content/70">
                            <span class="size-2 shrink-0 rounded-full bg-success" aria-hidden="true"></span>
                            <span wire:loading.remove wire:target="showDay">{{ $sailings->count() }} {{ $sailings->count() === 1 ? 'sailing' : 'sailings' }}, seats left update live</span>
                            <span wire:loading wire:target="showDay">Loading sailings…</span>
                        </p>
                    </div>

                    {{-- A busy day is a long list: its departure times jump to the sailing --}}
                    @if ($sailings->count() > 3)
                        <nav aria-label="Departure times" class="mb-5 flex flex-wrap gap-2">
                            @foreach ($sailings as $s)
                                <a href="#sailing-{{ $s->id }}" wire:key="jump-{{ $s->id }}" class="{{ $press }} inline-flex min-h-11 items-center rounded-xl border-2 border-base-300 bg-base-100 px-4 font-semibold tabular-nums hover:border-base-content">{{ \Carbon\Carbon::parse($s->departure_time)->format('g:i A') }}</a>
                            @endforeach
                        </nav>
                    @endif
                @endif

                {{-- One roomy block per sailing: the crossing on top, the classes underneath --}}
                <div class="space-y-6 transition-opacity duration-150" wire:loading.class="opacity-40" wire:target="showDay">
                    @forelse ($sailings as $s)
                        @php
                            $departs = \Carbon\Carbon::parse("{$s->departure_date} {$s->departure_time}");
                            $arrives = \Carbon\Carbon::parse("{$s->arrival_date} {$s->arrival_time}");
                            $minutes = $departs->diffInMinutes($arrives);
                            $isChosen = $l['chosen']?->id === $s->id;
                        @endphp
                        <article wire:key="sailing-{{ $s->id }}" id="sailing-{{ $s->id }}" aria-label="{{ $departs->format('g:i A') }} sailing on {{ $s->ferries->name }}"
                            class="group scroll-mt-24 overflow-hidden rounded-3xl border-2 bg-base-100 transition-shadow duration-150 ease-out motion-reduce:transition-none {{ $isChosen ? 'border-base-content shadow-[6px_6px_0_0_oklch(var(--bc))]' : 'border-base-300' }}">
                            <div class="grid md:grid-cols-[15rem_minmax(0,1fr)] lg:grid-cols-1 xl:grid-cols-[17rem_minmax(0,1fr)] 2xl:grid-cols-[21rem_minmax(0,1fr)]">
                                {{-- The vessel --}}
                                <div class="relative h-40 overflow-hidden bg-base-200 sm:h-52 md:h-auto md:min-h-[13rem] lg:h-52 lg:min-h-0 xl:h-auto xl:min-h-[14rem]">
                                    @if ($s->ferries->image)
                                        <img src="{{ asset('ferries/' . $s->ferries->image) }}" alt="{{ $s->ferries->name }}" loading="lazy"
                                            class="absolute inset-0 size-full object-cover transition-transform duration-500 ease-out group-hover:scale-105 motion-reduce:transition-none motion-reduce:group-hover:scale-100">
                                    @else
                                        <svg class="absolute inset-0 m-auto size-12 text-base-content/30" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">{!! $ferryIcon !!}</svg>
                                    @endif
                                    <p class="absolute inset-x-0 bottom-0 bg-black/60 px-5 py-2.5 font-display text-lg font-bold text-white">{{ $s->ferries->name }}</p>
                                </div>

                                {{-- The crossing: the ferry sails over on hover and stays docked once chosen --}}
                                <div class="grid grid-cols-[auto_minmax(3rem,1fr)_auto] items-center gap-x-2 px-5 py-6 sm:gap-x-6 sm:px-8 sm:py-8 xl:px-10">
                                    {{-- Capped, so that a long port name wraps and leaves the crossing its line --}}
                                    <div class="min-w-0 max-w-[7rem] sm:max-w-[13rem]">
                                        <p class="whitespace-nowrap font-display text-[1.75rem] font-bold leading-none tracking-tight tabular-nums sm:text-5xl md:text-4xl lg:text-5xl 2xl:text-6xl">
                                            {{ $departs->format('g:i') }}<span class="ml-1 text-xs font-semibold tracking-normal text-base-content/60 sm:text-lg">{{ $departs->format('A') }}</span>
                                        </p>
                                        <p class="mt-2 text-sm text-base-content/70 sm:mt-3 sm:text-base">{{ $s->departure_port }}</p>
                                    </div>
                                    <div class="text-center">
                                        <p class="whitespace-nowrap text-xs font-medium text-base-content/70 sm:text-base">{{ intdiv($minutes, 60) }}h {{ str_pad($minutes % 60, 2, '0', STR_PAD_LEFT) }}m</p>
                                        <div class="relative mt-2 h-5" aria-hidden="true">
                                            <span class="absolute inset-x-0 top-1/2 border-t-2 border-dashed border-base-300"></span>
                                            <span class="absolute left-0 top-1/2 size-2 -translate-y-1/2 rounded-full bg-base-content"></span>
                                            <span class="absolute right-0 top-1/2 size-2 -translate-y-1/2 rounded-full border-2 border-base-content bg-base-100"></span>
                                            <svg viewBox="0 0 24 24" fill="currentColor"
                                                class="absolute top-0 size-5 bg-base-100 text-primary transition-[left] duration-700 ease-in-out motion-reduce:transition-none {{ $isChosen ? 'left-[calc(100%-1.75rem)]' : 'left-3 group-hover:left-[calc(100%-1.75rem)]' }}">{!! $ferryIcon !!}</svg>
                                        </div>
                                    </div>
                                    <div class="min-w-0 max-w-[7rem] text-right sm:max-w-[13rem]">
                                        <p class="whitespace-nowrap font-display text-[1.75rem] font-bold leading-none tracking-tight tabular-nums sm:text-5xl md:text-4xl lg:text-5xl 2xl:text-6xl">
                                            {{ $arrives->format('g:i') }}<span class="ml-1 text-xs font-semibold tracking-normal text-base-content/60 sm:text-lg">{{ $arrives->format('A') }}</span>
                                        </p>
                                        <p class="mt-2 text-sm text-base-content/70 sm:mt-3 sm:text-base">{{ $s->arrival_port }}</p>
                                        @unless ($arrives->isSameDay($departs))
                                            <p class="text-sm font-semibold sm:text-base">Arrives {{ $arrives->format('D, M j') }}</p>
                                        @endunless
                                    </div>
                                    @if ($isChosen)
                                        <p class="col-span-3 mt-5 font-semibold">Be at the port by {{ $s->stepTime('arrive') }}</p>
                                    @endif
                                </div>
                            </div>

                            @if ($full = $l['cargo'][$s->id]['why'] ?? null)
                                <p class="border-t-2 border-base-300 px-5 py-4 font-medium text-error sm:px-8">Your vehicles or cargo do not fit on this sailing. {{ $full }}</p>
                            @elseif ($l['cargo'][$s->id]['left'] ?? null)
                                <p class="border-t-2 border-base-300 px-5 py-4 text-base-content/70 sm:px-8">Your vehicles and cargo fit. Left on this sailing: <span class="font-semibold text-base-content">{{ $l['cargo'][$s->id]['left'] }}</span></p>
                            @endif

                            {{-- A party may mix classes: how far they are, in words --}}
                            @if ($passengers > 1 && ! $full)
                                <p role="status" class="border-t-2 border-base-300 px-5 pt-4 sm:px-8 sm:pt-5 {{ $isChosen && $l['without'] ? 'font-semibold' : 'text-base-content/70' }}">
                                    @if ($isChosen && $l['without'])
                                        {{ $l['without'] }} {{ $l['without'] === 1 ? 'passenger is' : 'passengers are' }} still without a class. Tap + on a class for them.
                                    @elseif ($isChosen)
                                        All {{ $passengers }} have a class: {{ collect($l['counts'])->map(fn ($count, $class) => "$count $class")->join(', ', ' and ') }}.
                                    @else
                                        Tap a class for all {{ $passengers }}, or use + to mix classes.
                                    @endif
                                </p>
                            @endif

                            {{-- The classes: two across once name and price both fit; the last of an odd number takes the whole row --}}
                            <div class="grid gap-3 {{ $passengers > 1 && ! $full ? '' : 'border-t-2 border-base-300' }} p-4 sm:gap-4 sm:p-6 xl:p-8 min-[1400px]:grid-cols-2 min-[1400px]:[&>:last-child:nth-child(odd)]:col-span-2" role="group" aria-label="Class on the {{ $departs->format('g:i A') }} sailing">
                                @foreach ($s->ferries->fares as $fare)
                                    @php
                                        $left = $l['left'][$s->id][$fare->type];
                                        $count = $isChosen ? $l['counts'][$fare->type] ?? 0 : 0; // passengers in this class
                                        $isPicked = $count > 0;
                                        $fits = $left >= $passengers;
                                        $some = $left > 0 && ! $full; // room for part of the party at least
                                        $call = "select('{$leg}', {$s->id}, {$fare->id})";
                                        $stepKey = 'grid size-11 place-items-center transition duration-150 ease-out enabled:hover:bg-base-200 enabled:active:scale-90 disabled:opacity-25 motion-reduce:transform-none motion-reduce:transition-none';
                                    @endphp
                                    <div wire:key="fare-{{ $s->id }}-{{ $fare->id }}" class="flex flex-col rounded-2xl border-2 transition-colors duration-150 ease-out motion-reduce:transition-none
                                        {{ $isPicked ? 'border-primary bg-primary/10' : ($some ? 'border-base-300 hover:border-base-content' : 'border-dashed border-base-300 bg-base-200') }}">
                                    {{-- The card itself puts everybody in this class --}}
                                    <button type="button" wire:click="{{ $call }}"
                                        aria-pressed="{{ $count === $passengers ? 'true' : 'false' }}" @disabled(! $fits || $full)
                                        class="flex min-h-[5.5rem] flex-1 items-center gap-3 rounded-[0.875rem] p-4 text-left transition-transform duration-150 ease-out enabled:active:scale-[.98] disabled:cursor-not-allowed motion-reduce:transition-none motion-reduce:enabled:active:scale-100 sm:gap-5 sm:p-5">
                                        {{-- The cabin, with a radio mark on its corner: empty, a spinner while the server checks, ticked when it is yours --}}
                                        <span class="relative shrink-0" aria-hidden="true">
                                            @if ($fare->fare_image1)
                                                <img src="{{ asset('ferries/' . $fare->fare_image1) }}" alt="" loading="lazy" class="size-14 rounded-xl object-cover sm:size-20 {{ $fits ? '' : 'opacity-50 grayscale' }}">
                                            @endif
                                            <span class="grid size-6 place-items-center rounded-full border-2 {{ $fare->fare_image1 ? 'absolute -left-2 -top-2' : '' }} {{ $isPicked ? 'border-primary bg-primary text-primary-content' : 'border-base-content/30 bg-base-100' }}">
                                                <span wire:loading wire:target="{{ $call }}" class="loading loading-spinner size-4 {{ $isPicked ? '' : 'text-primary' }}"></span>
                                                @if ($isPicked)
                                                    <svg wire:loading.remove wire:target="{{ $call }}" class="size-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                                                @endif
                                            </span>
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-display text-lg font-bold leading-tight sm:text-xl {{ $fits ? '' : 'text-base-content/60' }}">
                                                {{ $fare->type }}@if ($isPicked)<span class="sr-only"> (selected)</span>@endif
                                            </span>
                                            @if (! $fits)
                                                <span class="mt-1 block text-sm font-medium text-error">{{ $left > 0 ? "Only {$left} left, not enough for {$passengers}" : 'Sold out' }}</span>
                                            @else
                                                <span class="mt-1 block whitespace-nowrap text-sm sm:text-base {{ $left <= 5 ? 'font-semibold text-error' : 'text-base-content/70' }}">{{ $left }} {{ $left === 1 ? 'seat' : 'seats' }} left</span>
                                                <span class="mt-2 block h-1.5 w-24 max-w-full overflow-hidden rounded-full bg-base-300">
                                                    <span class="block h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none {{ $left <= 5 ? 'bg-error' : 'bg-primary' }}" style="width: {{ $fare->seats > 0 ? max(4, min(100, round($left / $fare->seats * 100))) : 0 }}%"></span>
                                                </span>
                                            @endif
                                        </span>
                                        <span class="shrink-0 text-right">
                                            <span class="block whitespace-nowrap font-display text-xl font-bold tabular-nums sm:text-2xl {{ $fits || ($some && $passengers > 1) ? '' : 'text-base-content/40 line-through' }}">{{ $money($fare->price) }}</span>
                                            <span class="block whitespace-nowrap text-xs text-base-content/70 sm:text-sm">
                                                {{ ($fits || $count) && $passengers > 1 ? $money($fare->price * ($count ?: $passengers)) . ' for ' . ($count ?: $passengers) : 'per passenger' }}
                                            </span>
                                        </span>
                                    </button>
                                    @if ($passengers > 1 && ($some || $count))
                                        <div class="flex items-center justify-between gap-3 border-t-2 px-4 pb-4 pt-3 sm:px-5 {{ $isPicked ? 'border-primary/30' : 'border-base-300' }}">
                                            <span class="min-w-0 break-words text-sm font-medium sm:text-base">Passengers in {{ $fare->type }}</span>
                                            <div role="group" aria-label="Passengers in {{ $fare->type }}" class="flex shrink-0 items-center rounded-xl border-2 bg-base-100 transition-colors duration-150 ease-out motion-reduce:transition-none {{ $count ? 'border-primary shadow-[0_3px_0_0_oklch(var(--p))]' : 'border-base-content shadow-[0_3px_0_0_oklch(var(--bc))]' }}">
                                                <button type="button" wire:click="step('{{ $leg }}', {{ $s->id }}, {{ $fare->id }}, false)" @disabled(! $count) aria-label="One fewer in {{ $fare->type }}" class="{{ $stepKey }} rounded-l-[0.6rem]">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14" /></svg>
                                                </button>
                                                <span class="grid h-11 w-10 place-items-center overflow-hidden font-display text-lg font-bold tabular-nums"><span class="fare-tick" wire:key="count-{{ $s->id }}-{{ $fare->id }}-{{ $count }}">{{ $count }}</span></span>
                                                <button type="button" wire:click="step('{{ $leg }}', {{ $s->id }}, {{ $fare->id }}, true)" @disabled(! $some || $count >= min($passengers, $left)) aria-label="One more in {{ $fare->type }}" class="{{ $stepKey }} rounded-r-[0.6rem]">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                                                </button>
                                            </div>
                                        </div>
                                    @endif
                                    </div>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <div class="rounded-3xl border-2 border-dashed border-base-300 px-6 py-12 text-center sm:py-16">
                            <svg class="mx-auto size-14 text-base-content/30" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">{!! $ferryIcon !!}</svg>
                            <p class="mt-3 font-display text-2xl font-bold">No sailing can take {{ $party }}</p>
                            <p class="mx-auto mt-2 max-w-lg text-base-content/70">Nothing on this route has enough seats in the {{ \App\Livewire\SailingPicker::DAYS }} days from {{ \Carbon\Carbon::parse($l['searched'])->format('M j') }}. Try another date or a smaller party.</p>
                            <a href="{{ route('booking.search.show') }}" class="{{ $press }} mt-5 inline-flex min-h-11 items-center rounded-xl border-2 border-base-content px-5 font-semibold hover:bg-base-content hover:text-base-100">Change your search</a>
                        </div>
                    @endforelse
                </div>
                </div>
            </section>
        @endforeach

    {{-- Trip summary: a boarding pass that fills in as you choose --}}
    <aside class="min-w-0 lg:sticky lg:top-24" aria-labelledby="trip-summary-heading">
        <div class="overflow-hidden rounded-3xl border-2 border-base-300 bg-base-100">
            <div class="flex h-1.5" aria-hidden="true">
                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                    <span class="flex-1" style="background:{{ $stripe }}"></span>
                @endforeach
            </div>

            <div class="p-6 xl:p-8">
                <h2 id="trip-summary-heading" class="font-medium text-base-content/70">Your trip</h2>
                <p class="mt-1 font-display text-2xl font-bold leading-snug tracking-tight">{{ $legs['depart']['from'] }} to {{ $legs['depart']['to'] }}</p>
                <p class="mt-1 text-base-content/70">{{ $roundTrip ? 'Round trip' : 'One way' }}, {{ $party }}</p>
            </div>

            @foreach ($legs as $leg => $l)
                {{-- Perforation --}}
                <div class="relative" aria-hidden="true">
                    <span class="absolute -left-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-300 bg-base-200"></span>
                    <span class="absolute -right-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-300 bg-base-200"></span>
                    <div class="mx-6 border-t-2 border-dashed border-base-300"></div>
                </div>

                <div class="p-6 xl:px-8" wire:key="summary-{{ $leg }}">
                    <div class="flex items-center justify-between gap-3">
                        <p class="font-medium text-base-content/70">{{ $l['label'] }}</p>
                        @if ($roundTrip && $l['chosen'])
                            <button type="button" @click="show('{{ $leg }}')" class="-my-2 min-h-11 rounded text-sm font-semibold text-primary underline-offset-4 hover:underline">Change</button>
                        @endif
                    </div>
                    @if ($l['chosen'])
                        @php
                            $departs = \Carbon\Carbon::parse("{$l['chosen']->departure_date} {$l['chosen']->departure_time}");
                            $arrives = \Carbon\Carbon::parse("{$l['chosen']->arrival_date} {$l['chosen']->arrival_time}");
                        @endphp
                        <div class="fare-tick" wire:key="summary-{{ $leg }}-{{ $l['chosen']->id }}-{{ $mixes($l['counts']) }}">
                            <p class="mt-1 font-display text-xl font-bold">{{ $departs->format('D, M j') }}</p>
                            <p class="tabular-nums">{{ $departs->format('g:i A') }} to {{ $arrives->format($arrives->isSameDay($departs) ? 'g:i A' : 'g:i A (D, M j)') }}, {{ $l['chosen']->ferries->name }}</p>
                            <div class="mt-4 space-y-2">
                                @foreach ($l['counts'] as $class => $count)
                                    <div class="flex items-baseline justify-between gap-3">
                                        <span>{{ $class }} &times; {{ $count }}</span>
                                        <span class="whitespace-nowrap font-semibold tabular-nums">{{ $money(($l['fares'][$class] ?? 0) * $count) }}</span>
                                    </div>
                                @endforeach
                                @if ($l['without'])
                                    <p class="font-semibold">{{ $l['without'] }} still without a class</p>
                                @endif
                                @foreach ($cargo as $line)
                                    <div class="flex items-baseline justify-between gap-3">
                                        <span class="min-w-0 break-words">{{ $line->name }} &times; {{ $line->quantity }}</span>
                                        <span class="whitespace-nowrap font-semibold tabular-nums">{{ $money($line->total) }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @if ($l['gone'])
                            <p class="mt-3 text-sm font-semibold text-error">{{ $l['gone'] }}</p>
                        @endif
                    @else
                        <p class="mt-1 font-display text-xl font-bold text-base-content/60">Not chosen yet</p>
                        <p class="mt-1 text-base-content/70">
                            Pick a date from {{ \Carbon\Carbon::parse($l['searched'])->format('M j') }}, then tap a class on the sailing you want.
                        </p>
                    @endif
                </div>
            @endforeach

            <div class="border-t-2 border-base-300 bg-base-200/60 p-6 xl:p-8">
                <p class="font-medium">Total for {{ $party }}</p>
                <p class="fare-tick mt-1 whitespace-nowrap font-display text-4xl font-bold leading-none tracking-tight xl:text-5xl tabular-nums" wire:key="total-{{ $total }}">{{ $money($total) }}</p>

                <div class="hidden lg:block">
                    @error('proceed')
                        <p role="alert" class="mt-4 rounded-xl border border-error bg-error/10 p-3 text-sm font-medium">{{ $message }}</p>
                    @enderror

                    @if ($missing)
                        <button type="button" @click="show('{{ $missing }}')" class="{{ $press }} mt-5 flex min-h-14 w-full items-center justify-center rounded-xl border-2 border-base-content px-4 text-center font-semibold hover:bg-base-content hover:text-base-100">
                            {{ $placeFor ?? 'Choose your ' . ($missing === 'depart' ? 'departure' : 'return') . ' sailing' }}
                        </button>
                    @else
                        <button type="button" wire:key="go-{{ $gone ? 'off' : 'on' }}" wire:click="proceed" @disabled($gone) wire:loading.attr="disabled" wire:target="proceed" class="{{ $go }} btn-lg mt-5 w-full">
                            <span wire:loading.remove wire:target="proceed">Continue to passengers</span>
                            <span wire:loading wire:target="proceed">Checking seats…</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
        <p class="mt-4 px-1 text-sm text-base-content/70">Nothing is charged on this step. Your seats are held once you confirm the booking.</p>
    </aside>
    </div>

    {{-- Phones and tablets: the total and the next action stay within reach. Outside the grid, where it could not leave its own row --}}
    <div class="sticky bottom-0 z-30 -mx-4 border-t border-base-300 bg-base-100 px-4 py-3 lg:hidden">
        @error('proceed')
            <p role="alert" class="mb-2 text-sm font-medium text-error">{{ $message }}</p>
        @enderror
        @foreach (array_filter(array_column($legs, 'gone')) as $why)
            <p class="mx-auto mb-2 max-w-2xl text-sm font-medium text-error">{{ $why }}</p>
        @endforeach
        <div class="mx-auto flex max-w-2xl items-center gap-3">
            <div class="min-w-0 flex-1">
                <p class="truncate text-xs text-base-content/60">Total for {{ $party }}</p>
                <p class="fare-tick whitespace-nowrap font-display text-xl font-bold leading-tight tabular-nums" wire:key="bar-total-{{ $total }}">{{ $money($total) }}</p>
            </div>
            @if ($missing)
                <button type="button" @click="show('{{ $missing }}')" class="{{ $press }} min-h-12 shrink-0 rounded-xl border-2 border-base-content px-4 text-sm font-semibold">
                    {{ $without ? "$without without a class" : 'Choose ' . ($missing === 'depart' ? 'departure' : 'return') }}
                </button>
            @else
                <button type="button" wire:key="bar-go-{{ $gone ? 'off' : 'on' }}" wire:click="proceed" @disabled($gone) wire:loading.attr="disabled" wire:target="proceed" class="{{ $go }} min-h-12 shrink-0 px-6">
                    <span wire:loading.remove wire:target="proceed">Continue</span>
                    <span wire:loading wire:target="proceed">Checking…</span>
                </button>
            @endif
        </div>
    </div>
</div>
