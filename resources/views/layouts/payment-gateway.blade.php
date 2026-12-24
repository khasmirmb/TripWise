@php
    // Totals come from PaymentController (fares read from the database); the service
    // charge depends on the method picked and is worked out again by the server on submit
    $amount = $dep_total + $ret_total + $cargo_total - $totalDiscount;
    $method = old('payment_method', 'counter');
    $charge = round($amount * ($fees[$method] ?? 0), 2);
    $methods = ['counter' => 'Over the counter', 'gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'Credit or debit card'];
@endphp

<form id="payment-form" method="post" action="{{ route('booking.payment.process') }}" class="card border border-base-300 bg-base-100 lg:sticky lg:top-24">
    @csrf
    <div class="card-body gap-5 p-4 sm:p-6">
        <h2 class="card-title font-display">Payment</h2>

        @if ($errors->any())
            <div role="alert" class="alert alert-error">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (session('error'))
            <div role="alert" class="alert alert-error">{{ session('error') }}</div>
        @endif
        @if (session('success') || session('status'))
            <div role="alert" class="alert alert-success">{{ session('success') ?? session('status') }}</div>
        @endif

        <fieldset class="space-y-2">
            <legend class="mb-2 text-sm font-semibold">Payment method</legend>
            @foreach ($methods as $value => $name)
                <label class="flex cursor-pointer items-center gap-3 rounded-box border border-base-300 p-3 transition-colors has-[:checked]:border-primary has-[:checked]:bg-primary/10">
                    <input type="radio" name="payment_method" value="{{ $value }}" class="radio radio-primary" @checked($method === $value)>
                    <span>
                        <span class="block font-medium">{{ $name }}</span>
                        <span class="block text-sm text-base-content/70">
                            {{ $value === 'counter' ? 'Pay at the port ticket office. No service charge.' : (($fees[$value] ?? 0) * 100) . '% service charge' }}
                        </span>
                    </span>
                </label>
            @endforeach
        </fieldset>

        <dl class="space-y-2 border-t border-base-300 pt-4 text-sm">
            <div class="flex items-center justify-between">
                <dt class="text-base-content/70">Passengers</dt>
                <dd class="font-medium">{{ $count_passenger }}</dd>
            </div>
            <div class="flex items-center justify-between">
                <dt class="text-base-content/70">Departure fare</dt>
                <dd class="font-medium">₱ {{ number_format($dep_total, 2) }}</dd>
            </div>
            @if (!is_null($return_date))
                <div class="flex items-center justify-between">
                    <dt class="text-base-content/70">Return fare</dt>
                    <dd class="font-medium">₱ {{ number_format($ret_total, 2) }}</dd>
                </div>
            @endif
            @if ($cargo_total > 0)
                <div class="flex items-center justify-between">
                    <dt class="text-base-content/70">Vehicles and cargo</dt>
                    <dd class="font-medium">₱ {{ number_format($cargo_total, 2) }}</dd>
                </div>
            @endif
            @if ($totalDiscount > 0)
                <div class="flex items-center justify-between">
                    <dt class="text-base-content/70">Discount</dt>
                    <dd class="font-medium">- ₱ {{ number_format($totalDiscount, 2) }}</dd>
                </div>
            @endif
            <div class="flex items-center justify-between">
                <dt class="text-base-content/70">Service charge</dt>
                <dd id="service_charge" class="font-medium">₱ {{ number_format($charge, 2) }}</dd>
            </div>
            <div class="flex items-center justify-between border-t border-base-300 pt-3">
                <dt class="text-base font-medium">Amount due</dt>
                <dd id="total_amount" class="font-display text-2xl font-bold" aria-live="polite">₱ {{ number_format($amount + $charge, 2) }}</dd>
            </div>
        </dl>

        <button type="submit" class="btn btn-accent btn-block">Confirm booking</button>
        <p class="text-sm text-base-content/70">Online methods continue to the payment page. Over-the-counter bookings stay pending until paid at the port.</p>
        <a href="{{ route('booking.passenger.show') }}" class="btn btn-ghost btn-sm btn-block">Edit passenger details</a>
    </div>
</form>

<script>
    // Shows the service charge of the selected method; rates come from config('services.payment.fees')
    (function () {
        const fees = @json($fees), amount = @json((float) $amount);
        const form = document.getElementById('payment-form');
        const peso = (n) => '₱ ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function sync() {
            const charge = Math.round(amount * (fees[form.elements.payment_method.value] ?? 0) * 100) / 100;
            document.getElementById('service_charge').textContent = peso(charge);
            document.getElementById('total_amount').textContent = peso(amount + charge);
        }

        form.addEventListener('change', sync);
        sync();
    })();
</script>
