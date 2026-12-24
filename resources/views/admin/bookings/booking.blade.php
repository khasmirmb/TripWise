{{-- Bookings list, shared by admin and staff --}}
@include('admin.partials.header')

    @php
        $scope = auth()->user()->type;
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
        <div class="min-w-0">
            <h1 class="font-display text-3xl font-bold tracking-tight">Bookings</h1>
            <p class="mt-1 text-sm text-base-content/60">Online and walk-in bookings, newest first. The list refreshes on its own.</p>
        </div>
        <a href="{{ route($scope . '.booking.add') }}" class="btn btn-primary">
            @include('livewire.fleet.icon', ['name' => 'plus'])
            Add booking
        </a>
    </div>

    @include('admin.components.flash')

    <livewire:bookings-table :scope="$scope" />

@include('admin.partials.footer')
