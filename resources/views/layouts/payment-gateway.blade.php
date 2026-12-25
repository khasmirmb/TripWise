{{-- The pay desk: method keys on top, the receipt they print underneath.
     $amount, $method, $charge, $names, $money, $payBy and $ink come from booking/payment.blade.php, whose <main> holds the payDesk state --}}
@php
    $percent = fn ($rate) => rtrim(rtrim(number_format($rate * 100, 2), '0'), '.') . '%';
    $methods = collect($names)->map(fn ($name, $value) => [$name, $value === 'counter' ? 'Pay at the port ticket office by ' . $payBy :'+ ' . $percent($fees[$value] ?? 0)])->all();
    $each = $count_passenger ? ' × ' . $count_passenger : '';
    $notch = 'absolute -top-3 size-6 rounded-full border border-base-300 bg-base-200';
@endphp

<form id="payment-form" method="post" action="{{ route('booking.payment.process') }}"
    @submit="sending ? $event.preventDefault() : sending = true" @pageshow.window="sending = false"
    class="scroll-mt-20 overflow-hidden rounded-3xl border border-base-300 bg-base-100 [box-shadow:8px_8px_0_0_oklch(var(--b3))] lg:[@media(min-height:54rem)]:sticky lg:[@media(min-height:54rem)]:top-24">
    @csrf

    <div class="flex h-1.5" aria-hidden="true">
        @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
            <span class="flex-1" style="background:{{ $stripe }}"></span>
        @endforeach
    </div>

    <div class="px-5 pb-7 pt-6 sm:px-7">
        <fieldset>
            <legend class="font-display text-2xl font-bold tracking-tight">How will you pay?</legend>
            <p class="mb-4 mt-1 text-sm text-base-content/70">{{ isset($names['counter']) ? (count($names) > 1 ? 'Online methods add a small service charge. The counter does not.' : 'There is no service charge at the counter.') : 'Each method adds a small service charge.' }}</p>
            @include('layouts.payment-methods', ['methods' => $methods, 'selected' => $method])
        </fieldset>
    </div>

    {{-- Torn along the dashes: the receipt for the choice above --}}
    <div class="relative border-t-2 border-dashed border-base-300 px-5 pb-6 pt-6 sm:px-7">
        <span class="{{ $notch }} -left-3" aria-hidden="true"></span>
        <span class="{{ $notch }} -right-3" aria-hidden="true"></span>

        <dl class="space-y-2.5">
            <div class="flex items-baseline justify-between gap-4">
                <dt class="text-base-content/70">Departure fare{{ $each }}</dt>
                <dd class="font-semibold tabular-nums">{{ $money($dep_total) }}</dd>
            </div>
            @if (! is_null($return_date))
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-base-content/70">Return fare{{ $each }}</dt>
                    <dd class="font-semibold tabular-nums">{{ $money($ret_total) }}</dd>
                </div>
            @endif
            @if ($cargo_total > 0)
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-base-content/70">Vehicles and cargo{{ is_null($return_date) ? '' : ', both ways' }}</dt>
                    <dd class="font-semibold tabular-nums">{{ $money($cargo_total) }}</dd>
                </div>
            @endif
            @foreach ($discounts as $line => $saved)
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="min-w-0 break-words text-base-content/70">{{ $line }}</dt>
                    <dd class="whitespace-nowrap font-semibold tabular-nums text-success">- {{ $money($saved) }}</dd>
                </div>
            @endforeach
            @foreach ($waiting as $line => $back)
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="min-w-0 break-words text-base-content/70">{{ $line }}: our staff is checking the ID. Regular fare for now</dt>
                    <dd class="whitespace-nowrap text-right text-sm font-medium">{{ $money($back) }}<span class="block text-base-content/70">back if approved</span></dd>
                </div>
            @endforeach
            <div x-ref="charge" class="flex items-baseline justify-between gap-4">
                <dt class="text-base-content/70">
                    Service charge<span x-show="online" x-text="', ' + name + ' ' + percent(rate)" @if ($method === 'counter') style="display: none" @endif>, {{ $names[$method] }} {{ $percent($fees[$method] ?? 0) }}</span>
                </dt>
                <dd id="service_charge" class="font-semibold tabular-nums" :class="online || 'text-success'" x-text="online ? peso(charge) : 'None'">{{ $method === 'counter' ? 'None' : $money($charge) }}</dd>
            </div>
        </dl>

        <div class="mt-4 flex items-end justify-between gap-4 border-t-2 border-base-content pt-4">
            <p class="pb-1 font-semibold">Amount due <span class="block text-sm font-normal text-base-content/70" x-text="online ? 'paid online now' : 'paid at the port'">{{ $method === 'counter' ? 'paid at the port' : 'paid online now' }}</span></p>
            {{-- The figure rolls to its new value; screen readers get only the final one --}}
            <p id="total_amount" aria-live="polite">
                <span class="whitespace-nowrap font-display text-4xl font-extrabold leading-none tracking-tight tabular-nums" aria-hidden="true" x-text="peso(shown)">{{ $money($amount + $charge) }}</span>
                <span class="sr-only" x-text="peso(total)">{{ $money($amount + $charge) }}</span>
            </p>
        </div>

        {{-- How long the seats wait for the money (Booking::heldUntil) --}}
        <div class="mt-5 flex items-start gap-3 rounded-2xl bg-base-200 p-4 text-sm">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6 shrink-0 text-primary" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
            <p x-show="! online" @if ($method !== 'counter') style="display: none" @endif>
                <strong class="block font-display text-base font-bold leading-snug">Pay at the port by {{ $payBy }}</strong>
                Your booking is saved as Pending and your seats are held until then. If it is still unpaid, the seats are released for others to book.
            </p>
            <p x-show="online" @if ($method === 'counter') style="display: none" @endif>
                <strong class="block font-display text-base font-bold leading-snug">Pay within {{ \App\Models\Booking::inWords(\App\Models\Booking::holdMinutes()) }}</strong>
                The <span x-text="name">{{ $names[$method] }}</span> payment page is next. Your seats are held while you pay, and released if the payment does not go through in time.
            </p>
        </div>

        @include('booking.partials.seats-live', ['form' => 'payment-form'])

        <button type="submit" :aria-busy="sending" class="{{ $ink }} mt-6 hidden min-h-14 w-[calc(100%-4px)] text-lg lg:flex">
            <span x-text="sending ? 'Saving your booking' : (online ? 'Continue to ' + name : 'Confirm booking')">{{ $method === 'counter' ? 'Confirm booking' : 'Continue to ' . $names[$method] }}</span>
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
        </button>
    </div>
</form>
