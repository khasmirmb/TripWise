@include('admin.partials.header')

@php
    $departs = $schedule->departsAt();
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));
    $lede = $place($schedule->departure_port) . ' to ' . $place($schedule->arrival_port) . ', ' . $departs->format('l, F j \a\t g:i A') . ". Sailing {$schedule->schedule_number}.";
@endphp

<x-bo.page title="Seat plan" :lede="$lede">
    <x-slot:actions>
        <a href="{{ route('admin.schedule', ['date' => $departs->toDateString()]) }}" class="btn btn-outline">Back to schedules</a>
        @can('sailings')
            <a href="{{ route('admin.schedule.edit', $schedule->id) }}" class="btn btn-outline">Change sailing</a>
        @endcan
    </x-slot:actions>
</x-bo.page>

@include('livewire.fleet.flash')

<livewire:schedule-seats :schedule-id="$schedule->id" />

@can('sailings')
    @include('livewire.fleet.confirm')
@endcan

@include('admin.partials.footer')
