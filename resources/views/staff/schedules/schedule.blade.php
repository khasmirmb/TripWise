@include('staff.partials.header')

<div class="min-w-0">
    <h1 class="font-display text-3xl font-bold tracking-tight">Schedules</h1>
    <p class="mt-1 text-sm text-base-content/60">Every sailing by day, with how full it is.</p>
</div>

@include('livewire.fleet.flash')

<livewire:schedules-table scope="staff" />

@include('staff.partials.footer')
