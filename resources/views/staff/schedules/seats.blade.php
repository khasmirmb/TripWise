@include('staff.partials.header')

<div class="min-w-0">
    <a href="{{ route('staff.schedule') }}" class="mb-2 inline-flex items-center gap-1 text-sm font-medium text-base-content/60 hover:text-base-content">
        @include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-4'])
        Schedules
    </a>
    <h1 class="font-display text-3xl font-bold tracking-tight">Seats</h1>
    <p class="mt-1 text-sm text-base-content/60">What is sold and what is free on sailing {{ $schedule->schedule_number }}.</p>
</div>

<livewire:schedule-seats :schedule-id="$schedule->id" scope="staff" />

@include('staff.partials.footer')
