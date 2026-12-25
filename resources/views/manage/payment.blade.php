@include('partials.header')

@include('components.navigation')

@livewireStyles

@php
    $amount = (float) $fee->rebooking_fee;
    // The same rates the server charges (PaymentGateway::serviceCharge reads this config)
    $fees = array_intersect_key(config('services.payment.fees'), array_flip(\App\Services\PaymentGateway::methods()));
    $names = array_intersect_key(['gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'Card'], $fees);
    $method = isset($names[old('payment_method')]) ? old('payment_method') : array_key_first($names);
    $charge = \App\Services\PaymentGateway::serviceCharge($amount, $method);
    $percent = fn ($rate) => rtrim(rtrim(number_format($rate * 100, 2), '0'), '.') . '%';
    $money = fn ($value) => '₱ ' . number_format($value, 2);
    $methods = collect($names)->map(fn ($name, $value) => [$name, '+ ' . $percent($fees[$value])])->all();
    $back = route('booking.rebook', ['booking' => $booking->id, 'reference' => $booking->reference_number, 'schedule' => $booking->schedule->schedule_number]);

    // Buttons, receipt and method keys are those of the main checkout (layouts/payment-gateway)
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content';
    $ink = 'flex items-center justify-center gap-3 rounded-2xl bg-base-content px-6 font-display font-bold text-base-100 shadow-[4px_4px_0_0_oklch(var(--p))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--p))] active:translate-x-1 active:translate-y-1 active:shadow-none aria-busy:pointer-events-none aria-busy:opacity-70 motion-reduce:transition-none ' . $focus;
    $notch = 'absolute -top-3 size-6 rounded-full border border-base-300 bg-base-200';
@endphp

<main class="flex-1 bg-base-200" x-data="payDesk({ fees: @js($fees), names: @js($names), amount: @js($amount), method: @js($method) })">
    {{-- No bottom padding below lg: the page ends in its sticky total bar --}}
    <div class="mx-auto max-w-7xl px-4 pb-10 pt-8 sm:pt-12 lg:pb-20">
        <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-3">
            <h1 class="font-display text-4xl font-extrabold leading-none tracking-tight sm:text-5xl">Review and pay</h1>
            <p class="max-w-md text-base-content/70">Check your new sailing, then pay the rebooking fee. Your booking does not change until the payment goes through.</p>
        </div>

        <div class="mt-8 grid gap-x-10 gap-y-10 lg:mt-10 lg:grid-cols-[minmax(0,1fr)_25rem] lg:items-start">
            <div class="min-w-0 space-y-6">
                @include('booking.partials.sailing-ticket', ['sched' => $booking->schedule, 'label' => 'Leaving behind', 'id' => 'old-sailing', 'void' => true])
                <p class="flex justify-center text-primary" aria-hidden="true">
                    <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 13.5 12 21m0 0-7.5-7.5M12 21V3" /></svg>
                </p>
                @include('booking.partials.sailing-ticket', [
                    'sched' => $schedule,
                    'label' => 'New sailing',
                    'id' => 'new-sailing',
                    'stub' => ['Trip' => $schedule->schedule_number, 'Passengers' => $booking->passengers->countBy('accommodation')->map(fn ($count, $class) => "$count $class")->join(', ')],
                ])

                <div class="flex flex-wrap items-baseline justify-between gap-x-8 gap-y-2">
                    <p class="max-w-md text-base-content/70">Next you choose seats on the new sailing and get a new reference number.</p>
                    <a href="{{ $back }}" class="inline-flex min-h-11 items-center rounded font-semibold underline decoration-2 underline-offset-4 hover:decoration-primary {{ $focus }}">Choose another sailing</a>
                </div>
            </div>

            <form id="payment-form" method="POST" action="{{ route('booking.rebook.payment-process', ['booking' => $booking->id, 'schedule' => $schedule->id]) }}"
                @submit="sending ? $event.preventDefault() : sending = true" @pageshow.window="sending = false"
                class="scroll-mt-20 overflow-hidden rounded-3xl border border-base-300 bg-base-100 [box-shadow:8px_8px_0_0_oklch(var(--b3))] lg:[@media(min-height:54rem)]:sticky lg:[@media(min-height:54rem)]:top-24">
                @csrf
                <input type="hidden" name="reference" value="{{ $booking->reference_number }}">

                <div class="flex h-1.5" aria-hidden="true">
                    @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                    <span class="flex-1" style="background:{{ $stripe }}"></span>
                    @endforeach
                </div>

                <div class="px-5 pb-7 pt-6 sm:px-7">
                    @if ($errors->any())
                    <div role="alert" class="mb-5 rounded-xl border-2 border-error px-4 py-3 font-medium text-error">
                        <ul class="space-y-1">
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                    @endif

                    <fieldset>
                        <legend class="font-display text-2xl font-bold tracking-tight">How will you pay?</legend>
                        <p class="mb-4 mt-1 text-sm text-base-content/70">Each method adds a small service charge.</p>
                        @include('layouts.payment-methods', ['methods' => $methods, 'selected' => $method])
                    </fieldset>
                </div>

                <div class="relative border-t-2 border-dashed border-base-300 px-5 py-6 sm:px-7">
                    <span class="{{ $notch }} -left-3" aria-hidden="true"></span>
                    <span class="{{ $notch }} -right-3" aria-hidden="true"></span>

                    <dl class="space-y-2.5">
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="text-base-content/70">Rebooking fee</dt>
                            <dd id="rebook_fee" class="font-semibold tabular-nums">{{ $money($amount) }}</dd>
                        </div>
                        <div x-ref="charge" class="flex items-baseline justify-between gap-4">
                            <dt class="text-base-content/70">Service charge, <span x-text="name + ' ' + percent(rate)">{{ $names[$method] }} {{ $percent($fees[$method]) }}</span></dt>
                            <dd id="service_charge" class="font-semibold tabular-nums" x-text="peso(charge)">{{ $money($charge) }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4 flex items-end justify-between gap-4 border-t-2 border-base-content pt-4">
                        <p class="pb-1 font-semibold">Amount due <span class="block text-sm font-normal text-base-content/70">paid online now</span></p>
                        {{-- The figure rolls to its new value; screen readers get only the final one --}}
                        <p id="total_amount" aria-live="polite">
                            <span class="whitespace-nowrap font-display text-4xl font-extrabold leading-none tracking-tight tabular-nums" aria-hidden="true" x-text="peso(shown)">{{ $money($amount + $charge) }}</span>
                            <span class="sr-only" x-text="peso(total)">{{ $money($amount + $charge) }}</span>
                        </p>
                    </div>

                    <button type="submit" :aria-busy="sending" class="{{ $ink }} mt-6 hidden min-h-14 w-[calc(100%-4px)] text-lg lg:flex">
                        <span x-text="sending ? 'Opening ' + name : 'Continue to ' + name">Continue to {{ $names[$method] }}</span>
                        <svg fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Phones and tablets: the total, the chosen method and the action stay within reach --}}
    <div class="sticky bottom-0 z-30 border-t border-base-300 bg-base-100 px-4 py-3 lg:hidden">
        <div class="mx-auto flex max-w-2xl items-center gap-4">
            <a href="#payment-form" class="min-w-0 flex-1 rounded-lg {{ $focus }}">
                <span class="block truncate text-xs text-base-content/60"><span x-text="name">{{ $names[$method] }}</span>, <span class="underline underline-offset-2">change</span></span>
                <span class="block whitespace-nowrap font-display text-xl font-bold leading-tight tabular-nums" x-text="peso(shown)">{{ $money($amount + $charge) }}</span>
            </a>
            <button type="submit" form="payment-form" :aria-busy="sending" class="{{ $ink }} mb-1 mr-1 min-h-12 shrink-0 px-5">
                <span x-text="sending ? 'Opening' : 'Pay online'">Pay online</span>
            </button>
        </div>
    </div>
</main>

@livewireScripts
@include('partials.footer')
