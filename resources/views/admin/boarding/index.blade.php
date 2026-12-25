@include('admin.partials.header')

    <x-bo.page title="Boarding lists" lede="Who is on board, who is still to come, and the manifest to print for the coast guard.">
        <x-slot:actions>
            <a href="{{ route('admin.scan') }}" class="btn btn-outline min-h-11">Scan tickets</a>
            <button type="button" class="btn btn-primary min-h-11" onclick="window.print()">Print manifest</button>
        </x-slot:actions>
    </x-bo.page>

    <livewire:boarding-list />

@include('admin.partials.footer')
