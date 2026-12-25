{{-- The cashier counter: the queue on the left, the till in the middle, the paper receipt on the right --}}
@php
    $peso = [\App\Services\CashDesk::class, 'money'];
    $methods = \App\Livewire\PaymentsTable::METHODS;
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $key = 'min-h-11 rounded-xl border-2 border-base-300 bg-base-100 px-2 font-bold tabular-nums transition duration-100 ease-out hover:border-base-content active:translate-y-0.5 ' . $focus;
    $open = $legs->isNotEmpty();

    if ($open) {
        $first = $legs->first();
        $sailing = $first->schedule;
        $due = round((float) $payment->payment_amount, 2);
        $people = $first->passengers;
        $onBoard = $people->countBy('accommodation')->map(fn ($count, $class) => "$count $class")->join(', ');
        $discounted = $people->where('discount_type', '!=', 'Regular')->countBy('discount_type')->map(fn ($count, $type) => "$count $type")->join(', ');
        $vehicles = $first->cargoLines()->map(fn ($line) => "{$line->quantity} {$line->name}")->join(', ');
        $lines = array_filter([
            ($legs->count() > 1 ? 'Departure fares' : 'Fares') => (float) $payment->depart_total,
            'Return fares' => (float) $payment->return_total,
            'Vehicles and cargo' => (float) $legs->sum(fn ($leg) => $leg->cargoLines()->sum('total')),
            'Fees' => (float) $payment->service_total,
            'Discount' . ($discounted ? ", $discounted" : '') => -1 * (float) $payment->discount_total,
        ]);

        // Exact, then the amounts people hand over: the next hundred, five hundred, thousand, and one note more
        $quick = collect([100, 500, 1000])->map(fn ($note) => ceil($due / $note) * $note)->push(ceil($due / 1000) * 1000 + 1000)
            ->filter(fn ($amount) => $amount > $due)->unique()->take(3)->values();
    }
@endphp
<div wire:poll.10s x-data="{
        now: Date.now(),
        left(until) {
            const s = Math.floor((until - this.now) / 1000), m = Math.floor(s / 60), h = Math.floor(m / 60);
            if (s <= 0) return 'Time ran out';
            if (m < 60) return m + ':' + String(s % 60).padStart(2, '0') + ' left';
            return h < 48 ? h + ' h ' + (m % 60) + ' min left' : Math.floor(h / 24) + ' days left';
        },
    }" x-init="setInterval(() => now = Date.now(), 1000)">
    <style>
        .till-desk { display: grid; gap: 1.25rem; }
        @media (min-width: 1024px) {
            /* The queue is as tall as the till beside it, at least down to the end of the screen, and scrolls inside */
            .till-desk { grid-template-columns: 20rem minmax(0, 1fr); min-height: calc(100dvh - 16rem); }
            .till-queue { height: 0; min-height: 100%; }
        }
        @media (min-width: 1280px) { .till-work { grid-template-columns: minmax(0, 1fr) 15.5rem; } }
        @media (min-width: 1536px) {
            .till-desk { grid-template-columns: 24rem minmax(0, 1fr); gap: 1.75rem; }
            .till-work { grid-template-columns: minmax(0, 1fr) 18rem; gap: 1.75rem; }
        }
        .till-slot { position: relative; z-index: 1; height: .75rem; border-radius: .375rem; background: oklch(var(--bc)); }
        .till-paper { position: relative; margin: -.375rem .75rem 0; font-variant-numeric: tabular-nums; animation: till-feed .35s ease-out both; }
        .till-sheet { border: 2px solid oklch(var(--bc)); border-top: 0; border-bottom: 0; background: oklch(var(--b1)); padding: 1.5rem 1.125rem .75rem; }
        .till-edge { display: block; width: 100%; height: .75rem; }
        .till-line { animation: till-line .22s ease-out both; }
        .till-torn { animation: till-tear .45s ease-out .35s both; }
        .till-stamp { animation: till-stamp .28s cubic-bezier(.2, 1.2, .4, 1) both; }
        @keyframes till-feed { from { transform: translateY(-1.25rem); clip-path: inset(1.5rem 0 0); } to { clip-path: inset(0); } }
        @keyframes till-line { from { opacity: 0; transform: translateY(-.5rem); } }
        @keyframes till-tear { to { transform: translateY(1rem) rotate(1.4deg); } }
        @keyframes till-stamp { from { opacity: 0; transform: rotate(-12deg) scale(1.7); } to { opacity: 1; transform: rotate(-12deg) scale(1); } }
        @media (prefers-reduced-motion: reduce) { .till-torn, .till-line, .till-paper, .till-stamp { animation-delay: 0s !important; } }
        @media print {
            body * { visibility: hidden; }
            .till-paper, .till-paper * { visibility: visible; }
            .till-paper { position: fixed; left: 0; top: 0; width: 80mm; margin: 0; animation: none; }
        }
    </style>

    <div class="till-desk">
        {{-- Who is waiting --}}
        <section aria-label="Unpaid bookings" class="till-queue flex min-w-0 flex-col rounded-3xl border-2 border-base-300 bg-base-100 p-4 {{ $collect !== '' && ! $auto ? 'max-lg:hidden' : '' }}">
            <form x-on:submit.prevent="$wire.find($refs.search.value)" role="search">
                <label class="relative block">
                    <span class="sr-only">Scan or type a reference, name or phone</span>
                    <span class="pointer-events-none absolute left-3.5 top-3.5 text-base-content/60">@include('livewire.fleet.icon', ['name' => 'search'])</span>
                    <input x-ref="search" type="search" wire:model.live.debounce.300ms="search" maxlength="100" autocomplete="off" placeholder="Scan or type a reference"
                        @if ($collect === '') x-init="$nextTick(() => $el.focus())" @endif
                        class="input h-12 w-full !pl-11">
                </label>
            </form>
            <p class="mt-3 text-sm text-base-content/70" role="status">
                <span class="font-bold tabular-nums text-base-content">{{ $waiting }}</span> {{ $search !== '' ? 'found' : 'waiting to pay' }}{{ $waiting > $queue->count() ? ", the first {$queue->count()} shown" : '' }}
            </p>

            @if ($queue->isEmpty())
                <p class="mt-3 rounded-2xl border-2 border-dashed border-base-300 p-5 text-base-content/70">{{ $search !== '' ? 'No unpaid booking matches. Check the reference, or search by name or phone.' : 'Nobody is waiting. New unpaid bookings appear here by themselves.' }}</p>
            @else
                <div class="-mr-2 mt-2 min-h-0 flex-1 overflow-y-auto pb-2 pr-2">
                    <ul class="bo-rows">
                        @foreach ($queue as $row)
                            @php
                                $chosen = $open && $row->payment_id === $payment->id;
                                $until = $row->heldUntil();
                            @endphp
                            <li wire:key="queue-{{ $row->id }}">
                                <button type="button" wire:click="choose(@js($row->reference_number))" aria-pressed="{{ $chosen ? 'true' : 'false' }}" class="bo-row grid-cols-[minmax(0,1fr)_auto]">
                                    <span>
                                        <span class="block truncate text-lg font-bold leading-snug" title="{{ $row->contactPerson?->name }}">{{ $row->contactPerson?->name }}</span>
                                        <span class="block truncate font-mono text-xs text-base-content/60">{{ $row->reference_number }}</span>
                                    </span>
                                    <span class="text-right">
                                        <span class="block text-lg font-bold leading-snug tabular-nums">{{ $peso($row->payment->payment_amount) }}</span>
                                        @if ($row->payment->payment_method === 'Otc')
                                            <span class="block text-xs tabular-nums" :class="{{ $until->timestamp * 1000 }} - now < 600000 ? 'font-bold text-error' : 'text-base-content/60'" x-text="left({{ $until->timestamp * 1000 }})">until {{ $until->format('g:i A') }}</span>
                                        @else
                                            <span class="block text-xs text-base-content/60">Paying online</span>
                                        @endif
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="mt-auto border-t border-base-300 pt-3 text-sm text-base-content/70">
                <p>You took <span class="font-bold tabular-nums text-base-content">{{ $peso($taken->sum('amount')) }}</span> today in {{ $taken->count() }} {{ Str::plural('payment', $taken->count()) }}.</p>
                @if ($open)
                    @foreach ($taken->take(3) as $event)
                        <p class="mt-1.5 flex justify-between gap-3"><span class="min-w-0 truncate">{{ $takenRows->get($event->payment_id)?->bookings->first()?->contactPerson?->name ?? 'Booking removed' }}</span><span class="shrink-0 tabular-nums">{{ $peso($event->amount) }}</span></p>
                    @endforeach
                @endif
            </div>
        </section>

        @if (! $open)
            <section class="rounded-3xl border-2 border-base-300 bg-base-100 p-6 lg:p-8" aria-label="Your payments today">
                @if ($missing)
                    <p class="mb-6 rounded-xl border-2 border-error/60 p-4 font-semibold" role="alert">There is no booking with the reference {{ $collect }}. Check it, or search by name.</p>
                @endif
                <h2 class="font-display text-2xl font-extrabold tracking-tight">Choose who is paying</h2>
                <p class="mt-1 max-w-prose text-base-content/70">Pick a booking from the queue, or scan the reference on their phone or paper. Then type the cash and press Enter.</p>

                <h3 class="mt-8 font-display text-lg font-bold">What you took today</h3>
                @forelse ($taken->take(8) as $event)
                    @php $row = $takenRows[$event->payment_id] ?? null; @endphp
                    <div class="flex min-h-12 flex-wrap items-center justify-between gap-x-6 gap-y-1 border-b border-base-300 py-2.5 last:border-b-0">
                        <span class="min-w-0"><span class="block font-bold">{{ $row?->bookings->first()?->contactPerson?->name ?? 'Booking removed' }}</span><span class="block break-all font-mono text-xs text-base-content/60">{{ $row?->bookings->pluck('reference_number')->join(', ') }}</span></span>
                        <span class="ml-auto text-right"><span class="block font-bold tabular-nums">{{ $peso($event->amount) }}</span><span class="block text-xs text-base-content/60">{{ \Carbon\Carbon::parse($event->created_at, 'UTC')->timezone('Asia/Manila')->format('g:i A') }}, {{ $methods[$row?->payment_method] ?? $row?->payment_method }}{{ $row && $row->payment_status !== 'Paid' ? ', now ' . Str::lower($row->payment_status) : '' }}</span></span>
                    </div>
                @empty
                    <p class="mt-2 text-base-content/70">Nothing yet.</p>
                @endforelse
            </section>
        @else
            <div wire:key="till-{{ $payment->id }}-{{ $due }}{{ $auto ? '-auto' : '' }}" class="till-work grid min-w-0 content-start items-start gap-5 {{ $auto ? 'max-lg:hidden' : '' }}"
                x-data="{
                    due: {{ (int) round($due * 100) }}, method: 'Otc', cash: '', ref: '', warn: '',
                    get got() { return Math.round((parseFloat(String(this.cash).replaceAll(',', '')) || 0) * 100) },
                    get change() { return this.got - this.due },
                    peso(cents) { return '₱ ' + (cents / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
                    set(amount) { this.cash = String(amount); this.warn = ''; this.$refs.cash?.focus() },
                    pay() {
                        // Somebody scanned the next ticket while the cash field had the focus
                        if (this.method === 'Otc' && /[a-z]/i.test(this.cash)) { $wire.find(this.cash); this.cash = ''; return }
                        if (this.method === 'Otc' && ! this.got) { this.warn = 'Type the cash you received.'; this.$refs.cash.focus(); return }
                        if (this.method === 'Otc' && this.change < 0) { this.warn = this.peso(-this.change) + ' short. Ask for the rest, or press Clear.'; this.$refs.cash.focus(); return }
                        this.warn = '';
                        $wire.pay(this.method, (this.due / 100).toFixed(2), this.method === 'Otc' ? String(this.cash) : '', this.ref);
                    },
                }">
                <section class="min-w-0 rounded-3xl border-2 border-base-content bg-base-100" aria-label="Till">
                    <header class="flex items-start gap-3 border-b border-base-300 px-5 py-3.5">
                        <div class="min-w-0 flex-1">
                            <h2 class="break-words font-display text-xl font-extrabold leading-tight tracking-tight">{{ $first->contactPerson?->name }}</h2>
                            <p class="text-sm text-base-content/70">{{ $sailing->departure_port }} to {{ $sailing->arrival_port }}{{ $legs->count() > 1 ? ' and back' : '' }}, {{ $sailing->departsAt()->format('D, M j \a\t g:i A') }}, {{ $sailing->ferries->name }}</p>
                            <p class="mt-0.5 text-sm font-semibold">{{ $people->count() }} {{ Str::plural('passenger', $people->count()) }}{{ $onBoard ? ": $onBoard" : '' }}{{ $discounted ? " ($discounted)" : '' }}{{ $vehicles ? ". $vehicles" : '' }}</p>
                        </div>
                        <button type="button" wire:click="close" class="grid size-11 shrink-0 place-items-center rounded-xl border-2 border-base-300 transition-colors duration-150 hover:border-base-content {{ $focus }}" aria-label="Back to the queue">@include('livewire.fleet.icon', ['name' => 'x'])</button>
                    </header>

                    @if ($done)
                        <div wire:key="done" class="p-5" role="status">
                            <p class="font-semibold text-base-content/70">{{ $done['cash'] === null ? 'Paid with ' . ($methods[$done['method']] ?? $done['method']) : 'Change' }}</p>
                            <p class="mt-1 break-words font-display text-6xl font-extrabold leading-none tracking-tight tabular-nums 2xl:text-7xl">{{ $peso($done['cash'] === null ? $done['due'] : $done['change']) }}</p>
                            <p class="mt-3 text-base-content/70">{{ $done['cash'] === null ? "Reference {$done['reference']}." : ($done['change'] > 0 ? 'Count it into their hand, then hand over the tickets.' : 'Exact amount, no change to give.') }}</p>

                            <div class="mt-6 flex flex-wrap gap-3">
                                @can('bookings')
                                    @foreach ($done['legs'] as $id => $reference)
                                        <x-bo.print-ticket :booking="$id" :leg="count($done['legs']) > 1 ? ($loop->first ? 'Departure' : 'Return') : null" />
                                    @endforeach
                                @endcan
                                <button type="button" x-on:click="window.print()" class="btn btn-outline">Print receipt</button>
                            </div>

                            <div class="mt-6 flex flex-wrap items-center gap-4 border-t border-base-300 pt-6">
                                {{-- Waits a moment before it takes the focus: a second Enter must not skip the change --}}
                                @if ($nextUp)
                                    <button type="button" wire:click="choose(@js($nextUp->reference_number))" x-init="setTimeout(() => $el.focus(), 1200)" class="btn btn-primary !h-auto min-w-0 flex-1 !py-3">Next in queue: {{ $nextUp->contactPerson?->name }}</button>
                                @else
                                    <button type="button" wire:click="close" x-init="setTimeout(() => $el.focus(), 1200)" class="btn btn-primary flex-1">Back to the queue</button>
                                @endif
                                @can('bookings')
                                    <a href="{{ route('admin.booking.add') }}" class="btn btn-ghost">New ticket</a>
                                @endcan
                            </div>
                        </div>
                    @elseif ($refusal)
                        <div wire:key="refused" class="p-5">
                            <p class="rounded-xl border-2 border-warning/60 p-4 font-semibold" role="alert">{{ $refusal }}</p>
                            <div class="mt-5 flex flex-wrap gap-3">
                                @can('bookings')
                                    <a href="{{ route('admin.booking', ['booking' => $first->id]) }}" class="btn btn-outline">Open the booking</a>
                                @endcan
                                <button type="button" wire:click="close" class="btn btn-primary">Back to the queue</button>
                            </div>
                        </div>
                    @else
                        @php $until = $first->heldUntil(); @endphp
                        <form wire:key="form" x-on:submit.prevent="pay()" class="space-y-3.5 px-5 py-4" novalidate>
                            <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-1">
                                <div>
                                    <p class="text-sm font-semibold text-base-content/70">Amount due</p>
                                    <p class="break-words font-display text-5xl font-extrabold leading-none tracking-tight tabular-nums 2xl:text-6xl">{{ $peso($due) }}</p>
                                </div>
                                <p class="text-sm font-semibold tabular-nums" :class="{{ $until->timestamp * 1000 }} - now < 600000 ? 'text-error' : 'text-base-content/60'" x-text="left({{ $until->timestamp * 1000 }})">Held until {{ $until->format('g:i A') }}</p>
                            </div>

                            <div class="flex flex-wrap gap-1 sm:gap-1.5" role="group" aria-label="How they pay">
                                @foreach (['Otc' => 'Cash'] + $methods as $value => $label)
                                    <button type="button" x-on:click="method = @js($value); warn = ''; $nextTick(() => (method === 'Otc' ? $refs.cash : $refs.ref).focus())" :aria-pressed="method === @js($value)"
                                        class="min-h-11 flex-1 rounded-xl border-2 px-1.5 text-sm font-semibold transition-colors duration-150 {{ $focus }}" :class="method === @js($value) ? 'border-base-content bg-base-content text-base-100' : 'border-base-300 hover:border-base-content'">{{ $label }}</button>
                                @endforeach
                            </div>

                            <div x-show="method === 'Otc'" class="space-y-2.5">
                                <div>
                                    <div class="flex items-end justify-between gap-3">
                                        <label for="till-cash" class="text-sm font-semibold">Cash received</label>
                                        <button type="button" x-on:click="set('')" class="-my-2 min-h-11 rounded-xl px-2 text-sm font-semibold underline underline-offset-4 {{ $focus }}">Clear</button>
                                    </div>
                                    <span class="relative mt-1 block">
                                        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 font-display text-2xl font-bold text-base-content/60" aria-hidden="true">₱</span>
                                        <input id="till-cash" x-ref="cash" x-model="cash" x-on:input="warn = ''" type="text" inputmode="decimal" autocomplete="off" placeholder="0" x-init="$nextTick(() => $el.focus())"
                                            class="input !h-14 w-full !pl-11 text-right font-display !text-3xl font-extrabold tabular-nums">
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" x-on:click="set((due / 100).toFixed(2))" class="{{ $key }} flex-1">Exact</button>
                                    @foreach ($quick as $amount)
                                        <button type="button" x-on:click="set({{ (int) $amount }})" class="{{ $key }} flex-1">{{ number_format($amount) }}</button>
                                    @endforeach
                                </div>
                                <div class="grid grid-cols-3 gap-2 sm:grid-cols-6" role="group" aria-label="Count the notes">
                                    @foreach ([1000, 500, 200, 100, 50, 20] as $note)
                                        <button type="button" x-on:click="set(+((got / 100 + {{ $note }}).toFixed(2)))" class="{{ $key }} !border-dashed text-sm" aria-label="Add a {{ $note }} peso note">+{{ $note }}</button>
                                    @endforeach
                                </div>
                            </div>

                            <label x-show="method !== 'Otc'" x-cloak class="block">
                                <span class="text-sm font-semibold">Reference number of the payment</span>
                                <input x-ref="ref" x-model="ref" type="text" maxlength="40" autocomplete="off" placeholder="From their app or the card slip" class="input mt-1 !h-14 w-full text-lg font-semibold">
                            </label>

                            <div x-show="method === 'Otc'" class="flex min-h-14 flex-wrap items-center justify-between gap-x-4 rounded-xl border-2 px-4 py-2" aria-live="polite"
                                :class="! got ? 'border-base-300' : (change < 0 ? 'border-error' : 'border-base-content')">
                                <span class="font-semibold" x-text="got && change < 0 ? 'Short' : 'Change'">Change</span>
                                <span class="font-display text-3xl font-extrabold leading-none tabular-nums" :class="got && change < 0 ? 'text-error' : ''" x-text="got ? peso(Math.abs(change)) : '₱ 0.00'">₱ 0.00</span>
                            </div>

                            <p x-show="warn" x-cloak x-text="warn" class="font-semibold text-error" role="alert"></p>
                            @if ($errors->any())
                                <p x-show="! warn" class="font-semibold text-error" role="alert">{{ $errors->first() }}</p>
                            @endif

                            <button type="submit" class="btn btn-primary !h-14 w-[calc(100%-4px)] !text-lg" wire:loading.attr="disabled" wire:target="pay">
                                <span wire:loading.remove wire:target="pay">Take {{ $peso($due) }}</span>
                                <span wire:loading wire:target="pay" class="loading loading-spinner loading-sm" role="status" aria-label="Taking the payment"></span>
                            </button>
                        </form>
                    @endif
                </section>

                {{-- The receipt prints itself while the cashier works, and is torn off when the money is in --}}
                <aside aria-label="Receipt" class="{{ $refusal ? 'hidden' : '' }}">
                    <div class="till-slot" aria-hidden="true"></div>
                    <div class="till-paper {{ $done ? 'till-torn' : '' }}">
                        <div class="till-sheet text-sm">
                            <p class="text-center font-display text-xl font-extrabold tracking-tight">{{ config('app.name', 'TripWise') }}</p>
                            <p class="mt-1 break-all text-center font-mono text-xs text-base-content/70">{{ $legs->pluck('reference_number')->join(' ') }}</p>
                            <p class="mt-1 text-center text-xs text-base-content/70">{{ $done['at'] ?? now('Asia/Manila')->format('M j, Y') }}</p>

                            <dl class="mt-4 space-y-1.5 border-t-2 border-dashed border-base-content/30 pt-3">
                                @foreach ($lines as $label => $amount)
                                    <div class="till-line flex justify-between gap-3" style="animation-delay: {{ 120 + $loop->index * 90 }}ms"><dt class="min-w-0">{{ $label }}</dt><dd class="shrink-0">{{ $amount < 0 ? '−' . $peso(-$amount) : $peso($amount) }}</dd></div>
                                @endforeach
                                <div class="till-line flex items-baseline justify-between gap-3 border-t-2 border-base-content pt-2 font-bold" style="animation-delay: {{ 120 + count($lines) * 90 }}ms"><dt>Total</dt><dd class="text-lg">{{ $peso($due) }}</dd></div>
                                @if ($done)
                                    <div class="flex justify-between gap-3"><dt>{{ $done['cash'] === null ? ($methods[$done['method']] ?? $done['method']) : 'Cash' }}</dt><dd>{{ $peso($done['cash'] ?? $done['due']) }}</dd></div>
                                    @if ($done['cash'] !== null)
                                        <div class="flex justify-between gap-3 font-bold"><dt>Change</dt><dd>{{ $peso($done['change']) }}</dd></div>
                                    @else
                                        <div class="flex justify-between gap-3"><dt>Reference</dt><dd class="break-all text-right">{{ $done['reference'] }}</dd></div>
                                    @endif
                                @else
                                    <template x-if="method === 'Otc' && got"><div class="till-line flex justify-between gap-3"><dt>Cash</dt><dd x-text="peso(got)"></dd></div></template>
                                    <template x-if="method === 'Otc' && got && change >= 0"><div class="till-line flex justify-between gap-3 font-bold"><dt>Change</dt><dd x-text="peso(change)"></dd></div></template>
                                @endif
                            </dl>

                            @if ($done)
                                <div class="relative mt-4 h-16"><span class="till-stamp absolute left-1/2 top-2 -ml-14 w-28 border-4 border-primary py-1 text-center font-display text-3xl font-extrabold leading-none text-primary">PAID</span></div>
                                <p class="border-t-2 border-dashed border-base-content/30 pt-3 text-center text-xs text-base-content/70">Served by {{ $done['by'] }}</p>
                            @else
                                <p class="mt-4 border-t-2 border-dashed border-base-content/30 pt-3 text-center text-xs text-base-content/70">Not paid yet</p>
                            @endif
                        </div>
                        <svg class="till-edge" viewBox="0 0 160 8" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0{{ collect(range(1, 32))->map(fn ($i) => 'L' . $i * 5 . ' ' . ($i % 2 ? 7 : 0))->join('') }}" fill="oklch(var(--b1))" stroke="oklch(var(--bc))" stroke-width="2" vector-effect="non-scaling-stroke" /></svg>
                    </div>
                </aside>
            </div>
        @endif
    </div>
</div>
