    {{-- Fleet: pick a ship, the photo, the facts and the decks follow --}}
    @if ($ferries->isNotEmpty())
    <section class="border-y border-base-300 bg-base-200" x-data="{ ship: {{ $ferries->first()->id }}, inside: false }">
        <div class="mx-auto max-w-screen-xl px-4 py-16 lg:py-24">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <h2 class="font-display text-4xl font-extrabold leading-none tracking-tight lg:text-6xl [overflow-wrap:anywhere]">{{ \App\Models\Setting::get('fleet_title') }}</h2>
                <a href="{{ route('accommodation') }}" class="font-semibold underline decoration-base-300 decoration-2 underline-offset-8 hover:decoration-base-content">{{ $fleetSize > $ferries->count() ? "All $fleetSize ferries" : 'All ferries' }}</a>
            </div>

            <div class="mt-10 grid gap-8 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:gap-14">
                {{-- Photos stacked; the chosen ship fades in --}}
                <div class="relative aspect-[16/11] overflow-hidden rounded-3xl border border-base-300 bg-base-300 lg:aspect-auto lg:min-h-[32rem]">
                    @foreach ($ferries as $ferry)
                    <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="{{ $ferry->name }}" loading="lazy"
                        class="absolute inset-0 size-full object-cover" x-show="ship === {{ $ferry->id }}"
                        x-transition:enter="transition duration-500 ease-out motion-reduce:transition-none" x-transition:enter-start="scale-105 opacity-0"
                        x-transition:leave="transition duration-500 ease-out motion-reduce:transition-none" x-transition:leave-end="opacity-0"
                        @if (! $loop->first) x-cloak @endif>
                    @endforeach
                </div>

                <div class="flex flex-col">
                    {{-- The ship names are the switch --}}
                    <div role="tablist" aria-label="Vessels" aria-orientation="vertical" class="flex flex-col items-start" x-on:keydown.down.prevent="$focus.wrap().next()" x-on:keydown.up.prevent="$focus.wrap().previous()">
                        @foreach ($ferries as $ferry)
                        <button type="button" role="tab" id="fleet-tab-{{ $ferry->id }}" aria-controls="fleet-panel-{{ $ferry->id }}"
                            :aria-selected="ship === {{ $ferry->id }}" :tabindex="ship === {{ $ferry->id }} ? 0 : -1"
                            @click="ship = {{ $ferry->id }}" @focus="ship = {{ $ferry->id }}" @mouseenter="ship = {{ $ferry->id }}"
                            class="group flex items-center gap-4 py-1 text-left font-display text-4xl font-extrabold leading-tight tracking-tight transition duration-150 ease-out active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary sm:text-5xl"
                            :class="ship === {{ $ferry->id }} ? 'text-base-content' : 'text-base-content/50 hover:text-base-content/70'">
                            <span class="h-9 w-1.5 origin-bottom rounded-full bg-primary transition-transform duration-200 ease-out" :class="ship === {{ $ferry->id }} ? 'scale-y-100' : 'scale-y-0'" aria-hidden="true"></span>
                            {{ $ferry->name }}
                        </button>
                        @endforeach
                    </div>

                    @foreach ($ferries as $ferry)
                    @php
                        $legs = $routes[$ferry->id] ?? collect();
                        $leg = $legs->first();
                        $bothWays = $leg && $legs->contains(fn ($l) => $l->from === $leg->to && $l->to === $leg->from);
                    @endphp
                    <div role="tabpanel" id="fleet-panel-{{ $ferry->id }}" aria-labelledby="fleet-tab-{{ $ferry->id }}" class="mt-8 flex flex-1 flex-col"
                        x-show="ship === {{ $ferry->id }}" @if (! $loop->first) x-cloak @endif>
                        @if ($ferry->description)
                        <p class="text-lg text-base-content/70">{{ $ferry->description }}</p>
                        @endif

                        <dl class="mt-6 divide-y divide-base-300 border-y border-base-300">
                            <div class="flex items-baseline justify-between gap-6 py-3">
                                <dt class="text-base-content/60">Carries</dt>
                                <dd class="font-semibold">{{ $ferry->capacity }} passengers</dd>
                            </div>
                            @if ($leg)
                            <div class="flex items-baseline justify-between gap-6 py-3">
                                <dt class="text-base-content/60">Sails</dt>
                                <dd class="text-right font-semibold">{{ $leg->from }} {{ $bothWays ? 'and' : 'to' }} {{ $leg->to }}{{ $bothWays ? ', both ways' : '' }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-6 py-3">
                                <dt class="text-base-content/60">Crossing</dt>
                                <dd class="font-semibold">{{ $leg->crossing }}</dd>
                            </div>
                            @endif
                            @foreach ($ferry->fares as $fare)
                            <div class="flex items-baseline justify-between gap-6 py-3">
                                <dt class="text-base-content/60">{{ $fare->type }}, {{ $fare->seats }} seats</dt>
                                <dd class="font-semibold tabular-nums">₱ {{ number_format($fare->price, 2) }}</dd>
                            </div>
                            @endforeach
                        </dl>

                        <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-3">
                            @if ($ferry->fares->isNotEmpty())
                            <button type="button" @click="inside = ! inside" :aria-expanded="inside" aria-controls="fleet-inside"
                                class="flex h-12 items-center gap-2 rounded-xl bg-base-content px-5 font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                                <span x-text="inside ? 'Close the deck plan' : 'Look inside'">Look inside</span>
                                <svg class="size-5 transition-transform duration-200" :class="inside && 'rotate-180'" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                            </button>
                            @endif
                            <a href="{{ route('accommodation', ['ship' => $ferry->id]) }}" class="font-semibold underline decoration-base-300 decoration-2 underline-offset-8 hover:decoration-base-content">More about {{ $ferry->name }}</a>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- The chosen ship's decks, drawn in 3D --}}
            <div id="fleet-inside" x-show="inside" x-collapse x-cloak>
                <div class="mt-10 rounded-3xl border border-base-300 bg-base-100 p-4 sm:p-8">
                    @foreach ($ferries as $ferry)
                    @if ($ferry->fares->isNotEmpty())
                    <div x-show="ship === {{ $ferry->id }}" @if (! $loop->first) x-cloak @endif>
                        @include('accommodation.partials.decks', ['ferry' => $ferry])
                    </div>
                    @endif
                    @endforeach
                </div>
            </div>
        </div>
    </section>
    @endif
