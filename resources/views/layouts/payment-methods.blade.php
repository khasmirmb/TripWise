{{-- Payment methods as keys: each one is a real radio (name="payment_method") that goes down and stays down when pressed.
     Lives inside an x-data="payDesk({...})" scope, registered below.
     @include('layouts.payment-methods', ['methods' => ['gcash' => ['GCash', '+ 2.5%']], 'selected' => 'gcash']) --}}
@php
    $glyphs = [
        // ticket window, wallet, card
        'counter' => 'M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z',
        'wallet' => 'M21 12a2.25 2.25 0 0 0-2.25-2.25H15a3 3 0 1 1-6 0H5.25A2.25 2.25 0 0 0 3 12m18 0v6a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 18v-6m18 0V9M3 12V9m18 0a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 9m18 0V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v3',
        'card' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z',
    ];
@endphp
<div class="grid grid-cols-2 gap-x-2.5 gap-y-3.5">
    @foreach ($methods as $value => [$name, $note])
        <label class="{{ $value === 'counter' ? 'col-span-2' : '' }}">
            <input type="radio" name="payment_method" value="{{ $value }}" x-model="method" class="peer sr-only" @checked($selected === $value)>
            <span class="relative flex h-full min-h-[4.25rem] cursor-pointer select-none items-center gap-3 rounded-2xl border border-base-300 bg-base-100 px-3.5 py-3 [box-shadow:0_4px_0_0_oklch(var(--b3))] transition-[transform,box-shadow,background-color,border-color,color] duration-150 ease-out hover:border-base-content/50 active:translate-y-1 active:[box-shadow:0_0_0_0_oklch(var(--b3))] peer-checked:translate-y-1 peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-content peer-checked:[box-shadow:0_0_0_0_oklch(var(--b3))] peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-base-content motion-reduce:transition-none">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6 shrink-0" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $glyphs[$value] ?? $glyphs['wallet'] }}" /></svg>
                <span class="min-w-0">
                    <span class="block font-display font-bold leading-tight">{{ $name }}</span>
                    <span class="mt-0.5 block text-xs tabular-nums opacity-75">{{ $note }}</span>
                </span>
            </span>
        </label>
    @endforeach
</div>

@once
<script>
    // Runs while the page is parsed; Alpine starts afterwards.
    document.addEventListener('alpine:init', () => {
        Alpine.data('payDesk', ({ fees, names, amount, method }) => ({
            method,
            shown: amount,     // the total on screen, rolling toward the real one
            sending: false,
            run: null,

            get rate() { return fees[this.method] ?? 0; },
            // Rounded like PaymentGateway::serviceCharge; the server works it out again on submit
            get charge() { return Math.round((amount * this.rate + Number.EPSILON) * 100) / 100; },
            get total() { return amount + this.charge; },
            get name() { return names[this.method] ?? ''; },
            get online() { return this.method !== 'counter'; },

            init() {
                this.shown = this.total;
                this.$watch('total', (to) => this.roll(to));
            },

            roll(to) {
                const from = this.shown, started = performance.now(), run = this.run = Symbol();
                // no frames are drawn in a background tab, so the number would never arrive
                if (document.hidden || matchMedia('(prefers-reduced-motion: reduce)').matches) return this.shown = to;
                const tick = (now) => {
                    if (run !== this.run) return;   // a newer choice took over
                    const done = Math.min(1, (now - started) / 380);
                    this.shown = from + (to - from) * (1 - (1 - done) ** 3);
                    if (done < 1) requestAnimationFrame(tick);
                };
                requestAnimationFrame(tick);
                // the service charge line is reprinted
                this.$refs.charge?.animate([{ transform: 'translateY(-6px)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 220, easing: 'ease-out' });
            },

            peso: (value) => '₱ ' + value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
            percent: (rate) => (rate * 100).toFixed(2).replace(/\.?0+$/, '') + '%',
        }));
    });
</script>
@endonce
