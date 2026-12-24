{{-- Live search field of a back-office Livewire table (binds the component's $search):
     @include('admin.components.search', ['placeholder' => 'Name, email or phone']) --}}
<label class="relative block w-full sm:w-72">
    <span class="sr-only">Search</span>
    <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-base-content/50" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
    <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" class="input w-full !pl-10" placeholder="{{ $placeholder }}" />
</label>
