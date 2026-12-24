@php
    $filtered = $search !== '' || $status !== '';
    $tabs = ['' => 'All'] + array_combine(\App\Livewire\BookingsTable::STATUSES, \App\Livewire\BookingsTable::STATUSES);
    $tag = 'inline-flex items-center rounded-md border border-base-300 px-1.5 py-0.5 text-xs font-medium text-base-content/70';
    $action = 'btn btn-ghost btn-sm gap-1.5 px-2 font-medium';
@endphp
<div class="rounded-2xl border border-base-300 bg-base-100" wire:poll.15s>
    <div class="flex flex-wrap items-center gap-3 border-b border-base-300 p-4 sm:px-5">
        <label class="input flex min-w-0 flex-1 basis-72 items-center gap-2">
            @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/50'])
            <span class="sr-only">Search bookings</span>
            <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" class="min-w-0 grow" placeholder="Reference number, contact name or email">
            <span wire:loading.delay wire:target="search, status, clearFilters, gotoPage, previousPage, nextPage" class="loading loading-spinner loading-xs text-base-content/50" role="status" aria-label="Loading"></span>
        </label>
        <div class="bo-seg" role="group" aria-label="Status">
            @foreach ($tabs as $value => $label)
                <button type="button" wire:click="$set('status', '{{ $value }}')" aria-pressed="{{ $status === $value ? 'true' : 'false' }}">
                    {{ $label }}
                    <span class="tabular-nums text-base-content/50">{{ number_format($value === '' ? $counts->sum() : ($counts[$value] ?? 0)) }}</span>
                </button>
            @endforeach
        </div>
    </div>

    <div class="overflow-x-auto transition-opacity duration-150" wire:loading.class="opacity-50" wire:target="search, status, clearFilters, gotoPage, previousPage, nextPage">
        <table class="table bo-stack sm:max-xl:[&_:is(td,th)]:!px-3">
            <thead>
                <tr>
                    <th scope="col">Booking</th>
                    <th scope="col">Sailing</th>
                    <th scope="col" class="text-right">Amount</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bookings as $booking)
                    @php
                        $schedule = $booking->schedule;
                        $departs = \Carbon\Carbon::parse($schedule->departure_date . ' ' . $schedule->departure_time);
                        $people = $booking->passengers->count();
                    @endphp
                    <tr wire:key="booking-{{ $booking->id }}">
                        <td>
                            <div class="min-w-0">
                                <button type="button" class="rounded text-left font-semibold tabular-nums underline-offset-2 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                                    onclick="document.getElementById('booking-read{{ $booking->id }}').showModal()">{{ $booking->reference_number }}</button>
                                <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-base-content/60">
                                    <span>{{ $booking->contactPerson->name }}, {{ $people }} {{ Str::plural('passenger', $people) }}</span>
                                    <span class="{{ $tag }}">{{ $booking->trip_type }}</span>
                                </p>
                            </div>
                        </td>
                        <td data-label="Sailing">
                            <div class="min-w-0">
                                <p class="flex flex-wrap items-center gap-x-1.5 font-medium max-sm:justify-end">
                                    <span>{{ $schedule->departure_port }}</span>
                                    @include('livewire.fleet.icon', ['name' => 'arrow', 'class' => 'size-4 text-base-content/40'])
                                    <span class="sr-only">to</span>
                                    <span>{{ $schedule->arrival_port }}</span>
                                </p>
                                <p class="text-sm text-base-content/60">{{ $departs->format('M j, Y · g:i A') }}, {{ $schedule->ferries->name }}</p>
                            </div>
                        </td>
                        <td data-label="Amount" class="text-right">
                            <div class="flex flex-col items-end gap-1">
                                <span class="whitespace-nowrap font-semibold tabular-nums">₱ {{ number_format((float) $booking->payment->payment_amount, 2) }}</span>
                                <span class="{{ $tag }}">{{ \App\Livewire\PaymentsTable::methodLabel($booking->payment->payment_method) }}</span>
                            </div>
                        </td>
                        <td data-label="Status">@include('admin.components.status', ['status' => $booking->status])</td>
                        <td>
                            <div class="flex w-full items-center gap-1 sm:justify-end">
                                <button type="button" class="{{ $action }}" title="View booking" aria-label="View booking {{ $booking->reference_number }}" onclick="document.getElementById('booking-read{{ $booking->id }}').showModal()">
                                    @include('livewire.fleet.icon', ['name' => 'eye'])
                                    <span class="sm:max-xl:hidden" aria-hidden="true">View</span>
                                </button>
                                <a href="{{ route($scope . '.booking.edit', ['booking' => $booking->id]) }}" class="{{ $action }}" title="Edit booking" aria-label="Edit booking {{ $booking->reference_number }}">
                                    @include('livewire.fleet.icon', ['name' => 'pencil'])
                                    <span class="sm:max-2xl:hidden" aria-hidden="true">Edit</span>
                                </a>
                                <a href="{{ route($scope . '.generate.pdf', ['payment' => $booking->payment->id, 'contact' => $booking->contactPerson->id, 'booking' => $booking->id]) }}" class="{{ $action }}" title="Download e-ticket" aria-label="Download e-ticket for {{ $booking->reference_number }}">
                                    @include('livewire.fleet.icon', ['name' => 'download'])
                                    <span class="sm:max-2xl:hidden" aria-hidden="true">Ticket</span>
                                </a>
                            </div>

                            @include('admin.bookings.crud.read-booking')
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <div class="flex w-full flex-col items-center gap-3 px-4 py-12 text-center">
                                <span class="grid size-12 place-items-center rounded-2xl border border-base-300 text-base-content/50">
                                    @include('livewire.fleet.icon', ['name' => 'ticket', 'class' => 'size-6'])
                                </span>
                                @if ($filtered)
                                    <p class="max-w-sm text-sm text-base-content/70">No bookings match this search and status.</p>
                                    <button type="button" class="btn btn-outline btn-sm" wire:click="clearFilters">Clear search and status</button>
                                @else
                                    <p class="max-w-sm text-sm text-base-content/70">No bookings yet. Online bookings show up here on their own; add walk-in passengers yourself.</p>
                                    <a href="{{ route($scope . '.booking.add') }}" class="btn btn-outline btn-sm">Add booking</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-base-300">
        @include('livewire.fleet.pagination', ['paginator' => $bookings])
    </div>
</div>
