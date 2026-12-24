{{-- Pagination of a Livewire table (the component uses WithPagination). Expects $paginator. --}}
@php
    $step = 'grid size-9 place-items-center rounded-lg text-sm font-medium tabular-nums transition-colors duration-150 ease-out focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary';
    $idle = 'text-base-content/70 hover:bg-base-200 hover:text-base-content disabled:pointer-events-none disabled:opacity-30';
@endphp
<div class="flex flex-wrap items-center justify-between gap-3 border-t border-base-300 px-4 py-3">
    <p class="text-sm text-base-content/60">
        @if ($paginator->total() > 0)
            <span class="font-semibold tabular-nums text-base-content">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</span>
            of <span class="font-semibold tabular-nums text-base-content">{{ number_format($paginator->total()) }}</span>
        @else
            Nothing to show
        @endif
    </p>
    @if ($paginator->hasPages())
        <nav class="flex items-center gap-1" aria-label="Pages">
            <button type="button" class="{{ $step }} {{ $idle }}" wire:click="previousPage" @disabled($paginator->onFirstPage()) aria-label="Previous page">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
            </button>
            @foreach (range(max($paginator->currentPage() - 2, 1), min($paginator->currentPage() + 2, $paginator->lastPage())) as $page)
                <button type="button" wire:key="page-{{ $page }}" wire:click="gotoPage({{ $page }})"
                    class="{{ $step }} {{ $page == $paginator->currentPage() ? 'bg-base-content font-semibold text-base-100' : $idle }}"
                    @if ($page == $paginator->currentPage()) aria-current="page" @endif>{{ $page }}</button>
            @endforeach
            <button type="button" class="{{ $step }} {{ $idle }}" wire:click="nextPage" @disabled(! $paginator->hasMorePages()) aria-label="Next page">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
            </button>
        </nav>
    @endif
</div>
