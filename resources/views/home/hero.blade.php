@php
    use App\Models\Ports;
    use App\Models\Schedules;
    use App\Models\Setting;
    use App\Support\PortTowns;
    use Carbon\Carbon;

    $style = Setting::get('hero_style');
    $style = in_array($style, ['sea', 'photo']) ? $style : 'map';
    $ring = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content';
    $ink = 'focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-base-content';
    $cities = $ports->pluck('location', 'name');
    $today = Carbon::today('Asia/Manila');

    // The routes that can be booked: [from => [to => days from today with a ferry, when the next one leaves, minutes it takes]].
    // A month of days is plenty here, the search page has the full calendar; a route that starts later gives its first day.
    $limit = $today->copy()->addDays(30)->toDateString();
    $sailings = fn () => Schedules::openOnline()->reorder()->toBase()->whereColumn('departure_port', '!=', 'arrival_port');
    $soon = $sailings()->where('departure_date', '<=', $limit)->distinct()->orderBy('departure_date')->orderBy('departure_time')
        ->get(['departure_port', 'arrival_port', 'departure_date', 'departure_time', 'arrival_time']);
    $later = $sailings()->groupBy('departure_port', 'arrival_port')->havingRaw('MIN(departure_date) > ?', [$limit])
        ->selectRaw('departure_port, arrival_port, MIN(departure_date) as departure_date, MIN(departure_time) as departure_time, MIN(arrival_time) as arrival_time')->get();
    $legs = $soon->concat($later)
        ->filter(fn ($leg) => isset($cities[$leg->departure_port], $cities[$leg->arrival_port]))
        ->groupBy(['departure_port', 'arrival_port'])
        ->map(fn ($to) => $to->map(function ($rows) use ($today) {
            $first = $rows->first();
            $minutes = intdiv(strtotime($first->arrival_time) - strtotime($first->departure_time), 60);

            return [
                'days' => $rows->map(fn ($row) => $today->diffInDays(substr($row->departure_date, 0, 10) . ' Asia/Manila'))->unique()->take(12)->values(),
                'at' => date('g:i A', strtotime($first->departure_time)),
                'minutes' => $minutes > 0 ? $minutes : $minutes + 1440, // may arrive the next morning
            ];
        }));

    // Where each port lies: its own position, else that of its town, else nowhere (then it is only on the ticket)
    $places = $ports->map(function ($port) {
        [$lat, $lon] = $port->latitude !== null && $port->longitude !== null
            ? [(float) $port->latitude, (float) $port->longitude]
            : PortTowns::find($port->location, $port->name) ?? [null, null];

        return ['name' => $port->name, 'city' => $port->location, 'lat' => $lat, 'lon' => $lon];
    })->values();

    $heroData = ['today' => $today->toDateString(), 'ports' => $places, 'legs' => (object) $legs->all()];
    // The map's script is only named inside app.js: said here, the browser fetches both at once
    $script = $style === 'map' ? rescue(fn () => Vite::asset('resources/js/home-hero.js'), null, false) : null;

    $leaves = $next && isset($legs[$next->departure_port][$next->arrival_port]) ? $next->departsAt() : null;

    $fields = [
        'from' => ['From', 'Where from?', 'Where are you leaving from?'],
        'to' => ['To', 'Where to?', 'Where are you going?'],
        'day' => ['Day', 'Which day?', 'Days with a ferry'],
    ];
@endphp

    {{-- Hero: a map of the ports to tap, and the ticket it fills in, which starts the booking. The ticket alone is enough:
         the map is the same choice for the eye (resources/js/home-hero.js). Settings can put a living sea or a photo here instead --}}
    <section data-hero x-data="heroTicket" class="{{ $style === 'map' ? 'hero-map flex flex-col lg:min-h-[clamp(40rem,calc(100svh-5rem),58rem)]' : 'bg-base-100' }}">
        <script type="application/json" id="hero-data">@json($heroData)</script>

        @if ($style === 'map')
        <link rel="preload" as="fetch" type="application/json" crossorigin fetchpriority="high" href="{{ asset('maps/philippines.json') }}">
        @if ($script) <link rel="modulepreload" href="{{ $script }}"> @endif
        <style>
            .hero-map { position: relative; overflow: hidden; background: var(--map-sea);
                --map-sea: #c5dfe4; --map-shoal: #d3e8eb; --map-shallow: #e2f1f2; --map-grid: rgb(23 24 27 / .09);
                --map-land: #fbfaf5; --map-upland: #f3f1e4; --map-inland: #e9e8d3; --map-coast: #34393d;
                --map-words: #6b6d5c; --map-sea-words: #4e7c88; --map-route: #17181b; --map-faint: rgb(23 24 27 / .3); --map-chosen: #0f766e; }
            [data-theme=dark] .hero-map {
                --map-sea: #0c1f25; --map-shoal: #11282e; --map-shallow: #173239; --map-grid: rgb(200 225 230 / .07);
                --map-land: #2c2e2f; --map-upland: #343733; --map-inland: #3d4138; --map-coast: #87949a;
                --map-words: #a9ac9c; --map-sea-words: #6f9aa6; --map-route: #dfe7e8; --map-faint: rgb(223 231 232 / .3); --map-chosen: #2dd4bf; }
            .map-layer { position: absolute; inset: 0; width: 100%; height: 100%; }
            .map-water { opacity: 0; transition: opacity .6s ease-out; pointer-events: none; }
            .map-water[data-ready] { opacity: 1; }

            /* A port: a dot on its pier and its name on a key; several close together are one dot with their number */
            .map-port { position: absolute; left: 0; top: 0; width: 0; height: 0; cursor: pointer; }
            .map-port[data-state=picked] { z-index: 2; }
            .map-port > i { position: absolute; left: -.5rem; top: -.5rem; width: 1rem; height: 1rem; border-radius: 50%; border: 3px solid oklch(var(--bc)); background: oklch(var(--b1)); font: 700 .875rem/1.65rem Inter, sans-serif; text-align: center; transition: transform .15s ease-out; }
            .map-port > i::after { content: ''; position: absolute; inset: -.9rem; border-radius: 50%; }
            .map-port[data-group] > i { left: -1rem; top: -1rem; width: 2rem; height: 2rem; border-width: 2px; }
            .map-port > span { position: absolute; left: 0; top: 0; height: 1.875rem; padding: 0 .5rem; border-radius: .6rem; border: 2px solid oklch(var(--bc)); background: oklch(var(--b1)); box-shadow: 0 3px 0 oklch(var(--bc));
                font: 700 .875rem/1.6rem Inter, sans-serif; white-space: nowrap; margin-top: 0; transition: margin-top .15s ease-out, box-shadow .15s ease-out; }
            .map-port > span::after { content: ''; position: absolute; inset: -.5rem; }
            .map-port > span[hidden] { display: none; }
            .map-port:hover > i { transform: scale(1.25); }
            .map-port:hover > span { margin-top: -2px; box-shadow: 0 5px 0 oklch(var(--bc)); }
            .map-port:active > span { margin-top: 3px; box-shadow: none; }
            .map-port[data-state=picked] > i { background: oklch(var(--p)); }
            .map-port[data-state=picked] > span { background: oklch(var(--p)); color: oklch(var(--pc)); }
            .map-port[data-state=quiet] > i { border-color: oklch(var(--bc) / .4); }
            .map-port[data-state=quiet] > span { border-color: oklch(var(--bc) / .35); box-shadow: none; color: oklch(var(--bc) / .7); }

            .map-note { position: absolute; left: 0; top: 0; z-index: 3; width: max-content; max-width: 17rem; padding: .5rem .8rem; border-radius: .75rem; background: oklch(var(--bc)); color: oklch(var(--b1)); font-size: .9375rem; line-height: 1.35; pointer-events: none; }
            .map-note[hidden] { display: none; }
            .map-note > span { display: block; }
            .map-note > span:first-child { font-weight: 700; }
            .map-via { pointer-events: auto; margin: .4rem 0 .15rem; min-height: 2.5rem; padding: .3rem .7rem; border-radius: .6rem; background: oklch(var(--b1)); color: oklch(var(--bc)); font-weight: 700; text-align: left; transition: transform .15s ease-out; }
            .map-via:active { transform: scale(.97); }

            .map-tools { position: absolute; right: 1rem; top: 1rem; z-index: 4; display: grid; gap: .5rem; }
            .map-tool { display: grid; width: 2.75rem; height: 2.75rem; place-items: center; border-radius: .75rem; border: 2px solid oklch(var(--bc)); background: oklch(var(--b1)); box-shadow: 0 3px 0 oklch(var(--bc)); transition: transform .15s ease-out, box-shadow .15s ease-out; }
            .map-tool[hidden] { display: none; }
            .map-tool:hover { background: oklch(var(--b2)); }
            .map-tool:active { transform: translateY(3px); box-shadow: none; }
            @media (min-width: 640px) { .map-port > span { height: 2.125rem; padding: 0 .7rem; font-size: 1rem; line-height: 1.85rem; } }
            @media (max-width: 639px) { .map-tools { top: auto; bottom: calc(100% - 26rem); right: .75rem; } }
            @media (prefers-reduced-motion: reduce) { .map-port *, .map-tool, .map-water { transition: none; } }
        </style>

        <div data-route-map="{{ asset('maps/philippines.json') }}" aria-hidden="true" class="absolute inset-0 touch-pan-y select-none lg:cursor-grab lg:active:cursor-grabbing"></div>
        <p class="sr-only" role="status" x-text="snag ? snag.text + (snag.via ? '. Go through ' + cities[snag.via] : '') : from && to ? cities[from] + ' to ' + cities[to] + '. ' + crossing().join('. ') : ''"></p>

        <div class="pointer-events-none relative mx-auto h-[27rem] w-full max-w-screen-xl px-4 pt-6 sm:h-[35rem] lg:h-auto lg:flex-1 lg:pt-10">
            <div data-hero-title class="w-fit max-w-[15rem] sm:max-w-sm lg:max-w-[25rem]">
                <h1 class="text-balance break-words font-display text-[2rem] font-extrabold leading-[1.12] tracking-tight sm:text-[2.25rem] lg:text-[3.25rem]">{{ Setting::get('hero_title') }}</h1>
                <p class="mt-2 text-base font-medium leading-snug text-base-content/80 lg:mt-3 lg:text-lg" x-text="step()">Tap a port to start, then where you want to go.</p>
            </div>
        </div>
        @elseif ($style === 'sea')
        <h1 class="sr-only">{{ Setting::get('hero_title') }}</h1>
        <div data-living-sea="{{ asset('images/place2.jpg') }}" aria-hidden="true" class="relative h-[27rem] overflow-hidden bg-[#8fb0b9] sm:h-[32rem] lg:h-[clamp(30rem,calc(82svh-4rem),50rem)] [[data-theme=dark]_&]:bg-[#0b1722]"></div>
        @else
        <div class="mx-auto w-full max-w-screen-xl px-4 pb-6 pt-7 lg:pb-9 lg:pt-11">
            <h1 class="text-balance break-words font-display text-[2.35rem] font-extrabold leading-[1.05] tracking-tight sm:text-5xl lg:text-6xl">{{ Setting::get('hero_title') }}</h1>
        </div>
        <img src="{{ Setting::photo('hero_photo') }}" alt="{{ Setting::get('hero_photo_alt') }}" fetchpriority="high"
            class="h-56 w-full bg-base-300 object-cover object-[50%_62%] sm:h-80 lg:h-[clamp(22rem,calc(100svh-24rem),38rem)]">
        @endif

        <div class="pointer-events-none relative z-20 mx-auto w-full max-w-screen-xl px-4 [&>*]:pointer-events-auto {{ ['map' => 'pb-8 lg:pb-9', 'sea' => '-mt-16 lg:-mt-24', 'photo' => '-mt-10 lg:-mt-16'][$style] }}">
            @if ($legs->isEmpty())
            <p data-hero-ticket class="rounded-3xl border-2 border-base-content bg-base-100 p-6 text-lg shadow-[6px_6px_0_0_oklch(var(--bc))] lg:p-8">
                No sailings are open for booking right now. <a href="{{ route('contact') }}" class="link font-semibold">Ask us about the next one</a>
            </p>
            @else
            <form data-hero-ticket action="{{ route('booking.search.show') }}" method="GET" aria-label="Start a booking"
                x-ref="form" @submit="send($event)" @pageshow.window="sending = false" @click.outside="open = ''" @keydown.escape="shut()"
                class="grid rounded-3xl border-2 border-base-content bg-base-100 shadow-[6px_6px_0_0_oklch(var(--bc))] lg:grid-cols-[1fr_1fr_1fr_auto]">
                @foreach ($fields as $field => [$label, $blank, $question])
                <div class="relative min-w-0 {{ $loop->first ? '' : 'border-t-2 border-dashed border-base-content/25 lg:border-l-2 lg:border-t-0' }}">
                    <input type="hidden" name="{{ ['from' => 'origin', 'to' => 'destination', 'day' => 'depart_date'][$field] }}" :value="{{ $field }}" :disabled="! {{ $field }}" disabled>
                    <button type="button" x-ref="{{ $field }}" @click="show('{{ $field }}')" aria-expanded="false" :aria-expanded="open === '{{ $field }}'" aria-controls="hero-{{ $field }}"
                        class="group flex w-full items-center gap-3 rounded-[1.35rem] px-5 py-2.5 text-left transition-colors duration-150 ease-out hover:bg-base-200 aria-expanded:bg-base-200 motion-reduce:transition-none lg:h-28 lg:px-7 {{ $ink }}">
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold text-base-content/70">{{ $label }}</span>
                            <span class="block truncate font-display text-2xl font-extrabold leading-tight tracking-tight text-base-content/60 lg:text-3xl" :class="{{ $field }} && '!text-base-content'"
                                x-text="{{ $field }} ? {{ $field === 'day' ? 'spell(day)' : "cities[$field]" }} : '{{ $blank }}'">{{ $blank }}</span>
                        </span>
                        <svg class="size-6 shrink-0 transition-transform duration-200 ease-out group-aria-expanded:rotate-180 motion-reduce:transition-none lg:group-aria-expanded:rotate-0 lg:rotate-180" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                    </button>

                    {{-- Phones: opens inside the ticket, under its field. Wide screens: opens upward over the map, so it is never below the fold --}}
                    <div id="hero-{{ $field }}" x-ref="{{ $field }}Panel" x-show="open === '{{ $field }}'" style="display: none"
                        class="scroll-mb-4 scroll-mt-20 px-3 pb-4 lg:absolute lg:bottom-full lg:mb-3 lg:max-h-[26rem] lg:w-[25rem] lg:overflow-y-auto lg:rounded-3xl lg:border-2 lg:border-base-content lg:bg-base-100 lg:p-4 lg:shadow-[6px_6px_0_0_oklch(var(--bc))] {{ $loop->last ? 'lg:right-0' : 'lg:left-0' }}">
                        <p class="px-2 pb-2 text-base-content/70 lg:font-display lg:text-lg lg:font-bold lg:text-base-content">{{ $question }}</p>
                        @if ($field === 'day')
                        <ul class="grid grid-cols-4 gap-2">
                            <template x-for="date in days()" :key="date">
                                <li>
                                    <button type="button" @click="pick('day', date)" :aria-pressed="date === day" :aria-label="spell(date, true)"
                                        class="flex h-[4.5rem] w-full flex-col items-center justify-center rounded-xl bg-base-200 leading-none shadow-[0_3px_0_oklch(var(--bc)/.2)] transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0.5 active:shadow-none aria-pressed:bg-primary aria-pressed:text-primary-content motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content">
                                        <span class="text-xs font-semibold" x-text="part(date, { weekday: 'short' })"></span>
                                        <span class="my-0.5 font-display text-2xl font-extrabold leading-none tabular-nums" x-text="Number(date.slice(8))"></span>
                                        <span class="text-xs" x-text="part(date, { month: 'short' })"></span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                        {{-- Without a day the search page opens its full calendar on this route --}}
                        <button type="button" @click="day = ''; $nextTick(() => $refs.form.submit())" class="mt-3 h-11 rounded-xl px-2 font-semibold underline decoration-base-content/30 decoration-2 underline-offset-4 hover:decoration-base-content {{ $ink }}">See more days</button>
                        @else
                        <ul class="max-h-80 space-y-1 overflow-y-auto overscroll-contain lg:max-h-none">
                            <template x-for="port in rows('{{ $field }}')" :key="port.name">
                                <li>
                                    <button type="button" @click="pick('{{ $field }}', port.name)" :disabled="! port.sails" :aria-pressed="port.name === {{ $field }}"
                                        class="flex min-h-14 w-full items-center justify-between gap-4 rounded-xl px-3 py-2 text-left transition duration-150 ease-out enabled:hover:bg-base-200 enabled:active:scale-[.98] disabled:cursor-not-allowed disabled:text-base-content/60 aria-pressed:!bg-primary aria-pressed:text-primary-content motion-reduce:transition-none {{ $ink }}">
                                        <span class="font-display text-xl font-bold leading-tight" x-text="cities[port.name]"></span>
                                        <span class="shrink-0 text-sm" x-text="port.sails ? port.name : port.off"></span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                        @endif
                    </div>

                    @if ($loop->first)
                    <button type="button" x-show="canSwap" style="display: none" @click="swap()" aria-label="Turn the trip around"
                        class="absolute bottom-0 right-14 z-10 grid size-11 translate-y-1/2 place-items-center rounded-full border-2 border-base-content bg-base-100 transition duration-150 ease-out hover:bg-base-content hover:text-base-100 active:scale-90 motion-reduce:transition-none lg:bottom-auto lg:right-0 lg:top-1/2 lg:-translate-y-1/2 lg:translate-x-1/2 {{ $ring }}">
                        <svg class="size-5 lg:rotate-90" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5 7.5 3m0 0L12 7.5M7.5 3v13.5m13.5 0L16.5 21m0 0L12 16.5m4.5 4.5V7.5" /></svg>
                    </button>
                    @endif
                </div>
                @endforeach

                {{-- The next ferry, straight from the timetable: a tap fills in the ticket --}}
                @if ($leaves)
                <button type="button" @click="take(@js([$next->departure_port, $next->arrival_port, $leaves->toDateString()]))"
                    class="order-last min-h-12 rounded-b-[1.35rem] border-t-2 border-dashed border-base-content/25 px-5 py-3 text-left transition-colors duration-150 ease-out hover:bg-base-200 motion-reduce:transition-none lg:col-span-4 lg:px-7 {{ $ink }}">
                    Next ferry: <span class="font-semibold">{{ $leaves->isToday() ? 'today' : ($leaves->isTomorrow() ? 'tomorrow' : $leaves->format('D, M j')) }} at {{ $leaves->format('g:i A') }}</span>, {{ $cities[$next->departure_port] }} to {{ $cities[$next->arrival_port] }}.
                    <span class="font-semibold text-primary underline underline-offset-4">Choose this one</span>
                </button>
                @endif

                {{-- The stub --}}
                <button type="submit" x-ref="go"
                    class="m-2 flex h-16 items-center justify-center gap-3 rounded-2xl bg-primary px-8 text-xl font-bold text-primary-content transition duration-150 ease-out hover:brightness-110 active:scale-[.97] motion-reduce:transition-none lg:h-auto focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-primary-content">
                    <span x-text="sending ? 'One moment…' : 'Find my ferry'">Find my ferry</span>
                </button>
            </form>
            @endif
        </div>

        @if ($style === 'photo' && Setting::get('hero_caption') !== '')
        {{-- The licence credit belongs to the photo that came with the site, not to one uploaded under Settings --}}
        <p class="mx-auto w-full max-w-screen-xl px-4 pt-6 text-sm text-base-content/60">Photo:
            @if (Setting::photo('hero_photo') === asset(Setting::field('hero_photo')['default'])) <a href="{{ route('credits') }}" class="underline underline-offset-4 hover:text-base-content {{ $ring }}">{{ Setting::get('hero_caption') }}</a> @else {{ Setting::get('hero_caption') }} @endif
        </p>
        @endif
    </section>

    {{-- "Sailing times" in the navbar lands here, on the board that follows --}}
    <div id="sailings" class="scroll-mt-16"></div>

    <script>
        // Runs while the page is parsed; Livewire starts Alpine afterwards
        document.addEventListener('alpine:init', () => {
            const { today, ports, legs } = JSON.parse(document.getElementById('hero-data').textContent);
            const cities = Object.fromEntries(ports.map((port) => [port.name, port.city]));

            Alpine.data('heroTicket', () => ({
                cities, from: '', to: '', day: '', open: '', sending: false,
                snag: null,   // the last port tapped on the map that cannot be reached: { port, text, via }

                init() {
                    // The map follows: from, to and snag in one go, once a choice is complete
                    this.$watch('[from, to, snag && snag.port].join("|")', () => this.$nextTick(() => this.$root.dispatchEvent(new CustomEvent('hero:change'))));
                },

                get canSwap() {
                    return !! legs[this.to]?.[this.from];
                },

                // Not named date: the day list has a loop variable of that name, which would hide it
                onDay(ahead) {
                    return new Date(Date.parse(today) + ahead * 864e5).toISOString().slice(0, 10);
                },

                days() {
                    return (legs[this.from]?.[this.to]?.days ?? []).map((ahead) => this.onDay(ahead));
                },

                // Ports you can choose first; the others stay listed, so nobody wonders where theirs went
                rows(field) {
                    return Object.keys(cities)
                        .filter((name) => field === 'from' || name !== this.from)
                        .map((name) => {
                            const via = field === 'to' && this.via(this.from, name);
                            return { name, sails: field === 'from' ? name in legs : name in (legs[this.from] ?? {}), off: field === 'from' ? 'No ferries yet' : via ? `Through ${cities[via]}` : 'No direct ferry' };
                        })
                        .sort((a, b) => b.sails - a.sails || cities[a.name].localeCompare(cities[b.name]));
                },

                part(date, parts) {
                    return new Date(`${date}T00:00Z`).toLocaleDateString('en-US', { timeZone: 'UTC', ...parts });
                },

                spell(date, full = false) {
                    if (full) return this.part(date, { weekday: 'long', month: 'long', day: 'numeric' });
                    const ahead = (new Date(date) - new Date(today)) / 864e5;
                    return ['Today', 'Tomorrow'][ahead] ?? this.part(date, { weekday: 'short', month: 'short', day: 'numeric' });
                },

                // The quickest port to change at when there is no direct ferry
                via(from, to) {
                    return Object.keys(legs[from] ?? {}).filter((stop) => legs[stop]?.[to])
                        .sort((a, b) => legs[from][a].minutes + legs[a][to].minutes - legs[from][b].minutes - legs[b][to].minutes)[0] ?? '';
                },

                /* What the map says */

                step() {
                    if (! Object.keys(legs).length) return 'No ferries are open for booking right now.';
                    return ! this.from ? 'Tap a port to start, then where you want to go.' : ! this.to ? 'Now tap where you want to go.' : 'Pick a day and find your ferry.';
                },

                when({ days, at }) {
                    return `${this.spell(this.onDay(days[0])).replace(/^T/, 't')}, ${at.replace(' ', '\u00a0')}`;
                },

                crossing(from = this.from, to = this.to) {
                    const leg = legs[from]?.[to];
                    if (! leg) return [];
                    const [h, m] = [Math.floor(leg.minutes / 60), leg.minutes % 60];
                    return [`${[h && `${h} h`, m && `${m} min`].filter(Boolean).join(' ')} crossing`, `Next ferry: ${this.when(leg)}`];
                },

                about(name, named) {
                    const title = named ? [cities[name]] : [];
                    if (this.from && ! this.to && this.from !== name) return [...title, ...(legs[this.from][name] ? this.crossing(this.from, name) : [`No direct ferry from ${cities[this.from]}`])];
                    const [to, leg] = Object.entries(legs[name] ?? {}).sort(([, a], [, b]) => a.days[0] - b.days[0] || Date.parse(`2000-01-01 ${a.at}`) - Date.parse(`2000-01-01 ${b.at}`))[0] ?? [];
                    return leg ? [...title, `Next ferry to ${cities[to]}`, this.when(leg)] : [...title, 'No ferries open for booking'];
                },

                // The first tap on the map is where you leave from, the second where you go, a third starts over
                tap(name) {
                    this.open = '';
                    this.snag = null;
                    if (name === this.from && ! this.to) {
                        this.from = '';
                    } else if (this.from && ! this.to) {
                        if (! legs[this.from][name]) return void (this.snag = { port: name, text: `No direct ferry from ${cities[this.from]} to ${cities[name]}`, via: this.via(this.from, name) });
                        this.to = name;
                        this.day = this.days()[0];
                    } else if (legs[name]) {
                        this.from = name;
                        this.to = this.day = '';
                    } else {
                        this.snag = { port: name, text: `No ferries leave ${cities[name]} yet`, via: '' };
                    }
                },

                // Each answer decides the next question, so an earlier blank is asked first
                show(field) {
                    if (field === this.open) return this.shut();
                    this.open = ! this.from ? 'from' : field === 'day' && ! this.to ? 'to' : field;
                    this.$nextTick(() => {
                        const panel = this.$refs[this.open + 'Panel'];
                        panel.style.display = ''; // x-show does this too, but in a later timer, and what is hidden takes no focus
                        (panel.querySelector('[aria-pressed="true"]') ?? panel.querySelector('button:enabled')).focus({ preventScroll: true });
                        panel.scrollIntoView({ block: 'nearest' });
                    });
                },

                shut() {
                    if (this.open) this.$refs[this.open].focus();
                    this.open = '';
                },

                pick(field, value) {
                    this.snag = null;
                    this[field] = value;
                    if (field === 'from') {
                        const reach = Object.keys(legs[value]);
                        if (! reach.includes(this.to)) this.to = reach.length === 1 ? reach[0] : '';
                    }
                    if (! this.days().includes(this.day)) this.day = '';

                    this.open = '';
                    const blank = ! this.to ? 'to' : ! this.day ? 'day' : '';
                    blank ? this.show(blank) : this.$nextTick(() => this.$refs.go.focus());
                },

                take([from, to, day]) {
                    Object.assign(this, { from, to, day, open: '', snag: null });
                    this.$refs.go.focus({ preventScroll: true });
                },

                swap() {
                    [this.from, this.to] = [this.to, this.from];
                    if (! this.days().includes(this.day)) this.day = this.days()[0];
                    this.open = '';
                },

                send(event) {
                    const blank = ['from', 'to', 'day'].find((field) => ! this[field]);
                    if (! blank) return (this.sending = true);
                    event.preventDefault();
                    if (this.open !== blank) this.show(blank);
                },
            }));
        });
    </script>
