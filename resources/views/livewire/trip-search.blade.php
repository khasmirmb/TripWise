@php
    $maxPassengers = \App\Models\Setting::get('max_passengers');
    $ring = 'outline-2 outline-offset-2 outline-base-content';
    // The small ferry of the route line; it is also what the search button sends off
    $ferry = '<path d="M3 14h18l-2.2 4.5H5.2L3 14Z" /><path d="M6.5 14V10.5h9l2 3.5" /><path d="M9.5 10.5V7.5h3.5v3" /><path d="M2 21.5c1.7 0 1.7-1 3.3-1s1.7 1 3.4 1 1.6-1 3.3-1 1.7 1 3.3 1 1.7-1 3.4-1 1.6 1 3.3 1" />';
@endphp

<div x-data="tripSearch" data-max-passengers="{{ $maxPassengers }}" data-places="{{ json_encode($places) }}">
    @include('livewire.partials.sailing-day-style')
    <style>
        .ts-band { position: absolute; top: 2px; bottom: 2px; left: 0; right: 0; display: none; background: oklch(var(--p) / .16); }
        .ts-band[data-band="mid"], .ts-band[data-band="start"], .ts-band[data-band="end"] { display: block; }
        .ts-band[data-band="start"] { left: 50%; }
        .ts-band[data-band="end"] { right: 50%; }
        .ts-band[data-edge="l"] { border-radius: .75rem 0 0 .75rem; }
        .ts-band[data-edge="r"] { border-radius: 0 .75rem .75rem 0; }
        .ts-band[data-band="mid"] + .ts-day[data-sails] { background: transparent; box-shadow: none; }
        @media (min-width: 640px) {
            .ts-band { top: 3px; bottom: 3px; }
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
        /* A port menu: hangs from its field, or, opened as a modal on a phone, a sheet from the bottom edge */
        .ts-menu { margin: 0; padding: 0; overflow: hidden; color: oklch(var(--bc)); background: oklch(var(--b1)); border: 2px solid oklch(var(--bc)); }
        .ts-menu[open] { display: flex; flex-direction: column; }
        .ts-menu:not(:modal) {
            position: absolute; inset: calc(100% + .75rem) 0 auto; z-index: 30; width: auto; max-height: 26rem;
            border-radius: 1.25rem; box-shadow: 6px 6px 0 0 oklch(var(--bc)); scroll-margin: 1.5rem; animation: ts-drop .16s ease-out;
        }
        .ts-menu:modal {
            inset: auto 0 0; width: 100%; max-width: none; max-height: 85dvh; border-width: 2px 0 0;
            border-radius: 1.5rem 1.5rem 0 0; padding-bottom: env(safe-area-inset-bottom); animation: ts-sheet .24s cubic-bezier(.2, .8, .2, 1);
        }
        .ts-menu::backdrop { background: rgb(0 0 0 / .55); }
        :root:has(.ts-menu:modal) { overflow: hidden; }
        @keyframes ts-drop { from { opacity: 0; transform: translateY(-8px); } }
        @keyframes ts-sheet { from { transform: translateY(100%); } }
        @media (prefers-reduced-motion: reduce) {
            .ts-month, .ts-ferry, .ts-sailing, .ts-menu[open] { animation: none; }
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

                places: [],   // every port with where it sails to, from data-places
                menu: null,   // the port menu that is open: 'origin' or 'destination'
                active: 0,    // the row the arrow keys are on
                query: '',
                note: '',     // what choosing a port did to the other one

                init() {
                    this.places = JSON.parse(this.$root.dataset.places);
                },

                place(name) {
                    return this.places.find((port) => port.name === name);
                },

                get leg() {
                    return this.place(this.$wire.origin)?.sails[this.$wire.destination];
                },

                get canSwap() {
                    return !! this.place(this.$wire.destination)?.sails[this.$wire.origin];
                },

                // One menu's rows: ports that can be chosen first, the others with the reason they cannot
                rows(field) {
                    const from = this.place(this.$wire.origin);
                    const wanted = this.query.trim().toLowerCase();

                    return this.places
                        .filter((port) => `${port.city} ${port.name}`.toLowerCase().includes(wanted))
                        .map((port) => {
                            if (field === 'origin') {
                                const to = Object.keys(port.sails);
                                return {
                                    ...port,
                                    off: to.length ? '' : 'No sailings scheduled',
                                    fact: to.length > 1 ? `${to.length} destinations` : '',
                                    extra: to.length === 1 ? `Sails to ${this.place(to[0]).city}` : '',
                                };
                            }
                            const leg = from?.sails[port.name];
                            return {
                                ...port,
                                off: leg ? '' : port === from ? 'You are leaving from here' : `No direct sailing from ${from?.city}`,
                                fact: leg?.fare ? `from ${leg.fare}` : '',
                                extra: leg ? `${leg.crossing} crossing` : '',
                            };
                        })
                        .sort((a, b) => !! a.off - !! b.off);
                },

                calm() {
                    return matchMedia('(prefers-reduced-motion: reduce)').matches;
                },

                show(field) {
                    // Where you can go depends on where you leave from, so that is asked first
                    if (! this.$wire.origin) field = 'origin';
                    this.hide();
                    this.places = JSON.parse(this.$root.dataset.places);   // the server may have refreshed it
                    this.query = '';
                    this.menu = field;
                    this.active = Math.max(0, this.rows(field).findIndex((port) => port.name === this.$wire[field]));

                    const box = this.$refs[field + 'Menu'];
                    const wide = matchMedia('(min-width: 640px)').matches;
                    this.$refs[field].focus({ preventScroll: true });   // closing the menu hands the focus back here
                    wide ? box.show() : box.showModal();
                    this.$nextTick(() => {
                        const list = box.querySelector('[role=listbox]');
                        const row = list.querySelector('[data-active]');
                        if (row) list.scrollTop = row.offsetTop - list.offsetTop - (list.clientHeight - row.offsetHeight) / 2;
                        // On a phone the filter would bring up the keyboard over the list
                        (wide && box.querySelector('input') || list).focus({ preventScroll: true });
                        if (wide) box.scrollIntoView({ block: 'nearest', behavior: this.calm() ? 'auto' : 'smooth' });
                    });
                },

                hide() {
                    if (this.menu) this.$refs[this.menu + 'Menu'].close();
                    this.menu = null;
                },

                reveal() {
                    document.getElementById(`ts-${this.menu}-${this.active}`)?.scrollIntoView({ block: 'nearest' });
                },

                rowKey(event) {
                    const rows = this.rows(this.menu);
                    const typing = event.target.matches('input');
                    const last = rows.length - 1;
                    let to = { ArrowDown: Math.min(last, this.active + 1), ArrowUp: this.active - 1 }[event.key];

                    if (event.key === 'Enter' || (event.key === ' ' && ! typing)) {
                        event.preventDefault();
                        return this.choose(rows[this.active]);
                    }
                    if (! typing) {
                        if (event.key === 'Home') to = 0;
                        if (event.key === 'End') to = last;
                        // A letter jumps to the next port that starts with it
                        if (event.key.length === 1 && ! event.ctrlKey && ! event.metaKey && ! event.altKey) {
                            to = rows.map((port, i) => (this.active + 1 + i) % rows.length)
                                .find((i) => rows[i].city.toLowerCase().startsWith(event.key.toLowerCase()));
                        }
                    }
                    if (to === undefined) return;

                    event.preventDefault();
                    this.active = Math.max(0, to);
                    this.$nextTick(() => this.reveal());
                },

                // Shown at once, then sent; the server checks the pair again
                choose(port) {
                    if (! port || port.off) return;
                    const field = this.menu;
                    const { origin, destination } = this.$wire;
                    this.hide();
                    this.note = '';

                    if (field === 'destination') {
                        this.$wire.destination = port.name;
                    } else {
                        const sails = Object.keys(port.sails);
                        this.$wire.origin = port.name;
                        if (port.name === destination && sails.includes(origin)) {
                            this.$wire.destination = origin;
                            this.note = 'We turned the trip around for you.';
                        } else if (! sails.includes(destination)) {
                            this.$wire.destination = sails.length === 1 ? sails[0] : '';
                            if (sails.length === 1) this.note = `${port.city} sails only to ${this.place(sails[0]).city}, so that is set for you.`;
                            else if (destination) this.note = `${port.city} does not sail to ${this.place(destination).city}. Choose another destination.`;
                        }
                    }

                    if (this.$wire.origin !== origin || this.$wire.destination !== destination) this.$wire.$commit();
                    if (field === 'origin') this.$wire.destination ? this.$refs.destination.focus() : this.show('destination');
                },

                swap() {
                    const { origin, destination } = this.$wire;
                    this.hide();
                    this.note = '';
                    this.spins++;
                    this.$wire.origin = destination;
                    this.$wire.destination = origin;
                    this.$wire.$commit();
                    if (this.calm()) return;

                    // Each city comes in from the side it was on
                    const axis = matchMedia('(min-width: 640px)').matches ? 'X' : 'Y';
                    [['origin', 1], ['destination', -1]].forEach(([field, side]) => this.$refs[field + 'City'].animate(
                        [{ transform: `translate${axis}(${side * 48}px)`, opacity: 0 }, { transform: 'none', opacity: 1 }],
                        { duration: 280, easing: 'cubic-bezier(.2, .8, .2, 1)' },
                    ));
                },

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
                    if (this.calm()) return;
                    this.$refs.count.animate([{ transform: `translateY(${by * 10}px)`, opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 160, easing: 'ease-out' });
                },
            }));
        });
    </script>

    <form id="trip-search" method="POST" action="{{ route('booking.schedule.show') }}"
        @submit="sending ? $event.preventDefault() : sending = true" @pageshow.window="sending = false"
        class="relative rounded-3xl border border-base-300 bg-base-100 shadow-sm">
        @csrf
        {{-- The route field and the trip type radios below post as origin, destination and type --}}
        <input type="hidden" name="depart_date" value="{{ $departDate }}">
        <input type="hidden" name="return_date" value="{{ $returnDate }}">
        <input type="hidden" name="passenger" value="{{ $passengers }}" :value="$wire.passengers">

        {{-- Vinta sail stripes, as on the home page ticket. Clipped to the card's corners here, so the card itself never clips a port menu --}}
        <div class="pointer-events-none absolute inset-0 flex items-start overflow-hidden rounded-[inherit]" aria-hidden="true">
            @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                <span class="h-1.5 flex-1" style="background:{{ $stripe }}"></span>
            @endforeach
        </div>

        <div class="p-4 pt-6 sm:p-8 sm:pt-10 lg:p-10 lg:pt-12">
            {{-- The route. The browser draws it from data-places and Livewire leaves it alone, so a choice shows before the server answers
                 and an open menu survives every update --}}
            <div wire:ignore data-route @click.window="if (menu && ! $event.target.closest('[data-route]')) hide()">
                <div class="relative grid rounded-3xl border-2 border-base-content/30 sm:grid-cols-2">
                    @foreach (['origin' => ['From', 'Where are you sailing from?'], 'destination' => ['To', 'Where are you going?']] as $field => [$label, $question])
                        <div class="relative min-w-0 {{ $loop->first ? '' : 'border-t-2 border-dashed border-base-content/30 sm:border-l-2 sm:border-t-0' }}">
                            <input type="hidden" name="{{ $field }}" value="{{ $this->$field }}" :value="$wire.{{ $field }}">
                            <button type="button" x-ref="{{ $field }}" @click="menu === '{{ $field }}' ? hide() : show('{{ $field }}')" @keydown.down.prevent="show('{{ $field }}')" @keydown.up.prevent="show('{{ $field }}')"
                                aria-haspopup="dialog" aria-expanded="false" :aria-expanded="menu === '{{ $field }}'"
                                class="group flex w-full items-center gap-4 rounded-[1.375rem] p-4 text-left transition-colors duration-150 ease-out hover:bg-base-200 focus-visible:outline aria-expanded:bg-base-200 motion-reduce:transition-none sm:p-5 lg:p-6 {{ $loop->first ? 'sm:pr-10 lg:pr-12' : 'sm:pl-10 lg:pl-12' }} {{ $ring }}">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold text-base-content/60">{{ $label }}</span>
                                    <span x-ref="{{ $field }}City" class="mt-1 block">
                                        <span class="block truncate font-display text-2xl font-extrabold leading-tight tracking-tight lg:text-4xl" :class="! $wire.{{ $field }} && 'text-base-content/50'"
                                            x-text="place($wire.{{ $field }})?.city ?? 'Choose a port'">{{ $ports[$this->$field] ?? 'Choose a port' }}</span>
                                        <span class="mt-0.5 block truncate text-sm text-base-content/70" x-text="$wire.{{ $field }} || '{{ $loop->first ? 'Where the ferry leaves' : 'Where the ferry takes you' }}'">{{ $this->$field ?: ($loop->first ? 'Where the ferry leaves' : 'Where the ferry takes you') }}</span>
                                    </span>
                                </span>
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-6 shrink-0 transition-transform duration-200 ease-out group-hover:translate-y-0.5 group-aria-expanded:rotate-180 motion-reduce:transition-none" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                            </button>

                            <dialog x-ref="{{ $field }}Menu" class="ts-menu" aria-labelledby="ts-{{ $field }}-question" @click.self="hide()" @close="if (menu === '{{ $field }}') menu = null"
                                @keydown.escape.prevent.stop="hide()" @keydown.tab="$el.matches('dialog:not(:modal)') && hide()">
                                <div class="flex items-start justify-between gap-3 px-5 pt-4">
                                    <div class="min-w-0 pb-2">
                                        <p id="ts-{{ $field }}-question" class="font-display text-lg font-bold leading-tight">{{ $question }}</p>
                                        <p id="ts-{{ $field }}-note" x-show="note" x-text="note" class="mt-1 text-sm text-base-content/70"></p>
                                    </div>
                                    <button type="button" @click="hide()" aria-label="Close" class="-mr-2 -mt-1.5 grid size-11 shrink-0 place-items-center rounded-full transition duration-150 ease-out hover:bg-base-200 active:scale-90 focus-visible:outline sm:hidden {{ $ring }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" /></svg>
                                    </button>
                                </div>
                                {{-- A handful of ports is read faster than it is typed --}}
                                <template x-if="places.length > 6">
                                    <div class="px-3 pb-1 pt-1">
                                        <input type="text" x-model="query" @input="active = 0" @keydown="rowKey($event)" role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls="ts-{{ $field }}-list" :aria-activedescendant="rows('{{ $field }}').length ? 'ts-{{ $field }}-' + active : null"
                                            aria-label="Find a port" placeholder="Type a city or port" autocomplete="off" spellcheck="false"
                                            class="h-12 w-full rounded-xl border-2 border-base-300 bg-base-100 px-4 text-base outline-none transition-colors duration-150 placeholder:text-base-content/60 focus:border-base-content motion-reduce:transition-none">
                                    </div>
                                </template>
                                <ul id="ts-{{ $field }}-list" role="listbox" tabindex="0" aria-labelledby="ts-{{ $field }}-question" aria-describedby="ts-{{ $field }}-note" :aria-activedescendant="rows('{{ $field }}').length ? 'ts-{{ $field }}-' + active : null"
                                    @keydown="rowKey($event)" class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain p-2 outline-none">
                                    <template x-for="(port, i) in rows('{{ $field }}')" :key="port.name">
                                        <li role="option" :id="'ts-{{ $field }}-' + i" :aria-selected="port.name === $wire.{{ $field }}" :aria-disabled="port.off ? 'true' : null" :data-active="i === active ? '' : null"
                                            @click="choose(port)" @pointermove="active = i"
                                            class="flex min-h-16 cursor-pointer items-center justify-between gap-4 rounded-xl px-3 py-2 -outline-offset-2 outline-base-content active:scale-[.99] [&[data-active][aria-selected=false]]:bg-base-200 data-[active]:outline data-[active]:outline-2 aria-selected:bg-primary aria-selected:text-primary-content aria-disabled:cursor-not-allowed aria-disabled:active:scale-100">
                                            <span class="min-w-0" :class="port.off && 'text-base-content/60'">
                                                <span class="flex items-center gap-2 font-display text-lg font-bold leading-tight">
                                                    <span class="truncate" x-text="port.city"></span>
                                                    <svg x-show="port.name === $wire.{{ $field }}" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor" class="size-4 shrink-0" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg>
                                                </span>
                                                <span class="block truncate text-sm" :class="! port.off && 'opacity-75'" x-text="port.name"></span>
                                            </span>
                                            <span class="max-w-[50%] shrink-0 text-right">
                                                <span x-show="port.fact" x-text="port.fact" class="block font-display text-lg font-bold leading-tight tabular-nums"></span>
                                                <span x-text="port.off || port.extra" class="block text-sm" :class="port.off ? 'text-base-content/70' : 'opacity-75'"></span>
                                            </span>
                                        </li>
                                    </template>
                                </ul>
                                <p x-show="! rows('{{ $field }}').length" role="status" class="px-5 pb-5 text-sm">No port matches that. Try the city, like <span x-text="places[0]?.city"></span>.</p>
                            </dialog>
                        </div>
                    @endforeach

                    <button type="button" @click="swap()" disabled :disabled="! canSwap" aria-label="Swap origin and destination" class="absolute right-14 top-1/2 grid size-12 -translate-y-1/2 place-items-center rounded-full border-2 border-base-300 bg-base-100 transition duration-150 ease-out enabled:border-base-content enabled:hover:bg-base-content enabled:hover:text-base-100 enabled:active:scale-90 focus-visible:outline disabled:cursor-not-allowed disabled:text-base-content/40 motion-reduce:transition-none sm:left-1/2 sm:right-auto sm:-translate-x-1/2 {{ $ring }}">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="size-5 transition-transform duration-300 ease-out motion-reduce:transition-none" :style="{ transform: 'rotate(' + spins * 180 + 'deg)' }" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5 7.5 3m0 0L12 7.5M7.5 3v13.5m13.5 0L16.5 21m0 0L12 16.5m4.5 4.5V7.5" class="origin-center sm:rotate-90" /></svg>
                    </button>
                </div>
                <p role="status" class="mt-2.5 min-h-5 px-1 text-sm text-base-content/70">
                    <span x-show="note" x-text="note" class="font-medium text-base-content"></span>
                    <span x-text="leg ? leg.crossing + ' crossing' + (leg.fare ? ', from ' + leg.fare : '') + (canSwap ? '' : '. No sailings back on this route yet.') : ''"></span>
                </p>
            </div>

            <div class="mt-5 grid gap-x-12 gap-y-6 lg:grid-cols-12">
            <div class="min-w-0 space-y-6 lg:col-span-4">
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

                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p id="ts-passengers" class="text-sm font-semibold text-base-content/60">Passengers</p>
                        <p class="text-xs text-base-content/60">Up to {{ $maxPassengers }} on one booking</p>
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

                <div class="flex items-start justify-between gap-4 border-t border-base-300 pt-6 lg:flex-col lg:gap-2">
                    <div aria-live="polite">
                        <h2 id="ts-headline" class="font-display text-2xl font-extrabold leading-tight tracking-tight sm:text-3xl">{{ $headline }}</h2>
                        <p class="mt-1 text-sm text-base-content/70">{{ $subline }}</p>
                    </div>
                    @if ($departDate)
                        <button type="button" wire:click="clearDates" class="shrink-0 rounded-lg py-1 text-sm font-semibold text-primary underline underline-offset-4 hover:no-underline focus-visible:outline {{ $ring }}">Clear dates</button>
                    @endif
                </div>

                @if ($soon)
                    <div>
                        <p id="ts-soon" class="text-sm font-semibold text-base-content/60">{{ $returning ? 'Next sailings back' : 'Next sailing days' }}</p>
                        <div role="group" aria-labelledby="ts-soon" class="-mx-4 mt-2 flex snap-x scroll-px-4 gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:px-0 lg:flex-col">
                            @foreach ($soon as $day)
                                <button type="button" wire:key="soon-{{ $day['date'] }}" wire:click="pickDay('{{ $day['date'] }}')" aria-pressed="{{ $day['picked'] ? 'true' : 'false' }}" class="shrink-0 snap-start rounded-2xl border border-base-300 px-3.5 py-2 text-left transition duration-150 ease-out hover:border-base-content/50 active:scale-[.97] focus-visible:outline aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-primary-content motion-reduce:transition-none lg:flex lg:min-h-11 lg:items-center lg:justify-between {{ $ring }}">
                                    <span class="block text-sm font-semibold">{{ $day['name'] }}</span>
                                    @if ($day['fare'])
                                        <span class="block text-xs tabular-nums opacity-70">from {{ $day['fare'] }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <section class="min-w-0 lg:col-span-8" aria-labelledby="ts-month">
                <div class="flex items-center justify-between gap-4">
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
                                            @include('livewire.partials.sailing-day', ['tabindex' => $cell['date'] === $focus ? 0 : -1])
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

                    <div wire:loading.delay.grid wire:target="showMonth, clearDates, origin, destination, type" class="absolute inset-0 hidden grid-cols-7 content-start gap-1.5 bg-base-100 px-0.5 pt-6 sm:px-[3px]" aria-hidden="true">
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
                    {{-- ignore.self: an update would otherwise undo what x-show set and leave both lines on screen --}}
                    <p wire:ignore.self x-show="! hint && peek?.tip" x-text="peek?.tip" class="font-medium text-base-content" aria-hidden="true" style="display: none"></p>
                    <p wire:ignore.self x-show="! hint && ! peek?.tip">
                        Each day shows its lowest fare and a mark for every sailing, placed by time of day: morning on the left, evening on the right.
                        @if ($lowest !== null) <span class="font-semibold text-primary">Teal</span> marks the lowest fare this month. @endif
                    </p>
                </div>
            </section>
            </div>
        </div>

        {{-- Vehicles and cargo: plain form fields owned by the booking flow (the partial brings its own collapsible).
             Livewire leaves them alone, so what is typed survives every update. The row hides itself while the partial renders nothing. --}}
        <div wire:ignore class="border-t border-base-300 px-4 py-5 sm:px-8 lg:px-10 [&:not(:has(*))]:hidden">
            {{-- $errors inside a Livewire view is the component's own bag; these fields are validated by the controller --}}
            @includeIf('booking.partials.cargo-fields', ['errors' => session('errors') ?: new \Illuminate\Support\ViewErrorBag])
        </div>

        {{-- One strip: the trip in words on the left, and the button that takes it to the sailings on the right --}}
        <div class="flex flex-col gap-5 rounded-b-[calc(1.5rem-1px)] border-t border-base-300 bg-base-200 px-4 py-5 sm:px-8 lg:flex-row lg:items-stretch lg:gap-8 lg:px-10 lg:py-6">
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
