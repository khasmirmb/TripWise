@php
    // The illustrations are drawn from the real next sailing, so the names, times and fares in them are true
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));
    $demoFrom = $place($next?->departure_port ?? ($ports[0]->name ?? ''));
    $demoTo = $place($next?->arrival_port ?? ($ports[1]->name ?? ''));
    $demoAt = $next ? \App\Livewire\NextSailings::at($next->departure_date, $next->departure_time) : null;
    $demoFares = ($next?->ferries->fares ?? collect())->sortBy('price')->values();

    // Only the ways to pay that are switched on under Settings
    $online = collect(['gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'card'])->only(\App\Services\PaymentGateway::methods())->join(', ', ' or ');
    $ways = array_filter([
        'online' => $online ? ['Pay online', $online] : null,
        'counter' => \App\Services\PaymentGateway::counterOn() ? ['Pay at the port', 'At the counter, within ' . \App\Models\Booking::inWords(\App\Models\Booking::counterHoldMinutes())] : null,
    ]);
    $steps = [
        ['Search your trip', 'Choose one way or round trip, your ports, travel dates and how many passengers.'],
        ['Choose a sailing', 'Compare the departures on your date and pick a class.'],
        ['Add passengers and pay', 'Enter contact and passenger details, then pay ' . implode(' or ', array_intersect_key(['online' => 'online', 'counter' => 'over the counter'], $ways)) . '.'],
        ['Pick seats and get your e-ticket', 'Once paid, choose your seats on the deck plan and download the ticket to show at boarding.'],
    ];
    $most = \App\Models\Setting::get('max_passengers');
    $option = 'min-w-0 flex-1 rounded-xl border-2 px-3 py-3 text-left sm:px-4 transition duration-150 ease-out active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp

    {{-- How booking works: a real sequence, so it is numbered. Each step has a small working model of its screen --}}
    <section x-data="{
            step: 0, pax: 1, fare: 0, pay: @js(array_key_first($ways) ?? ''), seat: null,
            fares: @js($demoFares->map(fn ($f) => ['type' => $f->type, 'price' => (float) $f->price])),
            peso: (n) => '₱ ' + n.toLocaleString('en-PH', { minimumFractionDigits: 2 }),
            get total() { return this.fares.length ? this.peso(this.fares[this.fare].price * this.pax) : '' },
        }">
        {{-- Phones get heading, stage, then the list, so the stage is on screen while you step through it --}}
        <div class="mx-auto grid max-w-screen-xl grid-cols-[minmax(0,1fr)] gap-x-16 gap-y-8 px-4 py-16 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] lg:grid-rows-[auto_1fr] lg:py-24">
            <div class="lg:col-start-1 lg:row-start-1">
                <h2 class="font-display text-4xl font-extrabold leading-none tracking-tight lg:text-6xl [overflow-wrap:anywhere]">{{ \App\Models\Setting::get('steps_title') }}</h2>
                <p class="mt-4 text-lg text-base-content/70">Four steps. Try each one here before you start.</p>
            </div>

            {{-- The stage --}}
            <div class="flex min-h-[26rem] flex-col rounded-3xl border border-base-300 bg-base-200 p-5 sm:p-8 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:h-[32rem]">
                <div class="flex flex-1 items-center justify-center">

                    {{-- 1. Search --}}
                    <div class="w-full max-w-lg" x-show="step === 0" x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-3 opacity-0">
                        <div class="rounded-2xl border border-base-300 bg-base-100 p-5 [box-shadow:6px_6px_0_0_oklch(var(--b3))] sm:p-6">
                            <div class="grid grid-cols-2 gap-3">
                                <div class="rounded-xl border border-base-300 px-4 py-3">
                                    <p class="text-sm text-base-content/60">From</p>
                                    <p class="truncate font-display text-xl font-bold">{{ $demoFrom }}</p>
                                </div>
                                <div class="rounded-xl border border-base-300 px-4 py-3">
                                    <p class="text-sm text-base-content/60">To</p>
                                    <p class="truncate font-display text-xl font-bold">{{ $demoTo }}</p>
                                </div>
                            </div>
                            <div class="mt-3 flex items-stretch gap-3">
                                @if ($demoAt)
                                <div class="w-20 shrink-0 overflow-hidden rounded-xl border border-base-300 text-center">
                                    <p class="bg-base-content py-0.5 text-sm font-semibold text-base-100">{{ $demoAt->format('M') }}</p>
                                    <p class="font-display text-3xl font-extrabold leading-tight">{{ $demoAt->format('j') }}</p>
                                    <p class="pb-1 text-sm text-base-content/60">{{ $demoAt->format('D') }}</p>
                                </div>
                                @endif
                                <div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-xl border border-base-300 px-3 py-3 sm:px-4">
                                    <p class="text-sm text-base-content/60">Passengers</p>
                                    <div class="flex items-center gap-1">
                                        <button type="button" @click="pax = Math.max(1, pax - 1)" :disabled="pax === 1" aria-label="One passenger fewer"
                                            class="flex size-10 items-center justify-center rounded-full border border-base-300 text-xl font-semibold transition duration-150 ease-out hover:border-base-content active:scale-90 disabled:opacity-30">&minus;</button>
                                        <span class="w-9 text-center font-display text-2xl font-bold tabular-nums" x-text="pax" aria-live="polite">1</span>
                                        <button type="button" @click="pax = Math.min({{ $most }}, pax + 1)" :disabled="pax === {{ $most }}" aria-label="One passenger more"
                                            class="flex size-10 items-center justify-center rounded-full border border-base-300 text-xl font-semibold transition duration-150 ease-out hover:border-base-content active:scale-90 disabled:opacity-30">+</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 2. Sailing and class --}}
                    <div class="w-full max-w-lg" x-show="step === 1" x-cloak x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-3 opacity-0">
                        <div class="rounded-2xl border border-base-300 bg-base-100 p-5 [box-shadow:6px_6px_0_0_oklch(var(--b3))] sm:p-6">
                            @if ($demoAt)
                            <div class="flex items-end justify-between gap-4">
                                <p class="font-display text-4xl font-extrabold leading-none tabular-nums">{{ $demoAt->format('g:i') }} <span class="text-lg">{{ $demoAt->format('A') }}</span></p>
                                <p class="text-right text-sm text-base-content/70">{{ $demoFrom }} to {{ $demoTo }}<br>{{ $next->ferries->name }}</p>
                            </div>
                            @endif
                            <div class="mt-4 flex gap-3" role="radiogroup" aria-label="Class">
                                @forelse ($demoFares as $i => $fare)
                                <button type="button" role="radio" :aria-checked="fare === {{ $i }}" @click="fare = {{ $i }}" class="{{ $option }}"
                                    :class="fare === {{ $i }} ? 'border-primary bg-primary/10' : 'border-base-300 hover:border-base-content/40'">
                                    <span class="block font-semibold">{{ $fare->type }}</span>
                                    <span class="block whitespace-nowrap font-display text-lg font-bold tabular-nums sm:text-xl">₱ {{ number_format($fare->price, 2) }}</span>
                                </button>
                                @empty
                                <p class="text-base-content/70">Each sailing lists its classes and fares.</p>
                                @endforelse
                            </div>
                            @if ($demoFares->isNotEmpty())
                            <p class="mt-4 flex items-baseline justify-between gap-4 border-t border-dashed border-base-300 pt-4">
                                <span class="text-base-content/70"><span x-text="pax">1</span> <span x-text="pax === 1 ? 'passenger' : 'passengers'">passenger</span>, <span x-text="fares[fare].type">{{ $demoFares[0]->type }}</span></span>
                                <span class="whitespace-nowrap font-display text-2xl font-extrabold tabular-nums" x-text="total">₱ {{ number_format($demoFares[0]->price, 2) }}</span>
                            </p>
                            @endif
                        </div>
                    </div>

                    {{-- 3. Passengers and payment --}}
                    <div class="w-full max-w-lg" x-show="step === 2" x-cloak x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-3 opacity-0">
                        <div class="rounded-2xl border border-base-300 bg-base-100 p-5 [box-shadow:6px_6px_0_0_oklch(var(--b3))] sm:p-6">
                            <template x-for="n in Math.min(pax, 3)" :key="n">
                                <div class="mb-3 flex items-center gap-3 rounded-xl border border-base-300 px-4 py-3">
                                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-base-200 text-sm font-semibold" x-text="n"></span>
                                    <span class="text-base-content/60">Name, gender, date of birth</span>
                                </div>
                            </template>
                            <p class="mb-3 text-sm text-base-content/60" x-show="pax > 3" x-text="'and ' + (pax - 3) + ' more'"></p>
                            <div class="flex gap-3" role="radiogroup" aria-label="How to pay">
                                @foreach ($ways as $key => [$name, $hint])
                                <button type="button" role="radio" :aria-checked="pay === '{{ $key }}'" @click="pay = '{{ $key }}'" class="{{ $option }}"
                                    :class="pay === '{{ $key }}' ? 'border-primary bg-primary/10' : 'border-base-300 hover:border-base-content/40'">
                                    <span class="block font-semibold">{{ $name }}</span>
                                    <span class="block text-sm text-base-content/60">{{ $hint }}</span>
                                </button>
                                @endforeach
                            </div>
                            @if ($demoFares->isNotEmpty())
                            <p class="mt-4 flex items-baseline justify-between gap-4 border-t border-dashed border-base-300 pt-4">
                                <span class="text-base-content/70">Fares</span>
                                <span class="whitespace-nowrap font-display text-2xl font-extrabold tabular-nums" x-text="total"></span>
                            </p>
                            @endif
                        </div>
                    </div>

                    {{-- 4. Seat and e-ticket --}}
                    <div class="flex w-full max-w-lg flex-wrap items-center justify-center gap-6" x-show="step === 3" x-cloak x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-3 opacity-0">
                        <div class="rounded-2xl border border-base-300 bg-base-100 p-4 [box-shadow:6px_6px_0_0_oklch(var(--b3))]" role="group" aria-label="Try picking a seat">
                            <div class="grid grid-cols-[repeat(2,2.25rem)_1rem_repeat(2,2.25rem)] gap-1.5">
                                @foreach (range(1, 20) as $n)
                                @if ($n % 4 === 3) <span aria-hidden="true"></span> @endif
                                <button type="button" @click="seat = seat === {{ $n }} ? null : {{ $n }}" :aria-pressed="seat === {{ $n }}" aria-label="Seat {{ $n }}"
                                    class="flex size-9 items-center justify-center rounded-lg border text-sm font-semibold tabular-nums transition duration-150 ease-out active:scale-90"
                                    :class="seat === {{ $n }} ? 'border-primary bg-primary text-primary-content' : 'border-base-300 hover:border-base-content'">{{ $n }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="w-48 rounded-2xl border border-base-300 bg-base-100 [box-shadow:6px_6px_0_0_oklch(var(--b3))] transition-transform duration-300 ease-out motion-reduce:transition-none" :class="seat ? '-rotate-2' : 'rotate-0'">
                            <div class="p-4">
                                <p class="text-sm text-base-content/60">E-ticket</p>
                                <p class="mt-1 font-display text-lg font-bold leading-tight">{{ $demoFrom }} to {{ $demoTo }}</p>
                                @if ($demoAt)
                                <p class="text-sm text-base-content/70">{{ $demoAt->format('M j, g:i A') }}</p>
                                @endif
                                <p class="mt-3 text-sm text-base-content/60">Seat</p>
                                <p class="font-display text-3xl font-extrabold leading-none tabular-nums" x-text="seat ?? '–'">–</p>
                            </div>
                            <div class="flex h-10 items-stretch gap-[3px] border-t border-dashed border-base-300 px-4 py-2" aria-hidden="true">
                                @foreach ([2, 1, 3, 1, 1, 2, 1, 3, 2, 1, 1, 3, 1, 2, 1, 1, 3, 2] as $bar)
                                <span class="bg-base-content" style="width: {{ $bar }}px"></span>
                                @endforeach
                            </div>
                        </div>
                        <p class="w-full text-center text-sm text-base-content/60" x-text="seat ? 'That is all. Show the ticket when you board.' : 'Tap a seat.'">Tap a seat.</p>
                    </div>
                </div>

                <div class="mt-6 flex items-center justify-between gap-4 border-t border-base-300 pt-5">
                    <button type="button" @click="step--" :disabled="step === 0"
                        class="flex h-12 items-center rounded-xl px-4 font-semibold transition duration-150 ease-out hover:bg-base-300 active:scale-95 disabled:opacity-0">Back</button>
                    <button type="button" @click="step++" x-show="step < 3"
                        class="flex h-12 items-center gap-2 rounded-xl bg-base-content px-5 font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        Next step
                        <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                    </button>
                    <a href="{{ route('booking.search.show') }}" x-show="step === 3" x-cloak class="flex h-12 items-center rounded-xl bg-primary px-5 font-semibold text-primary-content shadow-[3px_3px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[5px_5px_0_0_oklch(var(--bc))] active:translate-x-[3px] active:translate-y-[3px] active:shadow-none motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Search trips</a>
                </div>
            </div>

            <div class="lg:col-start-1 lg:row-start-2">
                <ol class="border-t border-base-300">
                    @foreach ($steps as $i => [$title, $text])
                    <li class="border-b border-base-300">
                        <button type="button" @click="step = {{ $i }}" :aria-current="step === {{ $i }} ? 'step' : false"
                            class="group flex w-full items-start gap-4 py-5 text-left transition duration-150 ease-out active:scale-[.99] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full border-2 font-display text-lg font-bold transition-colors duration-150"
                                :class="step === {{ $i }} ? 'border-base-content bg-base-content text-base-100' : (step > {{ $i }} ? 'border-primary text-primary' : 'border-base-300 text-base-content/60 group-hover:border-base-content/50')" aria-hidden="true">{{ $i + 1 }}</span>
                            <span class="min-w-0 pt-1.5">
                                <span class="block font-display text-xl font-bold leading-tight" :class="step === {{ $i }} ? '' : 'text-base-content/60 group-hover:text-base-content'">{{ $title }}</span>
                                <span class="mt-1.5 block text-base-content/70" x-show="step === {{ $i }}" x-collapse @if ($i) x-cloak @endif>{{ $text }}</span>
                            </span>
                        </button>
                    </li>
                    @endforeach
                </ol>
                <p class="mt-5 text-base-content/70">The full walkthrough is in the <a href="{{ route('guide.booking') }}" class="link">booking guide</a>.</p>
            </div>
        </div>
    </section>
