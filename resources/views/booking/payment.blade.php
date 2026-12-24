@include('partials.header')

    @include('components.navigation')

    @include('layouts.itinerary')

    @include('layouts.progress', ['step' => 3])

    @php
        // The controller passes schedule ids; the sailings are loaded here for the summary.
        // One-way trips have no return leg ($return_date is null).
        $legs = array_filter([
            'Departure' => [\App\Models\Schedules::with('ferries')->find($dep_sched_id), $dep_sched_type, $dep_sched_price],
            'Return' => is_null($return_date) ? null : [\App\Models\Schedules::with('ferries')->find($ret_sched_id), $ret_sched_type, $ret_sched_price],
        ], fn ($leg) => $leg && $leg[0]);
    @endphp

    <main class="flex-1 bg-base-200">
        <div class="mx-auto max-w-7xl px-4 py-8">
            <h1 class="font-display text-3xl font-extrabold tracking-tight">Review and pay</h1>
            <p class="mb-6 mt-1 text-base-content/70">Check your trip and passenger details, then choose how you want to pay.</p>

            <div class="grid gap-6 lg:grid-cols-3 lg:items-start">
                @include('layouts.payment-summary')

                @include('layouts.payment-gateway')
            </div>
        </div>
    </main>

@include('partials.footer')
