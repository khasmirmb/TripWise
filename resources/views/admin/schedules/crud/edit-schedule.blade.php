@include('admin.partials.header')

@php
    $departs = $schedule->departsAt();
    $left = $departs->isPast();
    $people = $bookings->sum(fn ($booking) => $booking->passengers->count());
    $affected = $bookings->count() . ' ' . Str::plural('booking', $bookings->count()) . ', ' . $people . ' ' . Str::plural('passenger', $people);
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));
    $lede = $schedule->schedule_number . ': ' . $place($schedule->departure_port) . ' to ' . $place($schedule->arrival_port) . ', ' . $departs->format('l, F j \a\t g:i A') . ', on ' . $schedule->ferries->name . '.';
    $now = [
        'origin' => $schedule->departure_port, 'destination' => $schedule->arrival_port, 'vessel' => (string) $schedule->ferry_id,
        'start' => $departs->toDateString(), 'departure' => $departs->format('H:i'), 'arrival' => \Carbon\Carbon::parse($schedule->arrival_time)->format('H:i'),
        'status' => $schedule->schedule_status,
    ];
@endphp

<x-bo.page title="Change sailing" :lede="$lede">
    <x-slot:actions>
        <a href="{{ route('admin.schedule', ['date' => $now['start']]) }}" class="btn btn-outline">Back to schedules</a>
        <a href="{{ route('admin.schedule.seats', $schedule->id) }}" class="btn btn-outline">Seat plan</a>
    </x-slot:actions>
</x-bo.page>

@include('livewire.fleet.flash')

<form id="schedule-form" action="{{ route('admin.schedule.edit-process', $schedule->id) }}" method="POST" @change="read()" @input.debounce.200ms="read()" @submit="save($event)"
    x-data="schedulePlan({
        preview: @js(route('admin.schedule.ferry-info')),
        schedule: @js($schedule->id),
        bookings: @js($bookings->count()),
        was: @js($now),
        origin: @js(old('origin', $now['origin'])),
        destination: @js(old('destination', $now['destination'])),
        vessel: @js((string) old('vessel', $now['vessel'])),
    })"
    class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[minmax(0,1fr)_26rem]">
    @csrf
    {{-- Filled in by the dialog: how many bookings the person has seen and confirmed --}}
    <input type="hidden" name="confirm_bookings" x-ref="confirmed">

    <div class="min-w-0 space-y-6">
        <x-bo.panel title="Status" hint="Cancelling keeps every booking and its payment on record. Rebook or refund them one by one.">
            <x-bo.segmented name="schedule_status" :value="$now['status']" aria-label="Status" :options="['In Progress' => ['label' => 'Running', 'hint' => 'On sale until it leaves'], 'Canceled' => ['label' => 'Cancelled', 'hint' => 'Off sale, will not sail'], 'Completed' => ['label' => 'Completed', 'hint' => 'It has sailed']]" />
        </x-bo.panel>

        @if ($left)
            <p class="rounded-2xl border border-base-300 bg-base-100 p-5 font-medium">This sailing has already left, so only its status can change.</p>
            @foreach (['origin' => 'origin', 'destination' => 'destination', 'vessel' => 'vessel', 'start_date' => 'start', 'departure_time' => 'departure', 'arrival_time' => 'arrival'] as $field => $key)
                <input type="hidden" name="{{ $field }}" value="{{ $now[$key] }}">
            @endforeach
        @else
            <x-bo.panel title="Date and times" hint="Manila time. An arrival earlier than the departure lands the next day.">
                <div class="grid gap-5 sm:grid-cols-[1.4fr_1fr_1fr]">
                    <x-bo.date name="start_date" label="Leaves on" :min="now('Asia/Manila')" :value="$now['start']" required />
                    <x-bo.time name="departure_time" label="Leaves at" :value="$now['departure']" required />
                    <x-bo.time name="arrival_time" label="Lands at" :value="$now['arrival']" required />
                </div>
                <p class="mt-3 text-sm text-base-content/70" x-show="crossing" x-cloak aria-live="polite">A crossing of <span class="font-semibold text-base-content" x-text="crossing"></span><span x-show="overnight">, landing the next day</span>.</p>
            </x-bo.panel>
        @endif

        @unless ($left)
            @include('admin.schedules.crud.fields')
        @endunless
    </div>

    <aside class="space-y-6 lg:sticky lg:top-24">
        {{-- The sailing as it will be once saved --}}
        <section class="overflow-hidden rounded-3xl border-2 border-base-content bg-base-100 [box-shadow:6px_6px_0_0_oklch(var(--b3))]" aria-labelledby="preview-title">
            <div class="flex h-1.5" aria-hidden="true">
                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)<span class="flex-1" style="background:{{ $stripe }}"></span>@endforeach
            </div>
            <div class="p-6">
                <h2 id="preview-title" class="font-display text-xl font-bold" x-text="cancelling ? 'This sailing will be cancelled' : (moved ? 'After you save' : 'As it is now')">As it is now</h2>
                <p class="mt-4 font-display text-5xl font-extrabold leading-none tracking-tight tabular-nums" :class="status === 'Canceled' && 'text-base-content/50 line-through decoration-2'"><span x-text="clock(departure)">{{ $departs->format('g:i A') }}</span></p>
                <p class="mt-2 text-base-content/70"><span x-text="date(start, { weekday: 'long', month: 'long', day: 'numeric' })">{{ $departs->format('l, F j') }}</span>, lands <span x-text="clock(arrival)"></span><span x-show="overnight" x-cloak> the next day</span></p>
                <p class="mt-3 font-semibold" x-text="(origin || '…') + ' to ' + (destination || '…')">{{ $schedule->departure_port }} to {{ $schedule->arrival_port }}</p>

                @unless ($left)
                <template x-if="problems.length && (moved || was.status === 'Canceled') && status !== 'Canceled'">
                    <p class="mt-4 rounded-xl border border-error bg-error/10 p-3 text-sm font-medium" x-text="problems[0].problem"></p>
                </template>
                <p x-show="moved && ! problems.length && sailings && ! busy" x-cloak class="mt-4 rounded-xl border border-success bg-success/10 p-3 text-sm font-medium">The vessel is free then.</p>
                @endunless

                <button type="submit" class="btn btn-primary mt-6 w-full" :disabled="! ready || (! moved && status === was.status) || (moved && problems.length > 0 && status !== 'Canceled')"
                    x-text="cancelling ? 'Cancel this sailing' : 'Save changes'">Save changes</button>
            </div>
        </section>

        {{-- Who a change reaches --}}
        <section class="rounded-3xl border border-base-300 bg-base-100 p-6" aria-labelledby="affected-title">
            <h2 id="affected-title" class="font-display text-xl font-bold">Bookings on this sailing</h2>
            @if ($bookings->isEmpty())
                <p class="mt-1 text-sm text-base-content/70">None, so a change reaches nobody.</p>
            @else
                <p class="mt-1 text-sm text-base-content/70">{{ $affected }}. TripWise does not message them about a change, so tell them yourself.</p>
                <ul class="mt-4 max-h-96 divide-y divide-base-300 overflow-y-auto border-y border-base-300" tabindex="0" aria-label="Bookings on this sailing">
                    @foreach ($bookings as $booking)
                        <li class="flex items-start justify-between gap-3 py-3 pr-2">
                            <div class="min-w-0">
                                @can('bookings')
                                    <a href="{{ route('admin.booking.edit', $booking->id) }}" class="break-all font-semibold underline decoration-base-content/30 underline-offset-4 hover:decoration-base-content">{{ $booking->reference_number }}</a>
                                @else
                                    <p class="break-all font-semibold">{{ $booking->reference_number }}</p>
                                @endcan
                                <p class="text-sm text-base-content/70">
                                    @can('passengers'){{ $booking->passengers->first()?->first_name }} {{ $booking->passengers->first()?->last_name }}{{ $booking->passengers->count() > 1 ? ' and ' . ($booking->passengers->count() - 1) . ' more' : '' }}, @endcan
                                    {{ $booking->passengers->countBy('accommodation')->map(fn ($count, $class) => "$count $class")->implode(', ') }}
                                </p>
                            </div>
                            @include('admin.components.status', ['status' => $booking->status])
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </aside>
</form>

@if ($bookings->isNotEmpty())
    <x-bo.dialog id="confirm-change" title="This reaches {{ $people }} {{ Str::plural('passenger', $people) }}">
        <p class="text-base-content/80">{{ $affected }} on sailing {{ $schedule->schedule_number }}. Nothing is refunded, moved or messaged for you: they keep their seats and payments until you act on each booking.</p>
        <p class="mt-3 font-medium">Tell them about the change, and rebook or refund anyone who cannot make it.</p>
        <div class="mt-6 flex flex-wrap justify-end gap-3">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Go back</button>
            <button type="button" class="btn btn-outline btn-error" onclick="const form = document.getElementById('schedule-form'); form.elements.confirm_bookings.value = {{ $bookings->count() }}; form.submit()">Change it for {{ $affected }}</button>
        </div>
    </x-bo.dialog>
@endif

@include('admin.schedules.crud.route-script')

@include('admin.partials.footer')
