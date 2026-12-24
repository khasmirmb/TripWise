@include('admin.partials.header')

<div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
    <div class="min-w-0">
        <h1 class="font-display text-3xl font-bold tracking-tight">Schedules</h1>
        <p class="mt-1 text-sm text-base-content/60">Every sailing by day, with how full it is.</p>
    </div>
    <a href="{{ route('admin.schedule.add') }}" class="btn btn-primary">
        @include('livewire.fleet.icon', ['name' => 'plus'])
        Add schedule
    </a>
</div>

@include('livewire.fleet.flash')

<livewire:schedules-table scope="admin" />

@include('admin.partials.footer')
