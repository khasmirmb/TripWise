@include('partials.header')

    @include('components.navigation')

    @include('layouts.progress', ['step' => 4])

    @php
        $legs = array_filter([
            'Departure' => $departBooking ? [$departBooking, $depSchedData, $departFerry, $departPassengers] : null,
            'Return' => $returnBooking ? [$returnBooking, $retSchedData, $returnFerry, $returnPassengers] : null,
        ]);
        $badges = ['Paid' => 'badge-success', 'Pending' => 'badge-warning', 'Cancelled' => 'badge-error'];
    @endphp

    <main class="flex-1 bg-base-200">
        <div class="mx-auto max-w-5xl space-y-6 px-4 py-10">
            <div>
                <h1 class="font-display text-3xl font-extrabold tracking-tight sm:text-4xl">Your booking is saved</h1>
                <p class="mt-2 max-w-2xl text-base-content/70">
                    Download your e-ticket below and present it at our port ticket office to pay and complete your booking.
                    A copy of your booking was sent to {{ $contactPerson->email }}.
                </p>
            </div>

            <dl class="grid gap-4 rounded-box border border-base-300 bg-base-100 p-5 sm:grid-cols-3 sm:p-6">
                <div>
                    <dt class="text-sm text-base-content/70">Amount to pay at the counter</dt>
                    <dd class="font-display text-2xl font-bold tabular-nums">₱ {{ number_format($payment->payment_amount, 2) }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-base-content/70">Payment status</dt>
                    <dd class="mt-1"><span class="badge {{ $badges[$payment->payment_status] ?? 'badge-ghost' }}">{{ $payment->payment_status }}</span></dd>
                </div>
                <div>
                    <dt class="text-sm text-base-content/70">Contact person</dt>
                    <dd class="font-medium">{{ $contactPerson->name }}</dd>
                </div>
            </dl>

            @foreach ($legs as $label => [$booking, $schedule, $ferry, $passengers])
                <section class="rounded-box border border-base-300 bg-base-100 p-5 sm:p-6" aria-labelledby="leg-{{ $loop->index }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-sm font-medium text-base-content/60">{{ $label }}</p>
                            <h2 id="leg-{{ $loop->index }}" class="font-display text-xl font-bold tracking-tight">{{ $schedule->departure_port }} to {{ $schedule->arrival_port }}</h2>
                            <p class="text-sm text-base-content/70">
                                {{ $ferry->name }} &middot; {{ \Carbon\Carbon::parse("{$schedule->departure_date} {$schedule->departure_time}")->format('M j, Y · g:i A') }}
                            </p>
                        </div>
                        <span class="badge {{ $badges[$booking->status] ?? 'badge-ghost' }}">{{ $booking->status }}</span>
                    </div>

                    <dl class="mt-5 grid gap-x-6 gap-y-3 border-t border-base-300 pt-5 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-base-content/70">Reference number</dt>
                            <dd class="font-mono text-base font-semibold">{{ $booking->reference_number }}</dd>
                        </div>
                        <div>
                            <dt class="text-base-content/70">Booked on</dt>
                            <dd class="font-medium">{{ $booking->created_at->format('M j, Y · g:i A') }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4 overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Passenger</th>
                                    <th>Gender</th>
                                    <th>Date of birth</th>
                                    <th>Fare type</th>
                                    <th>Accommodation</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($passengers as $passenger)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td class="font-medium">{{ ucfirst($passenger->first_name) . ' ' . ucfirst(substr($passenger->middle_name, 0, 1)) . ' ' . ucfirst($passenger->last_name) }}</td>
                                        <td>{{ $passenger->gender }}</td>
                                        <td>{{ date('M j, Y', strtotime($passenger->birthdate)) }}</td>
                                        <td>{{ $passenger->discount_type }}</td>
                                        <td>{{ $passenger->accommodation }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($booking->cargoLines()->isNotEmpty())
                        <h3 class="mb-2 mt-5 font-display font-bold">Vehicles and cargo</h3>
                        @include('booking.partials.cargo-list', ['lines' => $booking->cargoLines()])
                    @endif

                    <div class="mt-5 flex justify-end">
                        {{-- PdfController asks for the booking id plus proof of ownership: this session or the reference number --}}
                        <a href="{{ route('generate.pdf', ['booking' => $booking->id, 'reference' => $booking->reference_number]) }}" class="btn btn-primary">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                            Download {{ strtolower($label) }} e-ticket
                        </a>
                    </div>
                </section>
            @endforeach

            <p class="text-sm text-base-content/70">
                Once your payment is recorded, choose your seats from
                <a href="{{ route('booking.manage.show') }}" class="link link-primary">Manage Booking</a> using your reference number and email.
            </p>
        </div>
    </main>

@include('partials.footer')
