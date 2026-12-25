{{-- The rebooking fee, and what it comes to with each online payment method --}}
<div x-data="{
    fee: @js((string) old('rebooking_fee', number_format($rebooking, 2, '.', ''))),
    method: 'gcash',
    charges: @js($charges),
    names: @js($methods),
    peso(n) { return '₱ ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
    get amount() { return Math.max(0, parseFloat(this.fee) || 0) },
    get charge() { return Math.round(this.amount * this.charges[this.method] * 100) / 100 },
}">
    <div class="{{ $card }} grid gap-8 xl:grid-cols-2 xl:gap-12">
        <form action="{{ route('admin.update.fee') }}" method="POST" class="grid content-start gap-5" x-on:submit="dirty = false" x-effect="dirty = amount !== @js($rebooking)">
            @csrf
            <x-bo.number name="rebooking_fee" label="Rebooking fee" :value="number_format($rebooking, 2, '.', '')" min="0" max="999999.99" step="0.01" prefix="₱" required
                hint="Per booking, however many passengers it has. Enter 0 to let customers rebook for free." x-model="fee" />
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <button type="submit" class="btn btn-primary">Save fee</button>
                <p class="text-sm font-semibold" role="status" x-text="dirty ? 'Not saved yet' : ''"></p>
            </div>
        </form>

        <div>
            <h3 class="font-display text-xl font-bold">What the customer pays</h3>
            <div class="mt-3 flex flex-wrap gap-2" role="group" aria-label="Payment method">
                @foreach (array_intersect_key($methods, $charges) as $key => $name)
                    <button type="button" x-on:click="method = '{{ $key }}'" :aria-pressed="method === '{{ $key }}'" aria-pressed="{{ $key === 'gcash' ? 'true' : 'false' }}"
                        class="min-h-11 rounded-xl border-2 border-base-300 px-4 text-sm font-semibold transition duration-150 ease-out hover:border-base-content/50 active:scale-[.97] aria-pressed:border-base-content motion-reduce:transition-none {{ $focus }}">{{ $name }}</button>
                @endforeach
            </div>
            <dl class="mt-4 tabular-nums">
                <div class="flex justify-between gap-4 border-b border-base-300 py-3">
                    <dt class="text-base-content/70">Rebooking fee</dt>
                    <dd class="font-semibold" x-text="peso(amount)">{{ $peso($rebooking) }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b-2 border-dashed border-base-300 py-3">
                    <dt class="text-base-content/70"><span x-text="names[method]">GCash</span> charge, <span x-text="Math.round(charges[method] * 10000) / 100">{{ $charges['gcash'] * 100 }}</span>%</dt>
                    <dd class="font-semibold" x-text="peso(charge)">{{ $peso($rebooking * $charges['gcash']) }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4 pt-4">
                    <dt class="font-semibold">Total</dt>
                    <dd class="font-display text-4xl font-extrabold tracking-tight" x-text="peso(amount + charge)">{{ $peso($rebooking * (1 + $charges['gcash'])) }}</dd>
                </div>
            </dl>
            <p class="mt-4 font-semibold tabular-nums" x-show="dirty" x-cloak>Now {{ $peso($rebooking) }}, becomes <span x-text="peso(amount)"></span> when you save.</p>
            <p class="mt-4 text-sm text-base-content/60">The charge of each method is set under <a class="font-semibold text-base-content underline underline-offset-4 {{ $focus }}" href="{{ route('admin.settings', 'payments') }}">Payments</a>. Moving a booking at the counter adds no charge.</p>
        </div>
    </div>
</div>
