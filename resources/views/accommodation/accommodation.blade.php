@include('partials.header')

@include('components.navigation')

@php
    $many = $ferries->count() > 8;
    $most = \App\Models\Setting::get('max_passengers');
    $ferryIcon = '<svg class="size-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2.5 15h19l-2.3 4.3a1.5 1.5 0 0 1-1.3.7H6.1a1.5 1.5 0 0 1-1.3-.7L2.5 15Z" /><path d="M6 10h12a1 1 0 0 1 1 1v2.5H5V11a1 1 0 0 1 1-1Z" /><path d="M9 6h5.5a1 1 0 0 1 1 1v1.5H8V7a1 1 0 0 1 1-1Z" /><path d="M11 2.5h2V5h-2z" /></svg>';
    $ink = 'flex h-12 items-center gap-2 rounded-xl bg-base-content px-5 font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp

<main class="flex-1 bg-base-200"
    x-data="{
        pax: 1,
        peso: (n) => '₱ ' + n.toLocaleString('en-PH', { minimumFractionDigits: 2 }),
    }">
    <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-20">
        <h1 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">Our ferries</h1>
        <p class="mt-4 max-w-2xl text-lg text-base-content/70">Choose a ferry to see where it sails, what each class costs and how the decks are laid out.</p>

        @if (! $ferry)
        <p class="mt-10 border-y border-base-300 py-10 text-base-content/70">No ferries have been published yet.</p>
        @else

        {{-- Ship picker. A long list gets a search and scrolls in its own box, so the ship itself stays near the top --}}
        <nav class="mt-10" aria-label="Choose a ferry"
            x-data="{ q: '', names: @js($ferries->map(fn ($f) => Str::lower($f->name))->values()), fits(name) { return name.includes(this.q.trim().toLowerCase()) } }">
            @if ($many)
            <label class="mb-4 flex h-12 max-w-md items-center gap-3 rounded-xl border-2 border-base-300 bg-base-100 px-4 transition-colors duration-150 focus-within:border-base-content hover:border-base-content/50">
                <svg class="size-5 shrink-0 text-base-content/60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" d="m20 20-4.5-4.5M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                <input type="search" x-model="q" placeholder="Search {{ $ferries->count() }} ferries" aria-label="Search ferries by name" class="h-full w-full min-w-0 border-0 bg-transparent p-0 text-base outline-none placeholder:text-base-content/60 focus:ring-0">
            </label>
            @endif

            <ul class="-mx-4 grid gap-4 px-4 pb-3 pt-1 sm:grid-cols-2 lg:grid-cols-4 {{ $many ? 'relative max-h-[23rem] overflow-y-auto overscroll-contain' : '' }}"
                @if ($many) x-init="const on = $el.querySelector('[aria-current]'); $el.scrollTop = on.offsetTop - 16" @endif>
                @foreach ($ferries as $ship)
                @php
                    $leg = ($routes[$ship->id] ?? collect())->first();
                    $on = $ship->id === $ferry->id;
                @endphp
                <li class="min-w-0" x-show="fits(@js(Str::lower($ship->name)))">
                    <a href="{{ route('accommodation', ['ship' => $ship->id]) }}" @if ($on) aria-current="true" @endif
                        class="flex items-center gap-4 rounded-2xl border-2 bg-base-100 p-3 transition duration-150 ease-out active:translate-y-0 active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transition-none {{ $on ? 'border-base-content [box-shadow:5px_5px_0_0_oklch(var(--bc))]' : 'border-base-300 hover:-translate-y-0.5 hover:border-base-content/50' }}">
                        <img src="{{ asset('ferries/' . ($ship->image ?: 'default.png')) }}" alt="" class="size-16 shrink-0 rounded-xl object-cover" loading="lazy">
                        <span class="min-w-0">
                            <span class="block truncate font-display text-2xl font-extrabold leading-tight">{{ $ship->name }}</span>
                            @if ($leg)
                            <span class="block truncate text-sm text-base-content/60">{{ $leg->from }} and {{ $leg->to }}</span>
                            @endif
                        </span>
                    </a>
                </li>
                @endforeach
            </ul>
            @if ($many)
            <p x-cloak x-show="! names.some((name) => fits(name))" class="py-6 text-base-content/70" role="status">No ferry by that name. Check the spelling or clear the search.</p>
            @endif
        </nav>

        @php
            $legs = $routes[$ferry->id] ?? collect();
            $departs = $sailing?->departsAt();
            $cheapest = $ferry->fares->count() > 1 ? $ferry->fares->min('price') : null;
            $carries = \App\Services\CargoSpace::says($ferry);
            $example = \App\Services\CargoSpace::example($ferry);
        @endphp
        <article class="mt-8">

            {{-- The ship --}}
            <div class="grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)] lg:gap-14">
                <figure>
                    <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="{{ $ferry->name }}" class="aspect-[16/10] w-full rounded-3xl border border-base-300 object-cover">
                    <figcaption class="mt-2 text-sm text-base-content/60">The photo shows a ferry of this kind. <a href="{{ route('credits') }}" class="link">Photo credits</a></figcaption>
                </figure>

                <div class="flex flex-col">
                    <h2 class="font-display text-5xl font-extrabold leading-none tracking-tight [overflow-wrap:anywhere] lg:text-6xl">{{ $ferry->name }}</h2>
                    @if ($ferry->description)
                    <p class="mt-4 text-lg text-base-content/70 [overflow-wrap:anywhere]">{{ $ferry->description }}</p>
                    @endif

                    <dl class="mt-6 grid grid-cols-2 border-t border-base-300">
                        <div class="border-b border-r border-base-300 py-4 pr-4">
                            <dt class="text-sm text-base-content/60">Carries</dt>
                            <dd class="font-display text-3xl font-extrabold leading-tight tabular-nums">{{ $ferry->capacity }} <span class="text-base font-semibold">passengers</span></dd>
                        </div>
                        <div class="border-b border-base-300 py-4 pl-4">
                            <dt class="text-sm text-base-content/60">Fares from</dt>
                            <dd class="font-display text-3xl font-extrabold leading-tight tabular-nums">{{ $ferry->fares->isNotEmpty() ? '₱ ' . number_format($ferry->fares->min('price'), 2) : 'Not set' }}</dd>
                        </div>
                        @if ($legs->isNotEmpty())
                        <div class="border-b border-r border-base-300 py-4 pr-4">
                            <dt class="text-sm text-base-content/60">Crossing</dt>
                            <dd class="font-display text-3xl font-extrabold leading-tight">{{ $legs->first()->crossing }}</dd>
                        </div>
                        <div class="border-b border-base-300 py-4 pl-4">
                            <dt class="text-sm text-base-content/60">Classes</dt>
                            <dd class="pt-1.5 font-display text-xl font-extrabold leading-tight">{{ $ferry->fares->sortBy('price')->pluck('type')->join(', ', ' and ') ?: 'Not set' }}</dd>
                        </div>
                        @endif
                        @foreach ($carries as [$what, $limit])
                        <div class="col-span-2 flex items-baseline justify-between gap-6 border-b border-base-300 py-3">
                            <dt class="text-sm text-base-content/60">{{ $what }}</dt>
                            <dd class="text-right font-semibold">{{ $limit }}@if ($loop->first && $example)<span class="block text-sm font-normal text-base-content/60">{{ $example }}</span>@endif</dd>
                        </div>
                        @endforeach
                    </dl>

                    @if ($departs)
                    <div class="mt-auto flex flex-wrap items-center justify-between gap-4 pt-6">
                        <p>
                            <span class="block text-sm text-base-content/60">Next sailing</span>
                            <span class="block font-semibold">{{ $departs->format('D, M j') }} at {{ $departs->format('g:i A') }}, {{ trim(Str::replaceLast('Port', '', $sailing->departure_port)) }} to {{ trim(Str::replaceLast('Port', '', $sailing->arrival_port)) }}</span>
                        </p>
                        <a href="{{ route('booking.search.show') }}" class="{{ $ink }}">Book a trip</a>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Routes and times: read from the timetable --}}
            @if ($legs->isNotEmpty())
            <section class="mt-14" aria-labelledby="vessel-routes">
                <h3 id="vessel-routes" class="font-display text-3xl font-extrabold tracking-tight">Routes and times</h3>
                <ul class="mt-5 divide-y divide-base-300 border-y border-base-300">
                    @foreach ($legs->take(8) as $leg)
                    <li class="group grid grid-cols-2 items-center gap-x-6 gap-y-2 py-5 sm:grid-cols-[minmax(0,1fr)_minmax(8rem,1.4fr)_minmax(0,1fr)]">
                        <p>
                            <span class="block font-display text-2xl font-extrabold leading-tight tabular-nums">{{ $leg->departs }}</span>
                            <span class="block text-base-content/70">{{ $leg->from }}</span>
                        </p>
                        <p class="text-right sm:order-3">
                            <span class="block font-display text-2xl font-extrabold leading-tight tabular-nums">{{ $leg->arrives }}</span>
                            <span class="block text-base-content/70">{{ $leg->to }}</span>
                        </p>
                        {{-- Point at the row and the ferry makes the crossing --}}
                        <div class="col-span-2 sm:order-2 sm:col-span-1">
                            <div class="relative h-6" aria-hidden="true">
                                <span class="absolute inset-x-1 top-1/2 border-t-2 border-dotted border-base-content/30"></span>
                                <span class="absolute left-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full bg-base-content"></span>
                                <span class="absolute right-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full border-2 border-base-content bg-base-200"></span>
                                <span class="absolute left-4 top-0 bg-base-200 text-primary transition-[left] duration-[1600ms] ease-in-out group-hover:left-[calc(100%-2.5rem)] motion-reduce:transition-none">{!! $ferryIcon !!}</span>
                            </div>
                            <p class="mt-1 text-center text-sm text-base-content/60">{{ $leg->crossing }}</p>
                        </div>
                    </li>
                    @endforeach
                </ul>
                @if ($legs->count() > 8)
                <p class="mt-3 text-base-content/70">And {{ $legs->count() - 8 }} more. <a href="{{ route('booking.search.show') }}" class="link">Search by date</a> to see every sailing.</p>
                @endif
            </section>
            @endif

            {{-- Classes and fares, with a party-size stepper that totals the fare --}}
            <section class="mt-14" aria-labelledby="vessel-classes">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <h3 id="vessel-classes" class="font-display text-3xl font-extrabold tracking-tight">Classes and fares</h3>
                    @if ($ferry->fares->isNotEmpty())
                    <div class="flex items-center gap-3">
                        <span class="text-base-content/70" id="vessel-pax">Passengers</span>
                        <div class="flex items-center gap-1 rounded-full border border-base-300 bg-base-100 p-1" role="group" aria-labelledby="vessel-pax">
                            <button type="button" @click="pax = Math.max(1, pax - 1)" :disabled="pax === 1" aria-label="One passenger fewer"
                                class="flex size-10 items-center justify-center rounded-full text-xl font-semibold transition duration-150 ease-out hover:bg-base-200 active:scale-90 disabled:opacity-30">&minus;</button>
                            <span class="w-8 text-center font-display text-xl font-bold tabular-nums" x-text="pax" aria-live="polite">1</span>
                            <button type="button" @click="pax = Math.min({{ $most }}, pax + 1)" :disabled="pax === {{ $most }}" aria-label="One passenger more"
                                class="flex size-10 items-center justify-center rounded-full text-xl font-semibold transition duration-150 ease-out hover:bg-base-200 active:scale-90 disabled:opacity-30">+</button>
                        </div>
                    </div>
                    @endif
                </div>

                <div class="mt-5 grid grid-cols-[minmax(0,1fr)] gap-5 md:grid-cols-2">
                    @forelse ($ferry->fares->sortByDesc('price') as $fare)
                    <div class="rounded-3xl border border-base-300 bg-base-100 p-6 sm:p-8">
                        <div class="flex items-baseline justify-between gap-4">
                            <h4 class="min-w-0 font-display text-3xl font-extrabold tracking-tight [overflow-wrap:anywhere]">{{ $fare->type }}</h4>
                            <p class="shrink-0 text-base-content/70">{{ $fare->seats }} {{ Str::plural('seat', $fare->seats) }}</p>
                        </div>
                        <p class="mt-2 text-base-content/70">{{ $fare->price === $cheapest ? 'The lowest fare on this ferry.' : '' }} Every ticket has its own numbered seat, chosen on the deck plan after paying.</p>
                        <div class="mt-6 flex items-end justify-between gap-4 border-t border-dashed border-base-300 pt-5">
                            <p>
                                <span class="block text-sm text-base-content/60">Each</span>
                                <span class="block font-semibold tabular-nums">₱ {{ number_format($fare->price, 2) }}</span>
                            </p>
                            <p class="text-right">
                                <span class="block text-sm text-base-content/60">For <span x-text="pax">1</span> <span x-text="pax === 1 ? 'passenger' : 'passengers'">passenger</span></span>
                                <span class="block font-display text-3xl font-extrabold leading-none tabular-nums sm:text-4xl" x-text="peso({{ (float) $fare->price }} * pax)">₱ {{ number_format($fare->price, 2) }}</span>
                            </p>
                        </div>
                    </div>
                    @empty
                    <p class="border-y border-base-300 py-8 text-base-content/70 md:col-span-2">No classes have been set for this ferry yet.</p>
                    @endforelse
                </div>
                @if ($ferry->fares->isNotEmpty())
                <p class="mt-3 text-sm text-base-content/60">Regular fares. Paying online adds a service charge, shown before you pay. Paying at the port counter adds none.</p>
                @endif
            </section>

            {{-- The decks, in 3D --}}
            @if ($ferry->fares->isNotEmpty())
            <section class="mt-14" aria-labelledby="vessel-decks">
                <h3 id="vessel-decks" class="font-display text-3xl font-extrabold tracking-tight">Walk the decks</h3>
                <p class="mt-2 max-w-2xl text-base-content/70">Use Deck up and Deck down, the arrow keys, or click a deck to bring it to the front.</p>
                <div class="mt-5 rounded-3xl border border-base-300 bg-base-100 p-4 sm:p-8">
                    @include('accommodation.partials.decks', ['ferry' => $ferry])
                </div>
            </section>
            @endif
        </article>
        @endif
    </div>
</main>

@include('partials.footer')
