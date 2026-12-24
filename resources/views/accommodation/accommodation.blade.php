@include('partials.header')

@include('components.navigation')

@php
    $slug = fn ($ferry) => Str::slug($ferry->name) ?: 'vessel-' . $ferry->id;
    // What a class name tells us for certain, and nothing more
    $about = fn ($type) => match (true) {
        Str::contains(Str::lower($type), 'air') => 'Air-conditioned seating.',
        Str::contains(Str::lower($type), 'econ') => 'The lowest fare, in seating without air conditioning.',
        default => '',
    };
    $ferryIcon = '<svg class="size-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2.5 15h19l-2.3 4.3a1.5 1.5 0 0 1-1.3.7H6.1a1.5 1.5 0 0 1-1.3-.7L2.5 15Z" /><path d="M6 10h12a1 1 0 0 1 1 1v2.5H5V11a1 1 0 0 1 1-1Z" /><path d="M9 6h5.5a1 1 0 0 1 1 1v1.5H8V7a1 1 0 0 1 1-1Z" /><path d="M11 2.5h2V5h-2z" /></svg>';
    $ink = 'flex h-12 items-center gap-2 rounded-xl bg-base-content px-5 font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp

<main class="flex-1 bg-base-200"
    x-data="{
        ship: @js($ferries->isNotEmpty() ? $slug($ferries->first()) : ''),
        ships: @js($ferries->map($slug)->values()),
        pax: 1,
        peso: (n) => '₱ ' + n.toLocaleString('en-PH', { minimumFractionDigits: 2 }),
        board(s, remember = true) { if (! this.ships.includes(s)) return; this.ship = s; if (remember) history.replaceState(null, '', '#' + s) },
    }"
    x-init="board(location.hash.slice(1), false)" @hashchange.window="board(location.hash.slice(1), false)">
    <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-20">
        <h1 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">Vessels</h1>
        <p class="mt-4 max-w-2xl text-lg text-base-content/70">Choose a ship to see where it sails, what each class costs and how the decks are laid out.</p>

        @if ($ferries->isEmpty())
        <p class="mt-10 border-y border-base-300 py-10 text-base-content/70">No vessels have been published yet.</p>
        @else

        {{-- Ship selector --}}
        <div role="tablist" aria-label="Vessels" class="-mx-4 mt-10 flex gap-4 overflow-x-auto px-4 pb-3 pt-1"
            x-on:keydown.right.prevent="$focus.wrap().next()" x-on:keydown.left.prevent="$focus.wrap().previous()">
            @foreach ($ferries as $ferry)
            @php $leg = ($routes[$ferry->id] ?? collect())->first(); @endphp
            <button type="button" role="tab" id="tab-{{ $slug($ferry) }}" aria-controls="{{ $slug($ferry) }}"
                :aria-selected="ship === '{{ $slug($ferry) }}'" :tabindex="ship === '{{ $slug($ferry) }}' ? 0 : -1"
                @click="board('{{ $slug($ferry) }}')" @focus="board('{{ $slug($ferry) }}')"
                class="flex min-w-[15rem] flex-1 items-center gap-4 rounded-2xl border-2 bg-base-100 p-3 text-left transition duration-150 ease-out active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                :class="ship === '{{ $slug($ferry) }}' ? 'border-base-content -translate-y-1 [box-shadow:5px_5px_0_0_oklch(var(--bc))]' : 'border-base-300 hover:border-base-content/50'">
                <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="" class="size-16 shrink-0 rounded-xl object-cover">
                <span class="min-w-0">
                    <span class="block truncate font-display text-2xl font-extrabold leading-tight">{{ $ferry->name }}</span>
                    @if ($leg)
                    <span class="block truncate text-sm text-base-content/60">{{ $leg->from }} and {{ $leg->to }}</span>
                    @endif
                </span>
            </button>
            @endforeach
        </div>

        @foreach ($ferries as $ferry)
        @php
            $legs = $routes[$ferry->id] ?? collect();
            $sailing = $nextSailings[$ferry->id] ?? null;
            $departs = $sailing ? \App\Livewire\NextSailings::at($sailing->departure_date, $sailing->departure_time) : null;
        @endphp
        <article id="{{ $slug($ferry) }}" role="tabpanel" aria-labelledby="tab-{{ $slug($ferry) }}" class="mt-8 scroll-mt-24"
            x-show="ship === '{{ $slug($ferry) }}'" @if (! $loop->first) x-cloak @endif
            x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-3 opacity-0">

            {{-- The ship --}}
            <div class="grid gap-8 lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)] lg:gap-14">
                <figure>
                    <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="{{ $ferry->name }}" class="aspect-[16/10] w-full rounded-3xl border border-base-300 object-cover">
                    <figcaption class="mt-2 text-sm text-base-content/60">The photo shows a ferry of this kind. <a href="{{ route('credits') }}" class="link">Photo credits</a></figcaption>
                </figure>

                <div class="flex flex-col">
                    <h2 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-6xl">{{ $ferry->name }}</h2>
                    @if ($ferry->description)
                    <p class="mt-4 text-lg text-base-content/70">{{ $ferry->description }}</p>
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
            <section class="mt-14" aria-labelledby="{{ $slug($ferry) }}-routes">
                <h3 id="{{ $slug($ferry) }}-routes" class="font-display text-3xl font-extrabold tracking-tight">Routes and times</h3>
                <ul class="mt-5 divide-y divide-base-300 border-y border-base-300">
                    @foreach ($legs as $leg)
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
            </section>
            @endif

            {{-- Classes and fares, with a party-size stepper that totals the fare --}}
            <section class="mt-14" aria-labelledby="{{ $slug($ferry) }}-classes">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <h3 id="{{ $slug($ferry) }}-classes" class="font-display text-3xl font-extrabold tracking-tight">Classes and fares</h3>
                    @if ($ferry->fares->isNotEmpty())
                    <div class="flex items-center gap-3">
                        <span class="text-base-content/70" id="{{ $slug($ferry) }}-pax">Passengers</span>
                        <div class="flex items-center gap-1 rounded-full border border-base-300 bg-base-100 p-1" role="group" aria-labelledby="{{ $slug($ferry) }}-pax">
                            <button type="button" @click="pax = Math.max(1, pax - 1)" :disabled="pax === 1" aria-label="One passenger fewer"
                                class="flex size-10 items-center justify-center rounded-full text-xl font-semibold transition duration-150 ease-out hover:bg-base-200 active:scale-90 disabled:opacity-30">&minus;</button>
                            <span class="w-8 text-center font-display text-xl font-bold tabular-nums" x-text="pax" aria-live="polite">1</span>
                            <button type="button" @click="pax = Math.min(20, pax + 1)" :disabled="pax === 20" aria-label="One passenger more"
                                class="flex size-10 items-center justify-center rounded-full text-xl font-semibold transition duration-150 ease-out hover:bg-base-200 active:scale-90 disabled:opacity-30">+</button>
                        </div>
                    </div>
                    @endif
                </div>

                <div class="mt-5 grid gap-5 md:grid-cols-2">
                    @forelse ($ferry->fares->sortByDesc('price') as $fare)
                    <div class="rounded-3xl border border-base-300 bg-base-100 p-6 sm:p-8">
                        <div class="flex items-baseline justify-between gap-4">
                            <h4 class="font-display text-3xl font-extrabold tracking-tight">{{ $fare->type }}</h4>
                            <p class="text-base-content/70">{{ $fare->seats }} seats</p>
                        </div>
                        <p class="mt-2 text-base-content/70">{{ $about($fare->type) }} Every ticket has its own numbered seat, chosen on the deck plan after paying.</p>
                        <div class="mt-6 flex items-end justify-between gap-4 border-t border-dashed border-base-300 pt-5">
                            <p>
                                <span class="block text-sm text-base-content/60">Each</span>
                                <span class="block font-semibold tabular-nums">₱ {{ number_format($fare->price, 2) }}</span>
                            </p>
                            <p class="text-right">
                                <span class="block text-sm text-base-content/60">For <span x-text="pax">1</span> <span x-text="pax === 1 ? 'passenger' : 'passengers'">passenger</span></span>
                                <span class="block font-display text-4xl font-extrabold leading-none tabular-nums" x-text="peso({{ (float) $fare->price }} * pax)">₱ {{ number_format($fare->price, 2) }}</span>
                            </p>
                        </div>
                    </div>
                    @empty
                    <p class="border-y border-base-300 py-8 text-base-content/70 md:col-span-2">No classes have been set for this vessel yet.</p>
                    @endforelse
                </div>
                @if ($ferry->fares->isNotEmpty())
                <p class="mt-3 text-sm text-base-content/60">Fares only. Discounts and any payment fee are worked out at checkout.</p>
                @endif
            </section>

            {{-- The decks, in 3D --}}
            @if ($ferry->fares->isNotEmpty())
            <section class="mt-14" aria-labelledby="{{ $slug($ferry) }}-decks">
                <h3 id="{{ $slug($ferry) }}-decks" class="font-display text-3xl font-extrabold tracking-tight">Walk the decks</h3>
                <p class="mt-2 max-w-2xl text-base-content/70">One deck per class. Use Deck up and Deck down, the arrow keys, or click a deck to bring it to the front.</p>
                <div class="mt-5 rounded-3xl border border-base-300 bg-base-100 p-4 sm:p-8">
                    @include('accommodation.partials.decks', ['ferry' => $ferry])
                </div>
            </section>
            @endif
        </article>
        @endforeach
        @endif
    </div>
</main>

@include('partials.footer')
