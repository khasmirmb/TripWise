@include('admin.partials.header')

<x-bo.page title="Ferries" lede="Choose a vessel to see where it sails, how full it is and how its decks are laid out.">
    <x-slot:actions>
        <a href="{{ route('admin.ferry.add') }}" class="btn btn-primary">
            @include('livewire.fleet.icon', ['name' => 'plus'])
            Add ferry
        </a>
    </x-slot:actions>
</x-bo.page>

@include('livewire.fleet.flash')

<livewire:ferries-table />

@include('admin.partials.footer')
