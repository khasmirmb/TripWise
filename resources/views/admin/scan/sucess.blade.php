{{-- Result of a QR check-in, shared by admin and staff --}}
@include('admin.partials.header')

    @php
        $scope = auth()->user()->type;
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="font-display text-2xl font-bold">Booking checked</h1>
        <div>
            <a href="{{ route($scope . '.scan.qr') }}" class="btn btn-primary btn-sm">Scan next</a>
        </div>
    </div>

    <div role="alert" class="alert alert-success">
        <span>Paid booking on schedule <strong>{{ $schedule->schedule_number }}</strong>: {{ $passengers->count() }} {{ Str::plural('passenger', $passengers->count()) }}.</span>
    </div>

    <section class="card border border-base-300 bg-base-100">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Schedule</th>
                        <th>Name</th>
                        <th>Birthday</th>
                        <th>Gender</th>
                        <th>Seat</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($passengers as $passenger)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td class="whitespace-nowrap">{{ $schedule->schedule_number }}</td>
                            <td class="whitespace-nowrap font-medium">{{ $passenger->first_name . ' ' . $passenger->middle_name . ' ' . $passenger->last_name }}</td>
                            <td class="whitespace-nowrap">{{ \Carbon\Carbon::parse($passenger->birthdate)->format('M j, Y') }}</td>
                            <td>{{ $passenger->gender }}</td>
                            <td>{{ $passenger->seat?->seat_number ?? 'None' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-base-content/70">This booking has no passengers.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

@include('admin.partials.footer')
