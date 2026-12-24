@php
    $ring = 'outline-2 outline-offset-2 outline-base-content';
    // The small ferry of the route line; it is also what the search button sends off
    $ferry = '<path d="M3 14h18l-2.2 4.5H5.2L3 14Z" /><path d="M6.5 14V10.5h9l2 3.5" /><path d="M9.5 10.5V7.5h3.5v3" /><path d="M2 21.5c1.7 0 1.7-1 3.3-1s1.7 1 3.4 1 1.6-1 3.3-1 1.7 1 3.3 1 1.7-1 3.4-1 1.6 1 3.3 1" />';
@endphp

<div x-data="tripSearch" data-max-passengers="{{ \App\Livewire\TripSearch::MAX_PASSENGERS }}">
    <style>
        .ts-day {
            position: relative; display: flex; flex-direction: column; align-items: flex-start; justify-content: space-between;
            width: 100%; height: 3.25rem; padding: .35rem .4rem; border-radius: .75rem; text-align: left; cursor: default;
            color: oklch(var(--bc) / .38);
            transition: transform .15s ease-out, background-color .15s ease-out, box-shadow .15s ease-out;
        }
        /* A day that sails is a raised key; a day that does not is only a number */
        .ts-day[data-sails] { color: oklch(var(--bc)); background: oklch(var(--bc) / .06); box-shadow: 0 2px 0 oklch(var(--bc) / .14); }
        .ts-day[data-open] { cursor: pointer; }
        .ts-day[data-open]:hover { transform: translateY(-2px); box-shadow: 0 4px 0 oklch(var(--bc) / .2); }
        .ts-day[data-open]:active { transform: translateY(2px); box-shadow: 0 0 0 oklch(var(--bc) / .2); }
        .ts-day[aria-pressed="true"], .ts-day.ts-picking { color: oklch(var(--pc)); background: oklch(var(--p)); box-shadow: 0 2px 0 oklch(var(--bc) / .45); }
        .ts-day:focus-visible { outline: 2px solid oklch(var(--bc)); outline-offset: 2px; }
        .ts-num { font-weight: 700; font-size: .9375rem; line-height: 1.25rem; min-width: 1.25rem; text-align: center; }
        .ts-day[data-today] .ts-num { margin: 0 -.25rem; padding: 0 .25rem; border-radius: 999px; box-shadow: 0 0 0 1.5px currentColor; }
        .ts-fare { font-size: .625rem; line-height: 1; font-variant-numeric: tabular-nums; white-space: nowrap; opacity: .7; }
        .ts-day[data-low] .ts-fare { opacity: 1; font-weight: 700; color: oklch(var(--p)); }
        .ts-day[aria-pressed="true"] .ts-fare, .ts-day.ts-picking .ts-fare { opacity: .9; color: inherit; }
        /* The day from midnight to midnight, with a mark where each sailing leaves */
        .ts-track { position: relative; align-self: stretch; height: 6px; border-bottom: 1px solid oklch(var(--bc) / .2); }
        .ts-track i { position: absolute; bottom: 0; width: 2px; margin-left: -1px; height: 6px; border-radius: 1px 1px 0 0; background: currentColor; }
        .ts-day[aria-pressed="true"] .ts-track, .ts-day.ts-picking .ts-track { border-color: oklch(var(--pc) / .4); }
        .ts-band { position: absolute; top: 2px; bottom: 2px; left: 0; right: 0; display: none; background: oklch(var(--p) / .16); }
        .ts-band[data-band="mid"], .ts-band[data-band="start"], .ts-band[data-band="end"] { display: block; }
        .ts-band[data-band="start"] { left: 50%; }
        .ts-band[data-band="end"] { right: 50%; }
        .ts-band[data-edge="l"] { border-radius: .75rem 0 0 .75rem; }
        .ts-band[data-edge="r"] { border-radius: 0 .75rem .75rem 0; }
        .ts-band[data-band="mid"] + .ts-day[data-sails] { background: transparent; box-shadow: none; }
        @media (min-width: 640px) {
            .ts-day { height: 4.5rem; padding: .5rem .6rem; border-radius: 1rem; }
            .ts-num { font-size: 1.125rem; }
            .ts-fare { font-size: .8125rem; }
            .ts-band { top: 3px; bottom: 3px; }
            .ts-track, .ts-track i { height: 8px; }
            .ts-track i { width: 3px; }
        }
        /* A new month slides in from the side it was asked for */
        @keyframes ts-from-right { from { opacity: 0; transform: translateX(28px); } }
        @keyframes ts-from-left { from { opacity: 0; transform: translateX(-28px); } }
        @keyframes ts-ferry { from { left: 0; } }
        .ts-month { animation: ts-from-right .28s cubic-bezier(.2, .8, .2, 1); }
        [data-dir="-1"] > .ts-month { animation-name: ts-from-left; }
        .ts-ferry { animation: ts-ferry .9s cubic-bezier(.3, .7, .2, 1); }
        /* While the search is on its way the button's ferry keeps sailing */
        @keyframes ts-sailing { from { transform: translateX(-2px) rotate(-4deg); } to { transform: translateX(10px) rotate(4deg); } }
        .ts-sailing { animation: ts-sailing .55s ease-in-out infinite alternate; }
        @media (prefers-reduced-motion: reduce) {
            .ts-month, .ts-ferry, .ts-sailing { animation: none; }
            .ts-day { transition: none; }
            .ts-day[data-open]:hover, .ts-day[data-open]:active { transform: none; }
        }
    </style>

    <script>
        // Runs once, while the page is parsed; Livewire starts Alpine afterwards.
        document.addEventListener('alpine:init', () => {
            Alpine.data('tripSearch', () => ({
                wants: null,  // the day to focus once its month is on the page
                peek: null,   // the day under the pointer or the focus
                hint: '',     // why the last click did nothing
                dir: 1,       // which side the next month slides in from
                spins: 0,
                sending: false,   // the form is on its way to the sailings list

                day(event) {
                    return event.target.closest('[data-date]');
                },

                look(event) {
                    const el = this.day(event);
                    this.peek = el ? { date: el.dataset.date, tip: el.dataset.tip, open: 'open' in el.dataset } : null;
                },

                // Range band for one day: the chosen dates, or a preview up to the day being looked at
                band(date) {
                    const start = this.$wire.departDate;
                    let end = this.$wire.returnDate;
                    if (! end && start && this.$wire.type === 'Round Trip' && this.peek?.open) end = this.peek.date;
                    if (! start || ! end || end <= start) return '';
                    return date === start ? 'start' : date === end ? 'end' : date > start && date < end ? 'mid' : '';
                },

                pick(event) {
                    const el = this.day(event);
                    if (! el) return;
                    if (! ('open' in el.dataset)) return this.hint = el.dataset.why;
                    this.hint = '';
                    el.classList.add('ts-picking');   // shown as chosen at once; the server's answer replaces it
                    this.$wire.pickDay(el.dataset.date).finally(() => {
                        el.classList.remove('ts-picking');
                        this.peek = null;   // what it said about the day may have changed with the leg
                    });
                },

                month(month, dir, wants = null) {
                    this.dir = dir;
                    this.wants = wants;
                    this.$wire.showMonth(month);
                },

                // Each month is a new grid element; this runs when it lands on the page
                arrive(grid) {
                    const el = this.wants && grid.querySelector(`[data-date="${this.wants}"]`);
                    this.wants = null;
                    if (el) this.$nextTick(() => this.land(el));
                },

                // Moves the grid's single tab stop to a day and focuses it
                land(el) {
                    el.closest('[role=grid]').querySelectorAll('[tabindex="0"]').forEach((other) => other.tabIndex = -1);
                    el.tabIndex = 0;
                    el.focus();
                },

                // Arrows move by day and week, Home/End to the ends of the week, PageUp/PageDown by month
                key(event) {
                    const el = this.day(event);
                    if (! el) return;
                    const iso = (d) => d.toISOString().slice(0, 10);
                    const d = new Date(el.dataset.date + 'T00:00:00Z');
                    const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
                    let to;

                    if (step) {
                        d.setUTCDate(d.getUTCDate() + step);
                        to = iso(d);
                    } else if (event.key === 'Home' || event.key === 'End') {
                        const week = [...el.closest('[role=row]').querySelectorAll('[data-date]')];
                        to = (event.key === 'Home' ? week[0] : week.at(-1)).dataset.date;
                    } else if (event.key === 'PageUp' || event.key === 'PageDown') {
                        const day = d.getUTCDate();
                        d.setUTCDate(1);
                        d.setUTCMonth(d.getUTCMonth() + (event.key === 'PageDown' ? 1 : -1));
                        d.setUTCDate(Math.min(day, new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)).getUTCDate()));
                        to = iso(d);
                    } else {
                        return;
                    }

                    event.preventDefault();
                    this.go(to, to > el.dataset.date ? 1 : -1);
                },

                go(date, dir) {
                    const el = this.$root.querySelector(`[data-date="${date}"]`);
                    if (el) return this.land(el);

                    // Not on the page: another month, unless it is a week that has passed or beyond the last month
                    const grid = this.$root.querySelector('[role=grid]');
                    if (date < grid.dataset.first || date.slice(0, 7) > grid.dataset.last) return;
                    this.month(date.slice(0, 7), dir, date);
                },

                // Counted here and sent with the next request; the server clamps it again
                bump(by) {
                    const was = Number(this.$wire.passengers);
                    const now = Math.max(1, Math.min(Number(this.$root.dataset.maxPassengers), was + by));
                    if (now === was) return;
                    this.$wire.passengers = now;
                    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                    this.$refs.count.animate([{ transform: `translateY(${by * 10}px)`, opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 160, easing: 'ease-out' });
                },
            }));
        });
    </script>

    <form id="trip-search" method="POST" action="{{ route('booking.schedule.show') }}"
        @submit="sending ? $event.preventDefault() : sending = true" @pageshow.window="sending = false"
        class="overflow-hidden rounded-3xl border border-base-300 bg-base-100 shadow-sm">
        @csrf
        {{-- The port and trip type radios below post as origin, destination and type --}}
        <input type="hidden" name="depart_date" value="{{ $departDate }}">
        <input type="hidden" name="return_date" value="{{ $returnDate }}">
        <input type="hidden" name="passenger" value="{{ $passengers }}" :value="$wire.passengers">

        {{-- Vinta sail stripes, as on the home page ticket --}}
        <div class="flex h-1.5" aria-hidden="true">
            @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                <span class="flex-1" style="background:{{ $stripe }}"></span>
            @endforeach
        </div>

        <div class="grid gap-10 p-4 sm:p-8 lg:grid-cols-12 lg:gap-12 lg:p-10">
            <div class="min-w-0 space-y-7 lg:col-span-5">
                <fieldset>
                    <legend class="sr-only">Trip type</legend>
                    <div class="relative grid grid-cols-2 rounded-2xl border border-base-300 bg-base-200 p-1">
                        <input type="radio" id="ts-one-way" name="type" value="One Way" wire:model.live="type" class="peer/one sr-only">
                        <input type="radio" id="ts-round-trip" name="type" value="Round Trip" wire:model.live="type" class="peer/round sr-only">
                        <span aria-hidden="true" class="absolute inset-y-1 left-1 w-[calc(50%-0.25rem)] rounded-xl border border-base-300 bg-base-100 shadow-sm transition-transform duration-200 ease-out peer-checked/round:translate-x-full motion-reduce:transition-none"></span>
                        <label for="ts-one-way" class="relative cursor-pointer select-none rounded-xl py-2.5 text-center font-semibold text-base-content/60 transition-colors duration-150 hover:text-base-content active:scale-[.98] peer-checked/one:text-base-content peer-focus-visible/one:outline {{ $ring }}">One way</label>
                        <label for="ts-round-trip" class="relative cursor-pointer select-none rounded-xl py-2.5 text-center font-semibold text-base-content/60 transition-colors duration-150 hover:text-base-content active:scale-[.98] peer-checked/round:text-base-content peer-focus-visible/round:outline {{ $ring }}">Round trip</label>
                    </div>
                </fieldset>

                <div>
                    <fieldset>
                        <legend class="text-sm font-semibold text-base-content/60">From</legend>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            @foreach ($ports as $name => $location)
                                <label wire:key="from-{{ $name }}">
                                    <input type="radio" name="origin" value="{{ $name }}" wire:model.live="origin" class="peer sr-only" @disabled(! isset($routes[$name]))>
                                    <span class="flex h-full cursor-pointer flex-col justify-center rounded-2xl border border-base-300 px-3.5 py-3 transition duration-150 ease-out hover:border-base-content/50 active:scale-[.98] peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-content peer-focus-visible:outline peer-disabled:cursor-not-allowed peer-disabled:opacity-40 peer-disabled:hover:border-base-300 peer-disabled:active:scale-100 motion-reduce:transition-none {{ $ring }}">
                                        <span class="font-display font-bold leading-tight sm:text-lg">{{ $location }}</span>
                                        <span class="mt-0.5 text-xs opacity-70">{{ isset($routes[$name]) ? $name : 'No sailings scheduled' }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <div class="my-3 flex items-center gap-3">
                        <span class="h-px flex-1 bg-base-300"></span>
                        <button type="button" @click="spins++; $wire.swap()" @disabled(! $canSwap) aria-label="Swap origin and destination" class="grid size-11 place-items-center rounded-full border border-base-300 transition duration-150 ease-out hover:border-base-content/50 active:scale-90 focus-visible:outline disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:border-base-300 {{ $ring }}">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5 transition-transform duration-300 ease-out motion-reduce:transition-none" :style="{ transform: 'rotate(' + spins * 180 + 'deg)' }" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5 7.5 3m0 0L12 7.5M7.5 3v13.5m13.5 0L16.5 21m0 0L12 16.5m4.5 4.5V7.5" /></svg>
                        </button>
                        <span class="h-px flex-1 bg-base-300"></span>
                    </div>

                    <fieldset>
                        <legend class="text-sm font-semibold text-base-content/60">To</legend>
                        @if ($origin === '')
                            <p class="mt-2 rounded-2xl border border-dashed border-base-300 px-3.5 py-4 text-sm text-base-content/70">Choose a departure port and its destinations appear here.</p>
                        @else
                            <div class="mt-2 grid grid-cols-2 gap-2">
                                @foreach ($reachable as $name)
                                    <label wire:key="to-{{ $name }}">
                                        <input type="radio" name="destination" value="{{ $name }}" wire:model.live="destination" class="peer sr-only">
                                        <span class="flex h-full cursor-pointer flex-col justify-center rounded-2xl border border-base-300 px-3.5 py-3 transition duration-150 ease-out hover:border-base-content/50 active:scale-[.98] peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-content peer-focus-visible:outline motion-reduce:transition-none {{ $ring }}">
                                            <span class="font-display font-bold leading-tight sm:text-lg">{{ $ports[$name] }}</span>
                                            <span class="mt-0.5 text-xs opacity-70">{{ $name }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </fieldset>
                </div>

                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p id="ts-passengers" class="text-sm font-semibold text-base-content/60">Passengers</p>
                        <p class="text-xs text-base-content/60">Up to {{ \App\Livewire\TripSearch::MAX_PASSENGERS }} on one booking</p>
                    </div>
                    <div role="group" aria-labelledby="ts-passengers" class="flex items-center rounded-2xl border border-base-300 p-1">
                        <button type="button" @click="bump(-1)" :disabled="$wire.passengers <= 1" aria-label="One passenger fewer" class="grid size-11 place-items-center rounded-xl transition duration-150 ease-out hover:bg-base-200 active:scale-90 focus-visible:outline disabled:opacity-30 disabled:hover:bg-transparent {{ $ring }}">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14" /></svg>
                        </button>
                        <output x-ref="count" x-text="$wire.passengers" aria-live="polite" class="w-12 overflow-hidden text-center font-display text-2xl font-bold tabular-nums">{{ $passengers }}</output>
                        <button type="button" @click="bump(1)" :disabled="$wire.passengers >= $root.dataset.maxPassengers" aria-label="One passenger more" class="grid size-11 place-items-center rounded-xl transition duration-150 ease-out hover:bg-base-200 active:scale-90 focus-visible:outline disabled:opacity-30 disabled:hover:bg-transparent {{ $ring }}">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" /></svg>
                        </button>
                    </div>
                </div>
            </div>

            <section class="min-w-0 lg:col-span-7" aria-labelledby="ts-headline">
                <div class="flex items-start justify-between gap-4">
                    <div aria-live="polite">
                        <h2 id="ts-headline" class="font-display text-2xl font-extrabold leading-tight tracking-tight sm:text-3xl">{{ $headline }}</h2>
                        <p class="mt-1 text-sm text-base-content/70">{{ $subline }}</p>
                    </div>
                    @if ($departDate)
                        <button type="button" wire:click="clearDates" class="shrink-0 rounded-lg py-1 text-sm font-semibold text-primary underline underline-offset-4 hover:no-underline focus-visible:outline {{ $ring }}">Clear dates</button>
                    @endif
                </div>

                @if ($soon)
                    <div class="mt-5">
                        <p id="ts-soon" class="text-sm font-semibold text-base-content/60">{{ $returning ? 'Next sailings back' : 'Next sailing days' }}</p>
                        <div role="group" aria-labelledby="ts-soon" class="-mx-4 mt-2 flex snap-x gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:px-0">
                            @foreach ($soon as $day)
                                <button type="button" wire:key="soon-{{ $day['date'] }}" wire:click="pickDay('{{ $day['date'] }}')" aria-pressed="{{ $day['picked'] ? 'true' : 'false' }}" class="shrink-0 snap-start rounded-2xl border border-base-300 px-3.5 py-2 text-left transition duration-150 ease-out hover:border-base-content/50 active:scale-[.97] focus-visible:outline aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-primary-content motion-reduce:transition-none {{ $ring }}">
                                    <span class="block text-sm font-semibold">{{ $day['name'] }}</span>
                                    @if ($day['fare'])
                                        <span class="block text-xs tabular-nums opacity-70">from {{ $day['fare'] }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="mt-5 flex items-center justify-between gap-4">
                    <p id="ts-month" class="font-display text-xl font-bold" aria-live="polite">{{ $title }}</p>
                    <div class="flex gap-1">
                        <button type="button" @click="month('{{ $prev }}', -1)" @disabled(! $prev) aria-label="Previous month" class="grid size-11 place-items-center rounded-full border border-base-300 transition duration-150 ease-out hover:border-base-content/50 active:scale-90 focus-visible:outline disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:border-base-300 {{ $ring }}">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
                        </button>
                        <button type="button" @click="month('{{ $next }}', 1)" @disabled(! $next) aria-label="Next month" class="grid size-11 place-items-center rounded-full border border-base-300 transition duration-150 ease-out hover:border-base-content/50 active:scale-90 focus-visible:outline disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:border-base-300 {{ $ring }}">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                        </button>
                    </div>
                </div>

                <div class="relative mt-2 overflow-hidden" :data-dir="dir">
                    <div role="grid" wire:key="month-{{ $month }}" aria-labelledby="ts-month" data-first="{{ $limit[0] }}" data-last="{{ $limit[1] }}" class="ts-month" x-init="arrive($el)"
                         @click="pick($event)" @keydown="key($event)" @mouseover="look($event)" @mouseleave="peek = null" @focusin="look($event)" @focusout="peek = null">
                        <div role="row" class="grid grid-cols-7 pb-1 text-center text-xs text-base-content/60">
                            @foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $weekday)
                                <span role="columnheader" aria-label="{{ $weekday }}">{{ substr($weekday, 0, 3) }}</span>
                            @endforeach
                        </div>
                        @foreach ($weeks as $row => $week)
                            <div role="row" wire:key="week-{{ $month }}-{{ $row }}" class="grid grid-cols-7">
                                @foreach ($week as $column => $cell)
                                    @if (! $cell)
                                        <span role="gridcell"></span>
                                    @else
                                        <div role="gridcell" wire:key="day-{{ $cell['date'] }}" class="relative p-0.5 sm:p-[3px]">
                                            <span class="ts-band" data-band="{{ $cell['band'] }}" :data-band="band('{{ $cell['date'] }}')" data-edge="{{ [0 => 'l', 6 => 'r'][$column] ?? '' }}"></span>
                                            <button type="button" class="ts-day" data-date="{{ $cell['date'] }}" tabindex="{{ $cell['date'] === $focus ? 0 : -1 }}"
                                                aria-label="{{ $cell['label'] }}" aria-pressed="{{ $cell['picked'] ? 'true' : 'false' }}"
                                                @if ($cell['info']) data-sails data-tip="{{ $cell['tip'] }}" @endif
                                                @if ($cell['open']) data-open @else aria-disabled="true" data-why="{{ $cell['why'] }}" @endif
                                                @if ($cell['today']) data-today @endif
                                                @if ($cell['low']) data-low @endif>
                                                <span class="ts-num font-display">{{ $cell['day'] }}</span>
                                                @if ($cell['info'])
                                                    <span class="ts-fare">{{ $cell['fare'] }}</span>
                                                    <span class="ts-track" aria-hidden="true">
                                                        @foreach ($cell['marks'] as $mark)<i style="left:{{ $mark }}%"></i>@endforeach
                                                    </span>
                                                @endif
                                            </button>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        @endforeach
                    </div>

                    @if (! $days)
                        <p class="absolute inset-x-0 top-1/2 mx-auto w-fit max-w-[90%] -translate-y-1/2 rounded-2xl border border-base-300 bg-base-100 px-4 py-3 text-center text-sm">
                            No sailings {{ $returning ? 'back ' : '' }}in {{ $title }}.
                            @if ($soon)
                                <button type="button" @click="month('{{ substr($soon[0]['date'], 0, 7) }}', {{ $soon[0]['date'] < $month ? -1 : 1 }})" class="font-semibold text-primary underline underline-offset-4 hover:no-underline">Show {{ \Carbon\Carbon::parse($soon[0]['date'])->format('F') }}</button>
                            @endif
                        </p>
                    @endif

                    <div wire:loading.delay.grid wire:target="showMonth, swap, clearDates, origin, destination, type" class="absolute inset-0 hidden grid-cols-7 content-start gap-1.5 bg-base-100 px-0.5 pt-6 sm:px-[3px]" aria-hidden="true">
                        @for ($block = 0; $block < 35; $block++)
                            <span class="h-[2.875rem] animate-pulse rounded-xl bg-base-content/10 motion-reduce:animate-none sm:h-[4.125rem] sm:rounded-2xl"></span>
                        @endfor
                    </div>
                </div>

                <div class="mt-3 min-h-10 text-sm text-base-content/70">
                    <p role="status" x-effect="$wire.origin, $wire.destination, $wire.type; hint = ''">
                        <span x-text="hint"></span>
                        @error('date') <span class="text-error">{{ $message }}</span> @enderror
                    </p>
                    <p x-show="! hint && peek?.tip" x-text="peek?.tip" class="font-medium text-base-content" aria-hidden="true" style="display: none"></p>
                    <p x-show="! hint && ! peek?.tip">
                        Each day shows its lowest fare and a mark for every sailing, placed by time of day: morning on the left, evening on the right.
                        @if ($lowest !== null) <span class="font-semibold text-primary">Teal</span> marks the lowest fare this month. @endif
                    </p>
                </div>
            </section>
        </div>

        {{-- Vehicles and cargo: plain form fields owned by the booking flow (the partial brings its own collapsible).
             Livewire leaves them alone, so what is typed survives every update. The row hides itself while the partial renders nothing. --}}
        <div wire:ignore class="border-t border-base-300 px-4 py-5 sm:px-8 lg:px-10 [&:not(:has(*))]:hidden">
            {{-- $errors inside a Livewire view is the component's own bag; these fields are validated by the controller --}}
            @includeIf('booking.partials.cargo-fields', ['errors' => session('errors') ?: new \Illuminate\Support\ViewErrorBag])
        </div>

        {{-- One strip: the trip in words on the left, and the button that takes it to the sailings on the right --}}
        <div class="flex flex-col gap-5 border-t border-base-300 bg-base-200 px-4 py-5 sm:px-8 lg:flex-row lg:items-stretch lg:gap-8 lg:px-10 lg:py-6">
            <div class="flex min-w-0 flex-1 flex-col justify-center" aria-live="polite">
                @if ($routeChosen)
                    <div class="flex items-center gap-3 font-display text-lg font-bold lg:max-w-lg">
                        <span class="truncate">{{ $ports[$origin] }}</span>
                        <span class="relative h-6 min-w-16 flex-1" aria-hidden="true">
                            <span class="absolute inset-x-0 top-1/2 border-t-2 border-dashed border-base-content/30"></span>
                            {{-- Keyed by route so the ferry sails out again whenever the route changes --}}
                            <svg wire:key="ferry-{{ $origin }}-{{ $destination }}" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="ts-ferry absolute left-[calc(50%-0.75rem)] top-0 size-6 bg-base-200 text-primary">{!! $ferry !!}</svg>
                        </span>
                        <span class="truncate">{{ $ports[$destination] }}</span>
                    </div>
                @else
                    <p class="font-display text-lg font-bold">Your trip</p>
                @endif
                <p class="mt-0.5 text-sm text-base-content/70">
                    @if ($dates) {{ $dates }}, @endif
                    <span x-text="$wire.passengers + ($wire.passengers == 1 ? ' passenger' : ' passengers')">{{ $passengers }} {{ $passengers === 1 ? 'passenger' : 'passengers' }}</span>
                </p>
            </div>

            {{-- Until the trip is complete this is an empty dashed slot that says what is missing; then it turns solid.
                 The ink block on a hard teal edge sinks into it when pressed, like the navbar's "Book a trip". --}}
            <button type="submit" @disabled($reason) :aria-busy="sending"
                class="group flex min-h-14 w-full shrink-0 items-center justify-center gap-3 rounded-2xl px-6 transition-[transform,box-shadow] duration-150 ease-out focus-visible:outline motion-reduce:transition-none lg:w-72 {{ $ring }}
                    enabled:bg-base-content enabled:font-display enabled:text-lg enabled:font-bold enabled:text-base-100 enabled:shadow-[4px_4px_0_0_oklch(var(--p))]
                    enabled:hover:-translate-x-0.5 enabled:hover:-translate-y-0.5 enabled:hover:shadow-[6px_6px_0_0_oklch(var(--p))]
                    enabled:active:translate-x-1 enabled:active:translate-y-1 enabled:active:shadow-none
                    disabled:cursor-not-allowed disabled:border-2 disabled:border-dashed disabled:border-base-content/30 disabled:text-sm disabled:font-medium disabled:text-base-content/70">
                @if ($reason)
                    {{ $reason }}
                @else
                    <span x-text="sending ? 'Finding sailings' : 'Find sailings'">Find sailings</span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="size-6 transition-transform duration-200 ease-out group-hover:translate-x-1.5 motion-reduce:transition-none" :class="sending && 'ts-sailing'" aria-hidden="true">{!! $ferry !!}</svg>
                @endif
            </button>
        </div>
    </form>
</div>
