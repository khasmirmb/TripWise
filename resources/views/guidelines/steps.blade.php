{{-- Shared walkthrough of the two guide pages.
     Expects $title, $intro, $kind ('booking' | 'rebooking'), $steps (rows of [stop name, heading, text, mock view])
     and $cta ([label, url] of the real action). The mocks are small working models drawn from the real next sailing,
     fares, service charges and rebooking fee, and they share one state: what you pick in one step shows up in the next. --}}
@php
    $place = fn ($port) => trim(Str::replaceLast('Port', '', (string) $port));
    $next = \App\Models\Schedules::with('ferries.fares')->openOnline()->first();
    $at = $next ? \App\Livewire\NextSailings::at($next->departure_date, $next->departure_time) : null;
    // No sailing to show: any two of our ports
    $ports = $next ? [] : \App\Models\Ports::orderBy('id')->limit(2)->pluck('name');
    $from = $place($next?->departure_port ?? $ports[0] ?? 'Your port');
    $to = $place($next?->arrival_port ?? $ports[1] ?? 'Your island');
    $fares = ($next?->ferries->fares ?? collect())->sortBy('price')->values();
    $rates = config('services.payment.fees', []);
    $methods = ['counter' => 'Over the counter', 'gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'Credit or debit card'];
    // Only the ways to pay that are switched on under Settings; a rebooking fee is paid online
    $online = \App\Services\PaymentGateway::methods();
    $methods = \Illuminate\Support\Arr::only($methods, $kind === 'booking' && \App\Services\PaymentGateway::counterOn() ? ['counter', ...$online] : $online);
    $rebookFee = (float) \App\Models\Fee::firstOrNew()->rebooking_fee;
    // What a booking on the next sailing could be moved to: same route and vessel, like BookingController::rebookOptions()
    $others = $kind === 'rebooking' && $next
        ? \App\Models\Schedules::openOnline()->where('departure_port', $next->departure_port)->where('arrival_port', $next->arrival_port)
            ->where('ferry_id', $next->ferry_id)->whereKeyNot($next->getKey())->take(3)->get()
            ->map(fn ($s) => \App\Livewire\NextSailings::at($s->departure_date, $s->departure_time))
        : collect();
    $when = 'M j, Y · g:i A';
    $sample = 'sFHO-fDQx5n6BTnD';
    $stripes = ['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'];
    $count = count($steps);
    $counterHold = \App\Models\Booking::inWords(\App\Models\Booking::counterHoldMinutes());
    $onlineHold = \App\Models\Booking::inWords(\App\Models\Booking::holdMinutes());
    $most = \App\Models\Setting::get('max_passengers');

    // Pieces the mocks are built from
    $panel = 'rounded-2xl border border-base-300 bg-base-100 p-5 sm:p-6';
    $option = 'flex cursor-pointer items-center gap-3 rounded-xl border-2 border-base-300 px-4 py-3 transition duration-150 ease-out hover:border-base-content/40 active:scale-[.98] has-[:checked]:border-primary has-[:checked]:bg-primary/10 has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primary';
    $advance = 'mt-5 flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-base-content px-5 font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $round = 'flex size-10 items-center justify-center rounded-full border-2 border-base-300 text-xl font-semibold transition duration-150 ease-out hover:border-base-content active:scale-90 disabled:opacity-30 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $enter = 'x-transition:enter="transition duration-300 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-x-4 opacity-0"';
@endphp
@include('partials.header')

@include('components.navigation')

@livewireStyles

<main class="flex-1 bg-base-200"
    x-data="{
        step: 0, last: {{ $count - 1 }}, kind: @js($kind),
        round: false, swapped: false, pax: 1, fare: 0, name: '', pay: @js(array_key_first($methods) ?? ''), seats: [], sail: 0, state: 'paid', typed: '',
        fares: @js($fares->map(fn ($f) => ['type' => $f->type, 'price' => (float) $f->price])),
        rates: @js($rates), fee: {{ $rebookFee }}, methods: @js($methods), sample: @js($sample),
        ports: @js([$from, $to]), sails: @js($others->map->format($when)),
        get origin() { return this.ports[this.swapped ? 1 : 0] },
        get dest() { return this.ports[this.swapped ? 0 : 1] },
        init() {
            const hash = location.hash.match(/^#step-(\d+)$/);
            if (hash) this.step = Math.max(0, Math.min(this.last, hash[1] - 1));
        },
        go(i) {
            this.step = Math.max(0, Math.min(this.last, i));
            history.replaceState(null, '', '#step-' + (this.step + 1));
        },
        arrow(event, by) {
            if (event.target.closest('input, textarea, select')) return;
            const onStop = event.target.closest('[role=tab]');
            this.go(this.step + by);
            if (onStop) this.$nextTick(() => document.getElementById('stop-' + this.step).focus());
        },
        peso: (n) => '₱ ' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
        get need() { return this.kind === 'booking' ? Math.min(this.pax, 4) : 1 },
        get amount() { return this.kind === 'booking' ? (this.fares[this.fare]?.price ?? 0) * this.pax : this.fee },
        get charge() { return Math.round((this.amount * (this.rates[this.pay] ?? 0) + Number.EPSILON) * 100) / 100 },
        {{-- the last seats tapped, one per passenger --}}
        get picked() { return this.seats.slice(-this.need) },
        seat(n) { this.seats = this.picked.includes(n) ? this.picked.filter(s => s !== n) : [...this.picked, n] },
        fill() {
            {{-- types the example reference one character at a time --}}
            this.typed = '';
            const tick = () => { if (this.typed.length < this.sample.length) { this.typed = this.sample.slice(0, this.typed.length + 1); setTimeout(tick, 55) } };
            tick();
        },
    }"
    @keydown.right.window="arrow($event, 1)" @keydown.left.window="arrow($event, -1)">

    <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-16">
        <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
            <div>
                <h1 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">{{ $title }}</h1>
                <p class="mt-4 max-w-xl text-lg text-base-content/70">{{ $intro }}</p>
            </div>
            <p class="text-base-content/70">
                Know the way already?
                <a href="{{ $cta[1] }}" class="link font-semibold text-base-content">{{ $cta[0] }}</a>
            </p>
        </div>

        {{-- The crossing: every step is a port of call, and the vinta sails to the one you are on --}}
        <div class="relative mt-10 pt-12 lg:mt-14">
            <div class="absolute top-[calc(3.5rem-1px)] border-t-2 border-dashed border-base-content/25" style="left:calc(50% / {{ $count }});right:calc(50% / {{ $count }})" aria-hidden="true">
                <div class="absolute -top-0.5 left-0 h-0.5 bg-primary transition-[width] duration-500 ease-out motion-reduce:transition-none" :style="`width:${step / last * 100}%`"></div>
                <div class="absolute bottom-2 -translate-x-1/2 transition-[left] duration-500 ease-out motion-reduce:transition-none" :style="`left:${step / last * 100}%`" style="left:0">
                    @include('guidelines.vinta', ['class' => 'h-14 w-16 text-base-content'])
                </div>
            </div>

            <ol class="relative grid" style="grid-template-columns:repeat({{ $count }}, minmax(0, 1fr))" role="tablist" aria-label="{{ $title }} steps">
                @foreach ($steps as $i => [$stop])
                <li class="flex justify-center" role="presentation">
                    <button type="button" id="stop-{{ $i }}" role="tab" aria-controls="step-panel" @click="go({{ $i }})"
                        :aria-selected="step === {{ $i }}" :tabindex="step === {{ $i }} ? 0 : -1"
                        class="group relative flex flex-col items-center gap-3 rounded-lg px-1 pb-1 before:absolute before:-inset-3.5 before:content-[''] sm:before:hiddentransition duration-150 ease-out active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">
                        <span class="size-4 rounded-full border-2 transition duration-150 ease-out group-hover:scale-125"
                            :class="step === {{ $i }} ? 'scale-125 border-base-content bg-base-content' : (step > {{ $i }} ? 'border-primary bg-primary' : 'border-base-content/40 bg-base-200')"></span>
                        <span class="font-display font-bold leading-tight max-sm:sr-only" :class="step === {{ $i }} ? 'text-base-content' : 'text-base-content/60 group-hover:text-base-content'">
                            <span class="text-sm font-semibold tabular-nums">{{ $i + 1 }}</span>
                            <span class="block text-base lg:text-lg">{{ $stop }}</span>
                        </span>
                    </button>
                </li>
                @endforeach
            </ol>
        </div>

        {{-- The stage --}}
        <div id="step-panel" role="tabpanel" :aria-labelledby="'stop-' + step" tabindex="-1"
            class="mt-8 grid grid-cols-[minmax(0,1fr)] gap-8 rounded-3xl border border-base-300 bg-base-100 p-5 [box-shadow:8px_8px_0_0_oklch(var(--b3))] sm:p-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] lg:gap-12 lg:p-12">

            {{-- On a phone the model sits between the text and the buttons, so the column dissolves into the grid there --}}
            <div class="flex flex-col max-lg:contents">
                @foreach ($steps as $i => [$stop, $heading, $text])
                <div x-show="step === {{ $i }}" @if ($i) x-cloak @endif>
                    <p class="font-display text-7xl font-extrabold leading-none tabular-nums lg:text-8xl" aria-hidden="true">{{ $i + 1 }}<span class="text-3xl text-base-content/40 lg:text-4xl">/{{ $count }}</span></p>
                    <h2 class="mt-4 font-display text-3xl font-extrabold leading-tight tracking-tight lg:text-4xl"><span class="sr-only">Step {{ $i + 1 }} of {{ $count }}: </span>{{ $heading }}</h2>
                    <p class="mt-3 max-w-prose text-lg text-base-content/70">{!! $text !!}</p>
                </div>
                @endforeach

                <div class="flex flex-wrap items-center gap-3 max-lg:order-last lg:mt-auto lg:pt-10">
                    <button type="button" @click="go(step - 1)" :disabled="step === 0" aria-label="Previous step"
                        class="flex size-14 items-center justify-center rounded-full border-2 border-base-300 transition duration-150 ease-out hover:border-base-content active:scale-90 disabled:opacity-30 disabled:hover:border-base-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" /></svg>
                    </button>
                    <button type="button" @click="go(step + 1)" x-show="step < last"
                        class="flex h-14 items-center gap-2 rounded-full bg-base-content px-7 text-lg font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        Next step
                        <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                    </button>
                    {{-- The last stop hands over to the real thing --}}
                    <a href="{{ $cta[1] }}" x-show="step === last" x-cloak
                        class="flex h-14 items-center rounded-full bg-base-content px-7 font-display text-lg font-bold text-base-100 transition duration-150 ease-out [box-shadow:4px_4px_0_0_oklch(var(--p))] hover:-translate-y-0.5 active:translate-y-0 active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content">{{ $cta[0] }}</a>
                    <button type="button" @click="go(0)" x-show="step === last" x-cloak class="rounded px-2 font-semibold underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">Start again</button>
                    <p class="ml-auto hidden text-sm text-base-content/60 lg:block" x-cloak>
                        <kbd class="rounded-md border border-base-300 px-1.5 py-0.5 font-sans font-semibold">←</kbd>
                        <kbd class="rounded-md border border-base-300 px-1.5 py-0.5 font-sans font-semibold">→</kbd>
                        arrow keys work too
                    </p>
                </div>
            </div>

            {{-- A working model of the screen for this step --}}
            <div class="flex items-center justify-center rounded-2xl bg-base-200 p-3 sm:p-8 lg:min-h-[26rem]" x-cloak>
                @foreach ($steps as $i => [, , , $mock])
                <div class="w-full max-w-md" x-show="step === {{ $i }}" {!! $enter !!}>
                    @include('guidelines.mocks.' . $mock)
                </div>
                @endforeach
            </div>
            <noscript><p class="text-base-content/70">Turn on JavaScript to try each step. The steps are: {{ collect($steps)->pluck(1)->implode(', ') }}.</p></noscript>
        </div>

        <p class="mt-10 text-base-content/70">
            @if ($kind === 'booking')
            Need to move a trip you already paid for? See the <a href="{{ route('guide.rebooking') }}" class="link">rebooking guide</a>.
            @else
            Not booked yet? See the <a href="{{ route('guide.booking') }}" class="link">booking guide</a>.
            @endif
            Stuck on a step? <a href="{{ route('contact') }}" class="link">Write to us</a>.
        </p>
    </div>
</main>

@livewireScripts
@include('partials.footer')
