{{-- Bookings desk: the list and the opened booking are the BookingsTable Livewire component --}}
@include('admin.partials.header')

    <x-bo.page title="Bookings" class="!pb-0">
        <x-slot:actions>
            <a href="{{ route('admin.booking.add') }}" class="btn btn-primary">
                @include('livewire.fleet.icon', ['name' => 'plus'])
                New booking
            </a>
        </x-slot:actions>
    </x-bo.page>

    @include('admin.components.flash')

    <livewire:bookings-table />

@include('admin.partials.footer')
