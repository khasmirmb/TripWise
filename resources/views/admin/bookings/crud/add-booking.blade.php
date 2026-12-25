{{-- Ticket counter: sell to a person at the window --}}
@include('admin.partials.header')

    <x-bo.page title="Sell a ticket" lede="Pick the sailing, take the names, then take the payment.">
        <x-slot:actions>
            <a href="{{ route('admin.booking') }}" class="btn btn-outline">All bookings</a>
        </x-slot:actions>
    </x-bo.page>

    <livewire:walk-in-booking />

@include('admin.partials.footer')
