@include('partials.header')

@include('components.navigation')

<main class="flex-1 bg-base-200">
    <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-20">
        @include('partials.flash')

        <div class="grid gap-10 lg:grid-cols-12">
            <div class="lg:col-span-5">
                <h1 class="font-display text-4xl font-extrabold leading-tight tracking-tight lg:text-5xl">Rebook your trip</h1>
                <p class="mt-4 max-w-md text-lg text-base-content/70">Choose another sailing of the same vessel on the same route. Your passengers and accommodation stay the same, and a rebooking fee applies.</p>

                {{-- Current trip --}}
                <dl class="mt-8 max-w-md divide-y divide-base-300 border-y border-base-300">
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Reference number</dt>
                        <dd class="font-semibold">{{ $booking->reference_number }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Route</dt>
                        <dd class="text-right font-semibold">{{ $schedule->departure_port }} to {{ $schedule->arrival_port }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Current sailing</dt>
                        <dd class="text-right font-semibold">{{ \Carbon\Carbon::parse($schedule->departure_date . ' ' . $schedule->departure_time)->format('M j, Y · g:i A') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-base-content/70">Vessel</dt>
                        <dd class="font-semibold">{{ $schedule->ferries->name }}</dd>
                    </div>
                </dl>
            </div>

            <div class="lg:col-span-7">
                @if ($booking->status !== 'Paid')
                    <div role="alert" class="alert alert-warning">
                        <span>Only paid bookings can be rebooked. This booking is {{ strtolower($booking->status) }}.</span>
                    </div>
                    <a href="{{ route('booking.manage.show') }}" class="btn btn-outline mt-6">Back to manage booking</a>
                @elseif ($sched_list->isEmpty())
                    <div role="alert" class="alert">
                        <span>There are no other upcoming sailings of this vessel on this route right now.</span>
                    </div>
                    <a href="{{ route('booking.manage.show') }}" class="btn btn-outline mt-6">Back to manage booking</a>
                @else
                {{-- A GET form: the choice travels as ?schedule=, so no CSRF token belongs in it --}}
                <form method="GET" action="{{ route('booking.rebook.payment', ['booking' => $booking->id, 'reference' => $booking->reference_number, 'schedule' => $booking->schedule->schedule_number]) }}" class="rounded-box border border-base-300 bg-base-100 p-6 lg:p-8">
                    <fieldset>
                        <legend class="font-display text-xl font-bold">Available sailings</legend>
                        @error('schedule') <p class="text-error text-sm mt-1">Choose a sailing to continue.</p> @enderror
                        <div class="mt-4 max-h-96 divide-y divide-base-300 overflow-y-auto border-y border-base-300">
                            @foreach ($sched_list as $sched)
                            <label class="flex cursor-pointer items-center gap-4 px-2 py-3 hover:bg-base-300/50 has-[:checked]:bg-base-300">
                                <input type="radio" name="schedule" value="{{ $sched->id }}" class="radio radio-primary" required />
                                <span class="flex-1">
                                    <span class="block font-semibold">{{ \Carbon\Carbon::parse($sched->departure_date . ' ' . $sched->departure_time)->format('D, M j, Y · g:i A') }}</span>
                                    <span class="block text-sm text-base-content/70">{{ $sched->ferries->name }}, schedule {{ $sched->schedule_number }}</span>
                                </span>
                                @if ($sched->id == $schedule->id)
                                <span class="text-sm text-base-content/70">Current sailing</span>
                                @endif
                            </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="mt-6 flex flex-wrap justify-between gap-3">
                        <a href="{{ route('booking.manage.show') }}" class="btn btn-ghost">Cancel</a>
                        <button type="submit" class="btn btn-primary">Continue to summary</button>
                    </div>
                </form>
                @endif
            </div>
        </div>
    </div>
</main>

@include('partials.footer')
