@include('admin.partials.header')

<x-bo.page title="Schedules" lede="The week's sailings, how full they are, and which vessel is where.">
    @can('sailings')
        <x-slot:actions>
            <a href="{{ route('admin.schedule.add') }}" class="btn btn-primary">
                @include('livewire.fleet.icon', ['name' => 'plus'])
                Add sailings
            </a>
        </x-slot:actions>
    @endcan
</x-bo.page>

@include('livewire.fleet.flash')

<livewire:schedules-table />

@include('admin.partials.footer')
