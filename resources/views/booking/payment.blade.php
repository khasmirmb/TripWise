@include('partials.header')

    @include('components.navigation')

    @include('layouts.itinerary')

    @include('layouts.progress', ['step' => 3])

    @php
        // The controller passes schedule ids; the sailings are loaded here for the summary.
        // One-way trips have no return leg ($return_date is null).
        $legs = array_filter([
            'Departure' => [\App\Models\Schedules::with('ferries')->find($dep_sched_id), $dep_sched_type, $dep_sched_price, $riders[0]],
            'Return' => is_null($return_date) ? null : [\App\Models\Schedules::with('ferries')->find($ret_sched_id), $ret_sched_type, $ret_sched_price, $riders[1]],
        ], fn ($leg) => $leg && $leg[0]);

        // Totals come from PaymentController (fares read from the database); the service
        // charge depends on the method picked and is worked out again by the server on submit
        $amount = $dep_total + $ret_total + $cargo_total - $totalDiscount;
        $names = ['counter' => 'Over the counter', 'gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'Card'];
        // Only the ways to pay that are switched on under Settings
        $names = array_intersect_key($names, array_flip([
            ...(\App\Services\PaymentGateway::counterOn() ? ['counter'] : []),
            ...\App\Services\PaymentGateway::methods(),
        ]));
        $method = old('payment_method');
        $method = isset($names[$method]) ? $method : array_key_first($names);
        $charge = round($amount * ($fees[$method] ?? 0), 2);
        $money = fn ($value) => '₱ ' . number_format($value, 2);

        // What Booking::heldUntil() will answer once this is saved for the counter
        $payBy = now()->addMinutes(\App\Models\Booking::counterHoldMinutes());
        foreach ($legs as [$sailing]) {
            $payBy = $payBy->min($sailing->departsAt());
        }
        $payBy = $payBy->timezone('Asia/Manila')->format('D, M j, g:i A');

        // The site's main button: ink on a hard teal edge that it sinks into when pressed (as on the trip search)
        $ink = 'flex items-center justify-center gap-3 rounded-2xl bg-base-content px-6 font-display font-bold text-base-100 shadow-[4px_4px_0_0_oklch(var(--p))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--p))] active:translate-x-1 active:translate-y-1 active:shadow-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content aria-busy:pointer-events-none aria-busy:opacity-70 motion-reduce:transition-none';
    @endphp

    @livewireStyles

    <main class="flex-1 bg-base-200" x-data="payDesk({ fees: @js($fees), names: @js($names), amount: @js((float) $amount), method: @js($method) })">
        {{-- No bottom padding below lg: the page ends in its sticky total bar --}}
        <div class="mx-auto max-w-7xl px-4 pb-10 pt-8 sm:pt-12 lg:pb-20">
            <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-3">
                <h1 class="font-display text-4xl font-extrabold leading-none tracking-tight sm:text-5xl">Review and pay</h1>
                <p class="max-w-md text-base-content/70">Check the sailing and who is travelling, then choose how you want to pay.</p>
            </div>

            {{-- Up here, not in the receipt: on a phone the receipt is far below --}}
            @if ($errors->any())
                <div role="alert" class="mt-6 flex items-start gap-3 rounded-2xl border border-error bg-error/10 p-4 font-medium">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mt-0.5 size-5 shrink-0 text-error" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" /></svg>
                    <div class="min-w-0">
                        <ul class="space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        @unless ($errors->has('payment_method'))
                            <a href="{{ route('booking.schedule.show') }}" class="mt-1 inline-flex min-h-11 items-center rounded font-semibold underline underline-offset-4 hover:no-underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content">Choose another sailing</a>
                        @endunless
                    </div>
                </div>
            @endif

            <div class="mt-8 grid gap-x-10 gap-y-10 lg:mt-10 lg:grid-cols-[minmax(0,1fr)_25rem] lg:items-start">
                @include('layouts.payment-summary')

                @include('layouts.payment-gateway')
            </div>
        </div>

        {{-- Phones and tablets: the total, the chosen method and the action stay within reach --}}
        <div class="sticky bottom-0 z-30 border-t border-base-300 bg-base-100 px-4 py-3 lg:hidden">
            <div class="mx-auto flex max-w-2xl items-center gap-4">
                <a href="#payment-form" class="min-w-0 flex-1 rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content">
                    <span class="block truncate text-xs text-base-content/60"><span x-text="name">{{ $names[$method] }}</span>, <span class="underline underline-offset-2">change</span></span>
                    <span class="block whitespace-nowrap font-display text-xl font-bold leading-tight tabular-nums" x-text="peso(shown)">{{ $money($amount + $charge) }}</span>
                    <span class="block text-xs font-medium" x-show="! online" @if ($method !== 'counter') style="display: none" @endif>Pay by {{ $payBy }}</span>
                </a>
                <button type="submit" form="payment-form" :aria-busy="sending" class="{{ $ink }} mb-1 mr-1 min-h-12 shrink-0 px-5">
                    <span x-text="sending ? 'Saving' : (online ? 'Pay online' : 'Confirm booking')">{{ $method === 'counter' ? 'Confirm booking' : 'Pay online' }}</span>
                </button>
            </div>
        </div>
    </main>

    @livewireScripts

@include('partials.footer')
