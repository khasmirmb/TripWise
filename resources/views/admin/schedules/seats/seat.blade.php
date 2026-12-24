@include('admin.partials.header')

<div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
    <div class="min-w-0">
        <a href="{{ route('admin.schedule') }}" class="mb-2 inline-flex items-center gap-1 text-sm font-medium text-base-content/60 hover:text-base-content">
            @include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-4'])
            Schedules
        </a>
        <h1 class="font-display text-3xl font-bold tracking-tight">Seats</h1>
        <p class="mt-1 text-sm text-base-content/60">What is sold and what is free on sailing {{ $schedules->schedule_number }}.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" class="btn btn-outline btn-error"
            data-action="{{ route('admin.schedule.seats-deleteall', ['schedule' => $schedules->id]) }}"
            data-title="Delete all seats of sailing {{ $schedules->schedule_number }}?"
            data-body="Every seat of this sailing is removed. This cannot be undone."
            data-confirm="Delete all seats"
            onclick="confirmDelete(this)">Delete all seats</button>
        <form method="POST" action="{{ route('admin.schedule.seats.add-process', ['schedule' => $schedules->id]) }}">
            @csrf
            <button type="submit" class="btn btn-primary">
                @include('livewire.fleet.icon', ['name' => 'plus'])
                Add all seats
            </button>
        </form>
    </div>
</div>

@include('livewire.fleet.flash')

<livewire:schedule-seats :schedule-id="$schedules->id" scope="admin" />

@include('admin.schedules.seats.crud.edit-seat')

@include('livewire.fleet.confirm')

@include('admin.partials.footer')
