@php
    $table = \App\Livewire\PaymentsTable::class;
    $peso = fn ($amount) => '₱' . number_format((float) $amount, 2);
    $date = fn ($day) => \Carbon\Carbon::parse($day)->format('M j, Y');

    [$first, $last] = $days;
    $filtered = $search !== '' || $status !== '' || $method !== '' || $from !== '' || $to !== '';
    $isToday = [$first, $last] === [$today->toDateString(), $today->toDateString()];
    $period = match (true) {
        $first === '' && $last === '' => 'on all dates',
        $isToday => 'today',
        $first === $last => 'on ' . $date($first),
        $first === '' => 'up to ' . $date($last),
        $last === '' => 'since ' . $date($first),
        default => $date($first) . ' to ' . $date($last),
    };

    // The figures double as shortcuts: the open one wears the hard ink edge of the public vessel picker
    $cards = [
        ['Collected today', $todayTotal, $today->format('l, F j'), "showDays('{$today->toDateString()}', '{$today->toDateString()}', 'Paid')", $isToday && $status === 'Paid'],
        ['Collected in ' . $today->format('F'), $monthTotal, 'The whole month so far', "showDays('{$thisMonth[0]}', '{$thisMonth[1]}', 'Paid')", $days === $thisMonth && $status === 'Paid'],
        ['Still owed', $owed, $lapsed > 0 ? 'Another ' . $peso($lapsed) . ' ran out of time unpaid' : 'Unpaid bookings that still hold their places', "\$set('status', 'Pending')", $status === 'Pending'],
        ['Refunds to make', $refunds->amount, $refunds->payments > 0 ? $refunds->payments . ' ' . Str::plural('payment', $refunds->payments) . ' to send back, not counted as collected' : 'Nothing to send back', "\$set('status', 'Refund due')", $status === 'Refund due'],
    ];
    $most = max(1, $methods->max('amount') ?? 0);
    $cell = 'text-sm leading-5 max-xl:block max-xl:!p-0 xl:!px-3 xl:!py-1.5';
@endphp
<div class="space-y-4" x-data="{ refund: {} }">
    @include('livewire.fleet.flash')

    <div class="grid grid-cols-2 gap-3 pr-1 sm:gap-4 xl:grid-cols-4" role="group" aria-label="Quick views">
        @foreach ($cards as [$label, $amount, $note, $click, $open])
            <button type="button" wire:key="card-{{ $loop->index }}" wire:click="{{ $click }}" aria-pressed="{{ $open ? 'true' : 'false' }}"
                class="flex min-w-0 flex-col rounded-xl border-2 bg-base-100 px-3.5 py-2.5 text-left transition duration-150 ease-out active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transition-none motion-reduce:active:scale-100
                    {{ $open ? 'border-base-content [box-shadow:4px_4px_0_0_oklch(var(--bc))]' : 'border-base-300 hover:border-base-content/50' }}">
                <span class="text-sm font-semibold">{{ $label }}</span>
                <span class="whitespace-nowrap font-display text-lg font-extrabold leading-tight tracking-tight tabular-nums sm:text-2xl">{{ $peso($amount) }}</span>
                <span class="mt-0.5 text-xs leading-4 text-base-content/70">{{ $note }}</span>
            </button>
        @endforeach
    </div>

    {{-- What came in on the chosen days, and how; a method is also a filter --}}
    <section class="grid gap-x-6 gap-y-3 rounded-2xl border border-base-300 bg-base-100 p-3 xl:grid-cols-[15rem_minmax(0,1fr)] xl:items-center" aria-label="Collected by method" title="All figures follow your search and method. This one and what is owed also follow the days you pick.">
        <div class="px-1.5">
            <h2 class="text-sm font-semibold">Collected {{ $period }}</h2>
            <p class="whitespace-nowrap font-display text-2xl font-extrabold leading-tight tracking-tight tabular-nums">{{ $peso($collected['amount']) }}</p>
            <p class="text-xs leading-4 text-base-content/70">
                From {{ number_format($collected['payments']) }} paid {{ Str::plural('booking payment', $collected['payments']) }}{{ $method !== '' ? ' with ' . $table::methodLabel($method) : '' }}
            </p>
        </div>

        <ul class="grid grid-cols-2 gap-1 sm:grid-cols-3 xl:grid-cols-5">
            @foreach ($table::METHODS as $value => $label)
                @php $sum = $methods[$value] ?? ['payments' => 0, 'amount' => 0]; @endphp
                <li wire:key="method-{{ $value }}">
                    <button type="button" wire:click="$set('method', '{{ $method === $value ? '' : $value }}')" aria-pressed="{{ $method === $value ? 'true' : 'false' }}" aria-label="{{ $label }}, {{ $peso($sum['amount']) }}, {{ $sum['payments'] }} paid"
                        class="w-full rounded-xl border-2 px-2.5 py-1.5 text-left transition duration-150 ease-out active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary motion-reduce:transition-none motion-reduce:active:scale-100
                            {{ $method === $value ? 'border-base-content' : 'border-transparent hover:border-base-content/50' }}">
                        <span class="flex items-baseline justify-between gap-2 text-xs"><span class="truncate font-semibold">{{ $label }}</span><span class="shrink-0 tabular-nums text-base-content/70">{{ number_format($sum['payments']) }}</span></span>
                        <span class="block whitespace-nowrap font-semibold tabular-nums">{{ $peso($sum['amount']) }}</span>
                        <span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-base-300">
                            <span class="block h-full rounded-full bg-primary transition-[width] duration-300 ease-out motion-reduce:transition-none" style="width: {{ round($sum['amount'] / $most * 100, 1) }}%"></span>
                        </span>
                    </button>
                </li>
            @endforeach
        </ul>
    </section>

    <div>
        <div class="flex flex-wrap items-end gap-x-3 gap-y-2">
            <x-bo.date name="from" label="From day" wire:model.live="from" :max="$last ?: null" class="min-w-0 flex-1 basis-36 sm:w-44 sm:flex-none" />
            <x-bo.date name="to" label="To day" wire:model.live="to" :min="$first ?: null" class="min-w-0 flex-1 basis-36 sm:w-44 sm:flex-none" />
            <x-bo.select name="status" label="Status" wire:model.live="status" :options="$table::STATUSES" placeholder="Any status" class="w-full sm:w-44" />
            <div class="flex min-h-11 flex-wrap items-center gap-2">
                @foreach ([
                    'Yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
                    'Last 7 days' => [$today->copy()->subDays(6), $today],
                    'Last month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
                ] as $label => [$start, $end])
                    @php $open = $days === [$start->toDateString(), $end->toDateString()]; @endphp
                    <button type="button" wire:key="days-{{ $loop->index }}" wire:click="showDays('{{ $start->toDateString() }}', '{{ $end->toDateString() }}', @js($status))" aria-pressed="{{ $open ? 'true' : 'false' }}"
                        class="min-h-11 rounded-xl border-2 px-3.5 text-sm font-semibold transition duration-150 ease-out active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transition-none motion-reduce:active:scale-100 {{ $open ? 'border-base-content' : 'border-base-300 hover:border-base-content/50' }}">{{ $label }}</button>
                @endforeach
                @if ($filtered)
                    <button type="button" wire:click="clearFilters" class="btn btn-ghost btn-sm">Clear filters</button>
                @endif
            </div>
        </div>

        <div class="bo-bar">
            @include('admin.components.search', ['placeholder' => 'Reference, name or amount'])
            <span wire:loading.delay class="loading loading-spinner loading-sm text-primary" role="status" aria-label="Loading"></span>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 max-sm:w-full max-sm:justify-between sm:ml-auto">
                @include('livewire.fleet.pagination', ['paginator' => $payments, 'compact' => true])
                <button type="button" wire:click="export" wire:loading.attr="disabled" wire:target="export" class="btn btn-outline btn-sm" @disabled($payments->total() === 0) aria-label="Download {{ number_format($payments->total()) }} payments as CSV">
                    <span wire:loading.remove wire:target="export">@include('livewire.fleet.icon', ['name' => 'download', 'class' => 'size-5'])</span>
                    <span wire:loading wire:target="export" class="loading loading-spinner loading-sm"></span>
                    <span><span class="max-sm:hidden">Download </span>CSV</span>
                </button>
            </div>
        </div>

        <section class="rounded-2xl border border-base-300 bg-base-100 [overflow:clip]" aria-label="Ledger" data-list>
        @if ($payments->isEmpty())
            @if ($filtered)
                <x-bo.empty class="m-4 lg:m-6" title="No payments match these filters" text="Try other days, another status or method, or search by booking reference.">
                    <button type="button" wire:click="clearFilters" class="btn btn-outline">Clear filters</button>
                </x-bo.empty>
            @else
                <x-bo.empty class="m-4 lg:m-6" title="No payments yet" text="A payment is recorded as soon as a booking is made, online or at the counter.">
                    @can('bookings')
                        <a href="{{ route('admin.booking.add') }}" class="btn btn-outline">Add a booking</a>
                    @endcan
                </x-bo.empty>
            @endif
        @else
            {{-- From 1400px everything fits: no sideways scroll, so the column names can stay under the search bar --}}
            <div class="overflow-x-auto transition-opacity duration-150 min-[1400px]:overflow-visible min-[1400px]:[&_th]:!top-32" wire:loading.class="opacity-50">
                <table class="table w-full max-xl:block">
                    <caption class="sr-only">Payments, newest first</caption>
                    <thead class="max-xl:sr-only">
                        <tr>
                            <th scope="col" class="!px-3 !py-3 xl:!pl-6">Date and method</th>
                            <th scope="col" class="!px-3 !py-3">Booking</th>
                            <th scope="col" class="!px-3 !py-3">Contact and route</th>
                            <th scope="col" class="!px-3 !py-3 text-right">Fares</th>
                            <th scope="col" class="!px-3 !py-3 text-right">Discount, service</th>
                            <th scope="col" class="!px-3 !py-3 text-right">Total</th>
                            <th scope="col" class="!px-3 !py-3 xl:!pr-6">Status</th>
                        </tr>
                    </thead>
                    <tbody class="max-xl:block">
                        @foreach ($payments as $payment)
                            @php
                                $fares = $payment->depart_total + $payment->return_total;
                                $cargo = $table::cargo($payment);
                                $day = $table::day($payment);
                            @endphp
                            {{-- Under 1280px a line folds: booking and total, then day with method and status, then what the total is made of --}}
                            <tr wire:key="payment-{{ $payment->id }}" class="max-xl:grid max-xl:grid-cols-[minmax(0,1fr)_auto] max-xl:items-center max-xl:gap-x-4 max-xl:gap-y-1 max-xl:p-4 max-xl:py-3">
                                <td class="{{ $cell }} whitespace-nowrap max-xl:order-4 xl:!pl-6">
                                    <span class="font-semibold xl:block">{{ $day->format('M j, Y') }}</span><span class="xl:hidden">,</span>
                                    <span class="text-base-content/70 xl:block" @if ($payment->paymongo_id) title="Gateway reference {{ $payment->paymongo_id }}" @endif>{{ $table::methodLabel($payment->payment_method) }}</span>
                                </td>
                                <td class="{{ $cell }} max-xl:order-1 xl:whitespace-nowrap">
                                    @forelse ($payment->bookings as $booking)
                                        @can('bookings')
                                            <a href="{{ route('admin.booking.edit', ['booking' => $booking->id]) }}" class="link-hover link block font-bold focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary max-xl:py-1.5">{{ $booking->reference_number }}</a>
                                        @else
                                            <span class="block font-bold">{{ $booking->reference_number }}</span>
                                        @endcan
                                    @empty
                                        <span class="font-semibold text-base-content/60">No booking</span>
                                    @endforelse
                                </td>
                                <td class="{{ $cell }} max-xl:order-3 max-xl:col-span-2 xl:w-full xl:min-w-48">
                                    <span class="block break-words font-medium">{{ $payment->bookings->first()?->contactPerson?->name }}</span>
                                    <span class="block text-xs leading-5 text-base-content/60">{{ $table::route($payment) }}</span>
                                </td>
                                <td class="{{ $cell }} whitespace-nowrap tabular-nums max-xl:!hidden xl:text-right">
                                    {{ $peso($fares) }}
                                    @if ($cargo > 0)
                                        <span class="block text-base-content/60">+{{ $peso($cargo) }} cargo</span>
                                    @endif
                                </td>
                                <td class="{{ $cell }} whitespace-nowrap tabular-nums max-xl:!hidden xl:text-right">
                                    <span class="{{ $payment->discount_total > 0 ? '' : 'text-base-content/60' }} block">{{ $payment->discount_total > 0 ? '−' . $peso($payment->discount_total) : 'No discount' }}</span>
                                    <span class="{{ $payment->service_total > 0 ? '' : 'text-base-content/60' }} block">{{ $payment->service_total > 0 ? '+' . $peso($payment->service_total) : 'No charge' }}</span>
                                </td>
                                <td class="{{ $cell }} whitespace-nowrap text-right !text-base font-bold tabular-nums max-xl:order-2">{{ $peso($payment->payment_amount) }}</td>
                                <td class="{{ $cell }} max-xl:order-5 max-xl:text-right xl:!pr-6">@include('admin.components.status', ['status' => $payment->payment_status])</td>
                                @if ($cargo > 0 || $payment->discount_total > 0 || $payment->service_total > 0)
                                    <td class="order-6 col-span-2 !p-0 text-sm tabular-nums text-base-content/60 xl:hidden">{{ collect(['Fares ' . $peso($fares), $cargo > 0 ? 'cargo ' . $peso($cargo) : null, $payment->discount_total > 0 ? 'discount −' . $peso($payment->discount_total) : null, $payment->service_total > 0 ? 'service charge ' . $peso($payment->service_total) : null])->filter()->join(', ') }}</td>
                                @endif
                            </tr>
                            @if (in_array($payment->payment_status, ['Refund due', 'Refunded']))
                                <tr wire:key="refund-{{ $payment->id }}" class="max-xl:block">
                                    <td colspan="7" class="max-xl:block max-xl:!p-4 max-xl:!pt-0 xl:!px-6 xl:!pb-3 xl:!pt-1">
                                        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 rounded-xl border-l-4 bg-base-200 px-4 py-2.5 {{ $payment->payment_status === 'Refund due' ? 'border-warning' : 'border-base-300' }}">
                                            <div class="min-w-0 max-w-3xl">
                                                <p class="font-semibold">{{ $payment->payment_status === 'Refund due' ? 'Why it has to go back' : 'Why it went back' }}</p>
                                                <p class="mt-0.5 text-base-content/70">{{ $payment->reason }}</p>
                                                @if ($payment->received > 0 && $payment->payment_amount == 0)
                                                    <p class="mt-0.5 text-base-content/70">The gateway took {{ number_format($payment->received, 2) }} in another currency, so it is not in the peso figures.</p>
                                                @endif
                                            </div>
                                            @if ($payment->payment_status === 'Refund due' && Gate::allows('refunds'))
                                                <button type="button" class="btn btn-outline btn-sm"
                                                    x-on:click="refund = @js(['id' => $payment->id, 'amount' => $peso($payment->payment_amount), 'who' => $payment->bookings->first()?->contactPerson?->name ?? 'the customer', 'reference' => $payment->paymongo_id]); document.getElementById('mark-refunded').showModal()">Mark refunded</button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Sums of the whole filtered ledger, not only this page of it --}}
            <dl class="flex flex-wrap gap-x-12 gap-y-5 border-t-2 border-base-content p-4 lg:p-6">
                @foreach ($totals->sortBy(fn ($sum, $key) => array_search($key, array_keys($table::STATUSES))) as $key => $sum)
                    <div wire:key="total-{{ $key }}">
                        <dt class="text-sm text-base-content/60">{{ $table::STATUSES[$key] ?? $key }}, {{ number_format($sum->payments) }} {{ Str::plural('payment', $sum->payments) }}</dt>
                        <dd class="mt-1 break-words font-display text-xl font-bold tabular-nums lg:text-2xl">{{ $peso($sum->amount) }}</dd>
                        @if ($sum->discount > 0 || $sum->service > 0)
                            <dd class="mt-1 text-sm tabular-nums text-base-content/60">{{ collect([$sum->discount > 0 ? 'after ' . $peso($sum->discount) . ' discounts' : null, $sum->service > 0 ? 'with ' . $peso($sum->service) . ' service charges' : null])->filter()->join(', ') }}</dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        @endif

        @include('livewire.fleet.pagination', ['paginator' => $payments])
        </section>
    </div>

    @can('refunds')
    <x-bo.dialog id="mark-refunded" title="Has the money been sent back?">
        <p class="text-base-content/70"><strong class="text-base-content" x-text="refund.amount"></strong> for <span x-text="refund.who"></span><span x-show="refund.reference">, gateway reference <span class="break-all" x-text="refund.reference"></span></span>.</p>
        <p class="mt-3 text-base-content/70">This only records the refund, it does not send any money. It cannot be undone here.</p>
        <div class="mt-6 flex flex-wrap justify-end gap-3">
            <button type="button" class="btn btn-outline" x-on:click="$el.closest('dialog').close()">Not yet</button>
            <button type="button" class="btn btn-primary" x-on:click="$wire.markRefunded(refund.id); $el.closest('dialog').close()">Yes, mark refunded</button>
        </div>
    </x-bo.dialog>
    @endcan
</div>
