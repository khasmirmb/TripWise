{{-- Native dialog: <x-bo.dialog id="edit-port" title="Edit port"> ... </x-bo.dialog>
     Open with document.getElementById('edit-port').showModal(); close with a button in <form method="dialog"> or .close(). --}}
@props(['id', 'title'])

@include('components.bo.assets')

{{-- wire:ignore.self: a Livewire update must not take away the `open` attribute the browser set --}}
<dialog id="{{ $id }}" wire:ignore.self {{ $attributes->class('bo-dialog') }} aria-label="{{ $title }}" onpointerdown="if (event.target === this) this.close()">
    <div class="flex items-start justify-between gap-4 px-5 pb-3 pt-5 sm:px-7 sm:pt-6">
        <h2 class="min-w-0 break-words font-display text-2xl font-bold leading-tight tracking-tight">{{ $title }}</h2>
        <button type="button" class="bo-round -mr-1 -mt-1 shrink-0" aria-label="Close" onclick="this.closest('dialog').close()">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
        </button>
    </div>
    <div class="min-h-0 overflow-y-auto overscroll-contain px-5 pb-6 pt-1 sm:px-7 sm:pb-7">{{ $slot }}</div>
</dialog>
