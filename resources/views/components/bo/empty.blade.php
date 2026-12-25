{{-- Empty state, with the action in the slot: <x-bo.empty title="No sailings today" text="Add one and it shows here."> <a class="btn btn-primary">Add a sailing</a> </x-bo.empty> --}}
@props(['title', 'text' => null])

<div {{ $attributes->class('flex flex-col items-center rounded-2xl border-2 border-dashed border-base-content/20 px-6 py-12 text-center') }}>
    {{-- The ferry on its route line, as on the public trip search --}}
    <span class="mb-5 flex w-40 items-center gap-2 text-primary" aria-hidden="true">
        <span class="flex-1 border-t-2 border-dashed border-base-content/25"></span>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="size-7"><path d="M3 14h18l-2.2 4.5H5.2L3 14Z" /><path d="M6.5 14V10.5h9l2 3.5" /><path d="M9.5 10.5V7.5h3.5v3" /><path d="M2 21.5c1.7 0 1.7-1 3.3-1s1.7 1 3.4 1 1.6-1 3.3-1 1.7 1 3.3 1 1.7-1 3.4-1 1.6 1 3.3 1" /></svg>
        <span class="flex-1 border-t-2 border-dashed border-base-content/25"></span>
    </span>
    <p class="font-display text-xl font-bold leading-tight">{{ $title }}</p>
    @if ($text)
        <p class="mt-1.5 max-w-md text-sm text-base-content/70">{{ $text }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-5 flex flex-wrap justify-center gap-3">{{ $slot }}</div>
    @endif
</div>
