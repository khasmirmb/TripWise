{{-- Where each claimed discount of a trip stands, for the customer: @includeIf('manage.discounts', ['leg' => $legs->first(), 'payment' => $payment]).
     Never shows the picture or who decided. --}}
@php
    $types = \App\Models\Passenger::FARE_TYPES;
    $checks = \App\Models\DiscountCheck::ready() && $leg->status !== 'Canceled' ? \App\Models\DiscountCheck::forPassengers($leg->passengers)->where('state', '!=', 'matched') : collect();
    $sent = $checks->isEmpty() ? collect() : \App\Models\Payment::whereIn('paymongo_id', $checks->map(fn ($check) => "discount-$check->id"))->pluck('payment_status', 'paymongo_id');
@endphp
@if ($checks->isNotEmpty())
<section aria-labelledby="discounts-heading" class="mt-10">
    <h2 id="discounts-heading" class="font-display text-2xl font-bold tracking-tight">Discounts</h2>
    <ul class="mt-4 divide-y divide-base-300 border-y border-base-300">
        @foreach ($checks as $check)
        @php
            $amount = '₱ ' . number_format($check->amount, 2);
            $label = $types[$check->type]['label'];
            [$title, $text] = match ($check->state) {
                'waiting' => ['Discount being checked', "Our staff are looking at the ID. " . ($payment?->payment_status === 'Paid' ? "If it is approved you get $amount back." : "If it is approved, $amount comes off your total.")],
                'approved' => ["$label discount approved", match ($sent["discount-$check->id"] ?? null) {
                    \App\Models\Payment::REFUND_DUE => "You already paid, so we owe you $amount.",
                    'Refunded' => "We sent you $amount back.",
                    default => "$amount is off your total.",
                } . ' Bring the ID to the port.'],
                default => ['Regular fare', "The $label discount was not given. $check->reason"],
            };
        @endphp
        <li class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 py-3">
            <span class="font-semibold capitalize">{{ $check->first_name }} {{ $check->last_name }}</span>
            <span class="min-w-0 sm:text-right"><span class="font-semibold">{{ $title }}</span><span class="block text-base-content/70">{{ $text }}</span></span>
        </li>
        @endforeach
    </ul>
</section>
@endif
