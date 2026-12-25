@include('partials.header')

@include('components.navigation')

@livewireStyles

@php
    // A round trip is two bookings on one payment: show both, whichever reference was typed
    $legs = $booking->payment
        ? $booking->payment->bookings()->where('contact_person_id', $booking->contact_person_id)->with('passengers.seat', 'schedule.ferries', 'payment')->orderBy('id')->get()
        : collect([$booking]);
    $payment = $booking->payment;
    $contact = $booking->contactPerson;
    $money = fn ($value) => '₱ ' . number_format((float) $value, 2);

    // What the amount is made of; left out when an edited booking no longer adds up
    $lines = $payment ? array_filter([
        ($legs->count() > 1 ? 'Departure fares' : 'Fares') => $payment->depart_total,
        'Return fares' => $payment->return_total,
        'Vehicles and cargo' => $legs->sum(fn ($leg) => $leg->cargoLines()->sum('total')),
        ...array_map(fn ($saved) => -$saved, $payment->discountLines()),
        'Service and rebooking fees' => $payment->service_total,
    ], fn ($value) => (float) $value != 0) : [];
    $lines = abs(array_sum($lines) - (float) $payment?->payment_amount) < 0.01 ? $lines : [];
    $method = ['otc' => 'Port ticket office', 'gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'Card'][strtolower((string) $payment?->payment_method)] ?? $payment?->payment_method;

    // The site's buttons: ink on a hard teal edge that it sinks into, and its outlined partner
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content';
    $go = 'flex min-h-14 w-[calc(100%-4px)] items-center justify-center gap-3 rounded-2xl bg-base-content px-5 text-center font-display text-lg font-bold text-base-100 shadow-[4px_4px_0_0_oklch(var(--p))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--p))] active:translate-x-1 active:translate-y-1 active:shadow-none aria-busy:pointer-events-none motion-reduce:transition-none ' . $focus;
    $quiet = 'flex min-h-12 items-center justify-center rounded-2xl border-2 border-base-content/25 px-5 text-center font-semibold transition duration-150 ease-out hover:border-base-content active:scale-[.98] motion-reduce:transition-none ' . $focus;
@endphp

<main class="flex-1 overflow-x-clip bg-base-200">
    <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-20">
        <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
            <h1 class="max-w-4xl font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">Your booking to {{ trim(Str::replaceLast('Port', '', $legs->first()->schedule->arrival_port)) }}</h1>
            <a href="{{ route('booking.manage.show') }}" class="inline-flex min-h-11 items-center rounded font-semibold underline decoration-2 underline-offset-4 hover:decoration-primary {{ $focus }}">Find another booking</a>
        </div>

        <div class="mt-10 space-y-12 lg:mt-14">
            @foreach ($legs as $leg)
            @include('manage.ticket', $legs->count() > 1 ? ['label' => $loop->first ? 'Departure' : 'Return'] : [])
            @endforeach
        </div>

        {{-- Behind the ticket: what was charged, and who we write to --}}
        <div class="mt-14 grid gap-x-16 gap-y-10 lg:grid-cols-2">
            <section aria-labelledby="payment-heading">
                <h2 id="payment-heading" class="font-display text-2xl font-bold tracking-tight">Payment</h2>
                <dl class="mt-4 divide-y divide-base-300 border-y border-base-300">
                    @foreach ($lines as $term => $value)
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">{{ $term }}</dt>
                        <dd class="font-semibold tabular-nums">{{ $value < 0 ? '- ' : '' }}{{ $money(abs($value)) }}</dd>
                    </div>
                    @endforeach
                    <div class="flex items-baseline justify-between gap-4 py-3">
                        <dt class="font-semibold">Total</dt>
                        <dd class="font-display text-2xl font-extrabold tabular-nums">{{ $money($payment?->payment_amount) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Method</dt>
                        <dd class="text-right font-semibold">{{ $method ?: 'Not chosen' }}</dd>
                    </div>
                    @if ($payment?->payment_status === 'Paid' && $payment->payment_date)
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Paid on</dt>
                        <dd class="text-right font-semibold">{{ \Carbon\Carbon::parse($payment->payment_date)->timezone('Asia/Manila')->format('M j, Y') }}</dd>
                    </div>
                    @endif
                </dl>
                @includeIf('manage.discounts', ['leg' => $legs->first(), 'payment' => $payment])
            </section>
            <section aria-labelledby="contact-heading">
                <h2 id="contact-heading" class="font-display text-2xl font-bold tracking-tight">Contact person</h2>
                <dl class="mt-4 divide-y divide-base-300 border-y border-base-300">
                    @foreach (['Name' => $contact->name, 'Email' => $contact->email, 'Mobile number' => $contact->phone, 'Address' => $contact->address, 'Booked on' => $booking->created_at->timezone('Asia/Manila')->format('M j, Y · g:i A')] as $term => $value)
                    @if ($value)
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="shrink-0 text-base-content/70">{{ $term }}</dt>
                        <dd class="min-w-0 break-words text-right font-semibold">{{ $value }}</dd>
                    </div>
                    @endif
                    @endforeach
                </dl>
                <p class="mt-4 text-base-content/70">Something wrong here? <a href="{{ route('contact') }}" class="font-semibold text-base-content underline decoration-2 underline-offset-4 hover:decoration-primary">Write to us</a> with your reference number.</p>
            </section>
        </div>
    </div>
</main>

@livewireScripts
@include('partials.footer')
