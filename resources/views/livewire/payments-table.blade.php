@php
    $filtered = $search !== '' || $status !== '' || $method !== '' || $month !== '';
@endphp
<div class="space-y-6">
    <div>
        <h1 class="font-display text-3xl font-bold tracking-tight">Payments</h1>
        <p class="mt-1 text-base-content/60">Every payment attached to a booking, newest first.</p>
    </div>

    {{-- Totals follow the filters below --}}
    <dl class="grid gap-px overflow-hidden rounded-2xl border border-base-300 bg-base-300 sm:grid-cols-3">
        <div class="bg-base-100 p-5">
            <dt class="text-sm font-medium text-base-content/60">{{ $filtered ? 'Payments found' : 'Payments' }}</dt>
            <dd class="mt-2 font-display text-3xl font-bold leading-none tabular-nums tracking-tight">{{ number_format($payments->total()) }}</dd>
        </div>
        <div class="bg-base-100 p-5">
            <dt class="text-sm font-medium text-base-content/60">Billed, all statuses</dt>
            <dd class="mt-2 font-display text-3xl font-bold leading-none tabular-nums tracking-tight">₱ {{ number_format($total, 2) }}</dd>
        </div>
        <div class="bg-base-100 p-5">
            <dt class="flex items-center gap-2 text-sm font-medium text-base-content/60"><span class="size-2 rounded-full bg-success" aria-hidden="true"></span>Collected, paid only</dt>
            <dd class="mt-2 font-display text-3xl font-bold leading-none tabular-nums tracking-tight">₱ {{ number_format($paidTotal, 2) }}</dd>
        </div>
    </dl>

    <section class="overflow-hidden rounded-2xl border border-base-300 bg-base-100" aria-label="Payments">
        <div class="flex flex-wrap items-center gap-3 border-b border-base-300 p-4">
            @include('admin.components.search', ['placeholder' => 'Reference or amount'])

            <div class="bo-seg" role="group" aria-label="Status">
                <button type="button" wire:click="$set('status', '')" aria-pressed="{{ $status === '' ? 'true' : 'false' }}">All</button>
                @foreach (\App\Livewire\PaymentsTable::STATUSES as $option)
                    <button type="button" wire:click="$set('status', '{{ $option }}')" aria-pressed="{{ $status === $option ? 'true' : 'false' }}">{{ $option === 'Canceled' ? 'Cancelled' : $option }}</button>
                @endforeach
            </div>

            <label class="w-full sm:w-auto">
                <span class="sr-only">Method</span>
                <select wire:model.live="method" class="select w-full sm:w-auto">
                    <option value="">All methods</option>
                    @foreach (\App\Livewire\PaymentsTable::METHODS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="w-full sm:w-auto">
                <span class="sr-only">Month created</span>
                <select wire:model.live="month" class="select w-full sm:w-auto">
                    <option value="">Any month</option>
                    @foreach ($months as $option)
                        <option value="{{ $option->format('Y-m') }}">{{ $option->format('F Y') }}</option>
                    @endforeach
                </select>
            </label>

            @if ($filtered)
                <button type="button" wire:click="clearFilters" class="btn btn-ghost btn-sm">Clear</button>
            @endif
            <span wire:loading class="loading loading-spinner loading-sm text-primary" role="status" aria-label="Loading"></span>
        </div>

        @if ($payments->isEmpty())
            @if ($filtered)
                @include('admin.components.empty', ['title' => 'No payments match these filters', 'text' => 'Try another status, method or month, or search by booking reference.', 'action' => 'Clear filters', 'click' => 'clearFilters'])
            @else
                @include('admin.components.empty', ['title' => 'No payments yet', 'text' => 'A payment is recorded as soon as a booking is made, online or at the counter.', 'action' => 'Add a booking', 'href' => route($scope . '.booking.add')])
            @endif
        @else
            <div class="overflow-x-auto transition-opacity duration-150" wire:loading.class="opacity-50">
                <table class="bo-stack table">
                    <thead>
                        <tr>
                            <th scope="col">Booking</th>
                            <th scope="col" class="text-right">Amount</th>
                            <th scope="col">Method</th>
                            <th scope="col">Created</th>
                            <th scope="col">Paid on</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr wire:key="payment-{{ $payment->id }}">
                                <td>
                                    <div>
                                        @forelse ($payment->bookings as $booking)
                                            <a href="{{ route($scope . '.booking.edit', ['booking' => $booking->id]) }}" class="link-hover link block font-semibold">{{ $booking->reference_number }}</a>
                                        @empty
                                            <span class="font-semibold text-base-content/60">No booking</span>
                                        @endforelse
                                        @if ($payment->paymongo_id)
                                            <span class="block break-all text-xs text-base-content/60" title="Gateway reference">{{ $payment->paymongo_id }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="Amount" class="whitespace-nowrap text-right font-semibold tabular-nums sm:text-right">₱ {{ number_format($payment->payment_amount, 2) }}</td>
                                <td data-label="Method" class="whitespace-nowrap">{{ \App\Livewire\PaymentsTable::methodLabel($payment->payment_method) }}</td>
                                <td data-label="Created" class="whitespace-nowrap text-base-content/70">{{ $payment->created_at?->format('M j, Y · g:i A') }}</td>
                                <td data-label="Paid on" class="whitespace-nowrap">
                                    @if ($payment->payment_date)
                                        {{ \Carbon\Carbon::parse($payment->payment_date)->format('M j, Y') }}
                                    @else
                                        <span class="text-base-content/50">Not yet</span>
                                    @endif
                                </td>
                                <td data-label="Status">@include('admin.components.status', ['status' => $payment->payment_status])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @include('livewire.fleet.pagination', ['paginator' => $payments])
    </section>
</div>
