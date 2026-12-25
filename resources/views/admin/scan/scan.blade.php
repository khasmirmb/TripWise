@include('admin.partials.header')

    <x-bo.page title="Scan tickets" lede="Check a ticket at the gate and let its passengers on board.">
        <x-slot:actions>
            <a href="{{ route('admin.boarding') }}" class="btn btn-outline min-h-11">Boarding lists</a>
        </x-slot:actions>
    </x-bo.page>

    <livewire:ticket-scanner />

@include('admin.partials.footer')
