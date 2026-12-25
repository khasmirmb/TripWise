{{-- Payment: the real methods and their service charges (config services.payment.fees).
     A booking can also be paid over the counter; a rebooking fee is paid online --}}
@php $payable = $kind === 'booking' ? $methods : \Illuminate\Support\Arr::except($methods, 'counter'); @endphp
<div class="{{ $panel }}">
    <fieldset>
        <legend class="mb-2 font-display text-lg font-bold">Payment method</legend>
        <div class="space-y-2">
            @foreach ($payable as $value => $label)
            <label class="{{ $option }} !py-2.5">
                <input type="radio" name="guide-pay" value="{{ $value }}" x-model="pay" class="peer sr-only">
                <span class="flex size-5 shrink-0 items-center justify-center rounded-full border-2 border-base-300 peer-checked:border-primary peer-checked:[&>span]:opacity-100" aria-hidden="true"><span class="size-2.5 rounded-full bg-primary opacity-0 transition-opacity duration-150"></span></span>
                <span class="flex-1 font-semibold">{{ $label }}</span>
                <span class="text-sm tabular-nums text-base-content/70">{{ $value === 'counter' ? 'No charge' : '+ ' . (float) number_format(($rates[$value] ?? 0) * 100, 2) . '%' }}</span>
            </label>
            @endforeach
        </div>
    </fieldset>

    @if ($kind === 'rebooking' || $fares->isNotEmpty())
    <dl class="mt-4 space-y-1.5 border-t border-dashed border-base-300 pt-4">
        <div class="flex justify-between gap-4">
            @if ($kind === 'booking')
            <dt class="text-base-content/70">Fare, <span x-text="pax">1</span> <span x-text="pax === 1 ? 'passenger' : 'passengers'">passenger</span></dt>
            @else
            <dt class="text-base-content/70">Rebooking fee</dt>
            @endif
            <dd class="font-semibold tabular-nums" x-text="peso(amount)"></dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-base-content/70">Service charge</dt>
            <dd class="font-semibold tabular-nums" x-text="peso(charge)"></dd>
        </div>
        <div class="flex items-baseline justify-between gap-4 pt-1">
            <dt class="font-semibold">Amount due</dt>
            <dd class="font-display text-2xl font-extrabold tabular-nums" x-text="peso(amount + charge)" aria-live="polite"></dd>
        </div>
    </dl>
    @endif

    <p class="mt-3 text-sm text-base-content/70" x-show="pay === 'counter'">Your places are held for {{ $counterHold }}, or until the ferry leaves if that is sooner. Pay at the port ticket office before then.</p>
    <p class="mt-3 text-sm text-base-content/70" x-show="pay !== 'counter'">You continue to the payment page of <span x-text="methods[pay]"></span>.@if ($kind === 'booking') Your places are held for {{ $onlineHold }}. @endif</p>

    <button type="button" @click="go(step + 1)" class="{{ $advance }}">{{ $kind === 'booking' ? 'Confirm booking' : 'Proceed to payment' }}</button>
</div>
