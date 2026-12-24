@include('partials.header')

@include('components.navigation')

@php
    $rebookFee = (float) $fee->rebooking_fee;
    $methodLabels = ['gcash' => 'GCash', 'paymaya' => 'PayMaya', 'grab_pay' => 'GrabPay', 'card' => 'Credit or debit card'];
@endphp

<main class="flex-1 bg-base-200">
    <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-20">
        @include('partials.flash')

        @if ($errors->any())
        <div role="alert" class="alert alert-error mb-8">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <div class="grid gap-10 lg:grid-cols-12">
            <div class="lg:col-span-5">
                <h1 class="font-display text-4xl font-extrabold leading-tight tracking-tight lg:text-5xl">Rebooking payment</h1>
                <p class="mt-4 max-w-md text-lg text-base-content/70">Check your new trip, then pay the rebooking fee to confirm it. Your booking does not change until the payment is confirmed.</p>

                {{-- New trip --}}
                <img src="{{ asset('ferries/' . ($schedule->ferries->image ?: 'default.png')) }}" alt="{{ $schedule->ferries->name }}" class="mt-8 aspect-[16/9] w-full max-w-md rounded-xl border border-base-300 object-cover">
                <dl class="mt-4 max-w-md divide-y divide-base-300 border-y border-base-300">
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Vessel</dt>
                        <dd class="font-semibold">{{ $schedule->ferries->name }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Origin</dt>
                        <dd class="font-semibold">{{ $schedule->departure_port }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Destination</dt>
                        <dd class="font-semibold">{{ $schedule->arrival_port }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Departure</dt>
                        <dd class="text-right font-semibold">{{ \Carbon\Carbon::parse($schedule->departure_date . ' ' . $schedule->departure_time)->format('M j, Y · g:i A') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Arrival</dt>
                        <dd class="text-right font-semibold">{{ \Carbon\Carbon::parse($schedule->arrival_date . ' ' . $schedule->arrival_time)->format('M j, Y · g:i A') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Passengers</dt>
                        <dd class="font-semibold">{{ count($booking->passengers) }}</dd>
                    </div>
                </dl>
            </div>

            <div class="lg:col-span-7">
                @if ($booking->status !== 'Paid')
                <div role="alert" class="alert alert-warning">
                    <span>Only paid bookings can be rebooked. This booking is {{ strtolower($booking->status) }}.</span>
                </div>
                <a href="{{ route('booking.manage.show') }}" class="btn btn-outline mt-6">Back to manage booking</a>
                @else
                <form method="POST" action="{{ route('booking.rebook.payment-process', ['booking' => $booking->id, 'schedule' => $schedule->id]) }}" class="rounded-box border border-base-300 bg-base-100 p-6 lg:p-8">
                    @csrf
                    <input type="hidden" name="reference" value="{{ $booking->reference_number }}">

                    <fieldset>
                        <legend class="font-display text-xl font-bold">Payment method</legend>
                        <p class="mt-1 text-sm text-base-content/70">The service charge depends on the method you choose.</p>
                        <div class="mt-4 divide-y divide-base-300 border-y border-base-300">
                            @foreach (config('services.payment.fees') as $method => $rate)
                            <label class="flex cursor-pointer items-center gap-4 px-2 py-3 hover:bg-base-300/50 has-[:checked]:bg-base-300">
                                <input type="radio" name="payment_method" value="{{ $method }}" class="radio radio-primary" @checked(old('payment_method', 'gcash') === $method) />
                                <span class="flex-1 font-semibold">{{ $methodLabels[$method] ?? ucfirst($method) }}</span>
                                <span class="text-sm text-base-content/70">{{ rtrim(rtrim(number_format($rate * 100, 2), '0'), '.') }}% service charge</span>
                            </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <dl class="mt-8">
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-base-content/70">Rebooking fee</dt>
                            <dd id="rebook_fee" class="font-semibold">₱ {{ number_format($rebookFee, 2) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-base-content/70">Service charge</dt>
                            <dd id="service_charge" class="font-semibold" aria-live="polite"></dd>
                        </div>
                        <div class="mt-2 flex items-baseline justify-between gap-4 border-t border-base-300 pt-4">
                            <dt class="font-semibold">Total</dt>
                            <dd id="total_amount" class="font-display text-3xl font-extrabold tracking-tight" aria-live="polite"></dd>
                        </div>
                    </dl>

                    <button type="submit" class="btn btn-accent btn-lg mt-8 w-full">Proceed to payment</button>
                </form>
                @endif
            </div>
        </div>
    </div>
</main>

<script type="module">
    const fee = @json($rebookFee);
    // The same rates the server charges (PaymentGateway::serviceCharge reads this config)
    const rates = @json(config('services.payment.fees'));
    const peso = (amount) => '₱ ' + amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function updateTotal() {
        const method = $('input[name="payment_method"]:checked').val();
        const serviceCharge = Math.round((fee * (rates[method] ?? 0) + Number.EPSILON) * 100) / 100;

        $('#service_charge').text(peso(serviceCharge));
        $('#total_amount').text(peso(fee + serviceCharge));
    }

    $('input[name="payment_method"]').on('change', updateTotal);
    updateTotal();
</script>

@include('partials.footer')
