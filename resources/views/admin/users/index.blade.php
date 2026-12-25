{{-- Team and roles --}}
@include('admin.partials.header')

    <x-bo.page title="Team and roles" lede="Who works at the terminal, and what each job can open.">
        <x-slot:actions>
            <a href="{{ route('admin.user.add') }}" class="btn btn-primary">Add account</a>
        </x-slot:actions>
    </x-bo.page>

    @include('admin.components.flash')

    <livewire:users-table />

@include('admin.partials.footer')
