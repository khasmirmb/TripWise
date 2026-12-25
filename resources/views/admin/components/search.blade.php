{{-- Live search field of a back-office Livewire table (binds the component's $search):
     @include('admin.components.search', ['placeholder' => 'Name, email or phone']) --}}
<label class="relative block w-full sm:w-80">
    <span class="sr-only">Search: {{ $placeholder }}</span>
    <svg wire:loading.remove.delay wire:target="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-base-content/60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
    <span wire:loading.delay wire:target="search" class="loading loading-spinner loading-xs absolute left-3.5 top-3.5" role="status" aria-label="Searching"></span>
    <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" placeholder="{{ $placeholder }}"
        class="h-11 w-full rounded-xl border border-base-content/20 bg-base-100 pl-10 pr-3 text-[.9375rem] transition-[border-color,box-shadow] duration-150 ease-out placeholder:text-base-content/60 hover:border-base-content/50 focus:border-base-content focus:shadow-[3px_3px_0_0_oklch(var(--bc))] focus:outline-none" />
</label>
