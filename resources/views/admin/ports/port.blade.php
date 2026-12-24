@include('admin.partials.header')

<div class="flex flex-wrap items-center justify-between gap-3">
    <h1 class="font-display text-2xl font-bold">Ports</h1>
    <div>
        <button type="button" class="btn btn-primary" onclick="document.getElementById('add-port').showModal()">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
            Add port
        </button>
    </div>
</div>

@include('livewire.fleet.flash')

<livewire:ports-table />

@include('admin.ports.crud.add-port')

@include('admin.ports.crud.edit-port')

@include('admin.partials.footer')
