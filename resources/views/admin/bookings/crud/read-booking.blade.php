{{-- Booking sheet, one per row of the bookings table. wire:ignore.self keeps it open while the table polls.
     Expects $booking, $schedule, $departs (Carbon), $scope and the $tag classes of the table. --}}
@php
    $payment = $booking->payment;
    $arrives = \Carbon\Carbon::parse($schedule->arrival_date . ' ' . $schedule->arrival_time);
    $cargo = $booking->cargoLines();
    $money = fn ($amount) => '₱ ' . number_format((float) $amount, 2);

    // Lines of the payment as they were stored; only the ones that carry an amount are listed
    $lines = array_filter([
        'Departure fare' => (float) $payment->depart_total,
        'Return fare' => (float) $payment->return_total,
        'Vehicles and cargo' => (float) $cargo->sum('total'),
        'Fees' => (float) $payment->service_total,
        'Discount' => -1 * (float) $payment->discount_total,
    ]);
@endphp
<dialog id="booking-read{{ $booking->id }}" class="modal text-left" wire:ignore.self>
    <div class="modal-box w-11/12 max-w-3xl">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-sm text-base-content/60">Booking reference</p>
                <h3 class="break-all font-display text-2xl font-bold tracking-tight tabular-nums">{{ $booking->reference_number }}</h3>
                <p class="mt-1 text-sm text-base-content/60">Booked {{ $booking->created_at?->format('M j, Y · g:i A') }}</p>
            </div>
            @include('admin.components.status', ['status' => $booking->status])
        </div>

        {{-- The sailing, laid out like the ticket --}}
        <div class="mt-5 rounded-xl border border-base-300">
            <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3 p-4">
                <div>
                    <p class="text-xs text-base-content/60">From</p>
                    <p class="font-display text-lg font-bold leading-tight">{{ $schedule->departure_port }}</p>
                    <p class="mt-2 font-display text-xl font-bold leading-none tabular-nums">{{ $departs->format('g:i A') }}</p>
                    <p class="mt-1 text-sm text-base-content/70">{{ $departs->format('D, M j, Y') }}</p>
                </div>
                @include('livewire.fleet.icon', ['name' => 'arrow', 'class' => 'size-6 text-base-content/40'])
                <div class="text-right">
                    <p class="text-xs text-base-content/60">To</p>
                    <p class="font-display text-lg font-bold leading-tight">{{ $schedule->arrival_port }}</p>
                    <p class="mt-2 font-display text-xl font-bold leading-none tabular-nums">{{ $arrives->format('g:i A') }}</p>
                    <p class="mt-1 text-sm text-base-content/70">{{ $arrives->format('D, M j, Y') }}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-dashed border-base-300 px-4 py-3 text-sm">
                <img src="{{ asset('ferries/' . ($schedule->ferries->image ?: 'default.png')) }}" alt="" loading="lazy" class="h-10 w-16 rounded-md object-cover">
                <div class="min-w-0">
                    <p class="font-semibold">{{ $schedule->ferries->name }}</p>
                    <p class="tabular-nums text-base-content/60">Sailing {{ $schedule->schedule_number }}</p>
                </div>
                <span class="{{ $tag }} ml-auto">{{ $booking->trip_type }}</span>
                @include('admin.components.status', ['status' => $schedule->schedule_status])
            </div>
        </div>

        <div class="mt-5">
            <h4 class="font-display text-base font-semibold">Passengers <span class="font-sans text-sm font-normal text-base-content/60">{{ $booking->passengers->count() }}</span></h4>
            <ul class="mt-2 divide-y divide-base-300 rounded-xl border border-base-300">
                @forelse ($booking->passengers as $passenger)
                    <li class="flex items-center gap-3 px-4 py-2.5">
                        <span class="grid size-7 shrink-0 place-items-center rounded-lg bg-base-200 text-xs font-semibold tabular-nums" aria-hidden="true">{{ $loop->iteration }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ ucfirst($passenger->first_name) . ' ' . ucfirst(substr((string) $passenger->middle_name, 0, 1)) . ' ' . ucfirst($passenger->last_name) }}</p>
                            <p class="text-xs text-base-content/60">{{ $passenger->gender }}{{ $passenger->birthdate ? ', born ' . \Carbon\Carbon::parse($passenger->birthdate)->format('M j, Y') : '' }}</p>
                        </div>
                        <span class="{{ $tag }}">{{ $passenger->accommodation }}</span>
                        @if ($passenger->seat)
                            <span class="w-16 shrink-0 text-right"><span class="block text-xs text-base-content/60">Seat</span><span class="font-display text-base font-bold leading-none tabular-nums">{{ $passenger->seat->seat_number }}</span></span>
                        @else
                            <span class="w-16 shrink-0 text-right text-xs text-base-content/60">No seat yet</span>
                        @endif
                    </li>
                @empty
                    <li class="px-4 py-3 text-sm text-base-content/70">No passengers.</li>
                @endforelse
            </ul>
        </div>

        @if ($cargo->isNotEmpty())
            <div class="mt-5">
                <h4 class="font-display text-base font-semibold">Vehicles and cargo</h4>
                <ul class="mt-2 divide-y divide-base-300 rounded-xl border border-base-300">
                    @foreach ($cargo as $line)
                        <li class="flex items-baseline gap-3 px-4 py-2.5 text-sm">
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">{{ $line->name }} <span class="font-normal tabular-nums text-base-content/60">× {{ $line->quantity }}</span></p>
                                @if ($line->details)
                                    <p class="break-words text-xs text-base-content/60">{{ $line->details }}</p>
                                @endif
                            </div>
                            <span class="whitespace-nowrap font-semibold tabular-nums">{{ $money($line->total) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="mt-5 grid gap-5 sm:grid-cols-2">
            <div>
                <h4 class="font-display text-base font-semibold">Contact</h4>
                <dl class="mt-2 space-y-1.5 text-sm">
                    <div><dt class="sr-only">Name</dt><dd class="font-medium">{{ $booking->contactPerson->name }}</dd></div>
                    <div><dt class="sr-only">Email</dt><dd class="break-all"><a class="link-hover link" href="mailto:{{ $booking->contactPerson->email }}">{{ $booking->contactPerson->email }}</a></dd></div>
                    <div><dt class="sr-only">Phone</dt><dd class="tabular-nums"><a class="link-hover link" href="tel:{{ $booking->contactPerson->phone }}">{{ $booking->contactPerson->phone }}</a></dd></div>
                    @if ($booking->contactPerson->address)
                        <div><dt class="sr-only">Address</dt><dd class="text-base-content/70">{{ $booking->contactPerson->address }}</dd></div>
                    @endif
                </dl>
            </div>
            <div>
                <h4 class="font-display text-base font-semibold">Payment</h4>
                <dl class="mt-2 space-y-1.5 text-sm">
                    @foreach ($lines as $label => $amount)
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-base-content/70">{{ $label }}</dt>
                            <dd class="whitespace-nowrap tabular-nums">{{ $amount < 0 ? '− ' . $money(-$amount) : $money($amount) }}</dd>
                        </div>
                    @endforeach
                    <div class="flex items-baseline justify-between gap-3 border-t border-base-300 pt-2">
                        <dt class="font-semibold">Total</dt>
                        <dd class="whitespace-nowrap font-display text-xl font-bold tabular-nums">{{ $money($payment->payment_amount) }}</dd>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <dt class="sr-only">Paid with</dt>
                        <dd class="flex flex-wrap items-center gap-1.5">
                            <span class="{{ $tag }}">{{ \App\Livewire\PaymentsTable::methodLabel($payment->payment_method) }}</span>
                            <span class="text-base-content/60">{{ $payment->payment_status }}{{ $payment->payment_date ? ', ' . \Carbon\Carbon::parse($payment->payment_date)->format('M j, Y') : '' }}</span>
                        </dd>
                    </div>
                </dl>
            </div>
        </div>

        <div class="modal-action flex-wrap">
            <form method="dialog" class="mr-auto"><button class="btn btn-ghost">Close</button></form>
            <a href="{{ route($scope . '.generate.pdf', ['payment' => $payment->id, 'contact' => $booking->contactPerson->id, 'booking' => $booking->id]) }}" class="btn btn-outline">
                @include('livewire.fleet.icon', ['name' => 'download'])
                E-ticket
            </a>
            <a href="{{ route($scope . '.booking.edit', ['booking' => $booking->id]) }}" class="btn btn-primary">Edit booking</a>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>
