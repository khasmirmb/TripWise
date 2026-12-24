@include('admin.partials.header')

<div class="flex flex-wrap items-center justify-between gap-3">
    <h1 class="font-display text-2xl font-bold">Ferries</h1>
    <div>
        <a href="{{ route('admin.ferry.add') }}" class="btn btn-primary">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
            Add ferry
        </a>
    </div>
</div>

@include('livewire.fleet.flash')

<livewire:ferries-table />

@include('admin.partials.footer')
