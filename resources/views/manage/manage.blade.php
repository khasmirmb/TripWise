@include('partials.header')

@include('components.navigation')

@php
    $schedule = $booking->schedule;
    $isPaid = $booking->status == 'Paid';
    // Seats can only be chosen, and the e-ticket issued, once every passenger has one
    $hasNullSeat = $booking->passengers->contains(fn ($passenger) => $passenger->seat_id === null);
    $statusBadge = match ($booking->status) {
        'Paid' => 'badge-success',
        'Pending' => 'badge-warning',
        'Cancelled' => 'badge-error',
        default => 'badge-ghost',
    };
    $pdfUrl = route('generate.pdf', ['booking' => $booking->id, 'reference' => $booking->reference_number]);
@endphp

<main class="flex-1 bg-base-200">
    <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-20">
        @include('partials.flash')

        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-base-300 pb-6">
            <div>
                <h1 class="font-display text-4xl font-extrabold leading-tight tracking-tight lg:text-5xl">Your booking</h1>
                <p class="mt-2 text-lg text-base-content/70">Reference number <span class="font-semibold text-base-content">{{ $booking->reference_number }}</span></p>
            </div>
            <span class="badge badge-lg {{ $statusBadge }}">{{ $booking->status }}</span>
        </div>

        <div class="mt-8 grid items-start gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">

                {{-- Trip --}}
                <section class="card border border-base-300 bg-base-100">
                    <div class="card-body">
                        <h2 class="card-title flex-wrap font-display text-2xl">
                            {{ $schedule->departure_port }}
                            <svg class="size-5 shrink-0 text-primary" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                            </svg>
                            <span class="sr-only">to</span>
                            {{ $schedule->arrival_port }}
                        </h2>
                        <dl class="mt-2 grid gap-4 text-sm sm:grid-cols-3">
                            <div>
                                <dt class="text-base-content/70">Vessel</dt>
                                <dd class="font-medium">{{ $schedule->ferries->name }}</dd>
                            </div>
                            <div>
                                <dt class="text-base-content/70">Departure</dt>
                                <dd class="font-medium">{{ \Carbon\Carbon::parse($schedule->departure_date . ' ' . $schedule->departure_time)->format('M j, Y · g:i A') }}</dd>
                            </div>
                            <div>
                                <dt class="text-base-content/70">Arrival</dt>
                                <dd class="font-medium">{{ \Carbon\Carbon::parse($schedule->arrival_date . ' ' . $schedule->arrival_time)->format('M j, Y · g:i A') }}</dd>
                            </div>
                        </dl>
                    </div>
                </section>

                {{-- Passengers --}}
                <section class="card border border-base-300 bg-base-100">
                    <div class="card-body">
                        <h2 class="card-title font-display">Passengers</h2>
                        <div class="overflow-x-auto">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Passenger</th>
                                        <th scope="col">Accommodation</th>
                                        <th scope="col">Seat</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($booking->passengers as $passenger)
                                    <tr>
                                        <th scope="row" class="whitespace-nowrap font-medium">
                                            {{ ucfirst($passenger->first_name) . ' ' . ($passenger->middle_name ? ucfirst(substr($passenger->middle_name, 0, 1)) . ' ' : '') . ucfirst($passenger->last_name) }}
                                        </th>
                                        <td>{{ $passenger->accommodation }}</td>
                                        <td>
                                            @if ($passenger->seat)
                                                {{ $passenger->seat->seat_number }}
                                            @else
                                                <span class="text-base-content/70">Not chosen yet</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="3" class="text-center text-base-content/70">This booking has no passengers.</td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                @if ($booking->cargoLines()->isNotEmpty())
                    <section aria-labelledby="manage-cargo">
                        <h2 id="manage-cargo" class="mb-3 font-display text-lg font-bold">Vehicles and cargo</h2>
                        @include('booking.partials.cargo-list', ['lines' => $booking->cargoLines()])
                    </section>
                @endif
            </div>

            {{-- Actions --}}
            <aside class="card border border-base-300 bg-base-100">
                <div class="card-body gap-3">
                    <h2 class="card-title font-display">Manage this booking</h2>

                    @if ($isPaid && $hasNullSeat)
                        <p class="text-sm text-base-content/70">Choose a seat for every passenger to get your e-ticket.</p>
                        <a href="{{ route('booking.seats', ['booking' => $booking->id, 'reference' => $booking->reference_number]) }}" class="btn btn-primary">Choose seats</a>
                    @elseif ($isPaid)
                        <a href="{{ $pdfUrl }}" class="btn btn-primary" id="paid">
                            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                            </svg>
                            Download e-ticket
                        </a>
                    @else
                        <p class="text-sm text-base-content/70">This booking is not paid yet. Download the booking details and present them when you pay over the counter.</p>
                        <a href="{{ $pdfUrl }}" class="btn btn-primary" id="not-paid">
                            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                            </svg>
                            Download booking details
                        </a>
                    @endif

                    <div class="divider my-0"></div>

                    @if ($isPaid)
                        <a href="{{ route('booking.rebook', ['booking' => $booking->id, 'reference' => $booking->reference_number, 'schedule' => $schedule->schedule_number]) }}" class="btn btn-outline">Rebook to another sailing</a>
                        <p class="text-sm text-base-content/70">Move this trip to another sailing of the same vessel and route. A rebooking fee applies.</p>
                    @else
                        <button type="button" class="btn btn-outline" disabled>Rebook to another sailing</button>
                        <p class="text-sm text-base-content/70">Only paid bookings can be rebooked.</p>
                    @endif

                    <a href="{{ route('booking.manage.show') }}" class="btn btn-ghost btn-sm">Find another booking</a>
                </div>
            </aside>
        </div>
    </div>
</main>

<div id="toast-downloading" class="toast toast-top toast-center z-50" style="display: none;">
    <div role="status" class="alert">
        <span class="loading loading-spinner loading-sm" aria-hidden="true"></span>
        <span>Your download is being prepared. Please wait.</span>
    </div>
</div>

<script type="module">
    $('#paid, #not-paid').on('click', function () {
        // The PDF takes a few seconds to build and the browser gives no other feedback
        $('#toast-downloading').show();
        setTimeout(() => $('#toast-downloading').hide(), 8000);
    });
</script>

@include('partials.footer')
