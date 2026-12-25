{{-- Pages of a back-office list (the component uses BackOfficeTable and lists with $this->paged()):
     @include('livewire.fleet.pagination', ['paginator' => $bookings])
     Always include it, also when there is one page: it hides what is not needed. 'compact' => true is the short one for a
     bar above the list: the range and previous/next only. Put data-list on the element a new page scrolls back to. --}}
@php
    $compact ??= false;
    [$at, $end] = [$paginator->currentPage(), $paginator->lastPage()];
    // 1 … 4 5 6 … 65; null is a gap
    $numbers = [];
    foreach (range(1, $end) as $page) {
        if ($end <= 7 || $page === 1 || $page === $end || abs($page - $at) <= 1) {
            $numbers[] = $page;
        } elseif (end($numbers) !== null) {
            $numbers[] = null;
        }
    }
    $step = 'grid h-11 min-w-11 place-items-center rounded-xl px-1.5 font-semibold tabular-nums transition duration-150 ease-out active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary disabled:pointer-events-none disabled:opacity-30';
    $idle = 'text-base-content/70 hover:bg-base-content/5 hover:text-base-content';
    // Back to the first row, unless it is in view already
    $top = "const list = \$el.closest('[data-list]') ?? \$el.closest('[wire\\\\:id]'); if (list.getBoundingClientRect().top < 64) list.scrollIntoView()";
@endphp
@if ($paginator->total() > 0)
<div class="flex flex-wrap items-center gap-x-5 gap-y-2 {{ $compact ? '' : 'justify-between border-t border-base-300 px-4 py-2.5' }}">
    <p class="text-sm tabular-nums text-base-content/70" @unless ($compact) role="status" @endunless>
        <span class="font-semibold text-base-content">{{ number_format($paginator->firstItem()) }} to {{ number_format($paginator->lastItem()) }}</span> of {{ number_format($paginator->total()) }}
    </p>

    @if (! $compact && isset($rows) && $paginator->total() > 20)
        <div class="flex items-center gap-1 text-sm max-sm:order-last" role="group" aria-label="Rows per page">
            <span class="mr-1 text-base-content/70" aria-hidden="true">Rows</span>
            @foreach (\App\Livewire\BookingsTable::$rowChoices as $choice)
                <button type="button" wire:key="rows-{{ $choice }}" wire:click="$set('rows', {{ $choice }})" x-on:click="{{ $top }}" aria-pressed="{{ $rows === $choice ? 'true' : 'false' }}"
                    class="{{ $step }} {{ $rows === $choice ? 'border-2 border-base-content text-base-content' : $idle }}">{{ $choice }}</button>
            @endforeach
        </div>
    @endif

    @if ($paginator->hasPages())
        <nav class="flex items-center sm:gap-1" aria-label="{{ $compact ? 'Pages, above the list' : 'Pages' }}">
            <button type="button" class="{{ $step }} {{ $idle }}" wire:click="previousPage" x-on:click="{{ $top }}" @disabled($paginator->onFirstPage()) aria-label="Previous page">
                @include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-5'])
            </button>
            @foreach ($compact ? [] : $numbers as $i => $page)
                @if ($page === null)
                    <span wire:key="gap-{{ $i }}" class="grid w-6 place-items-center text-base-content/60" aria-hidden="true">…</span>
                @else
                    <button type="button" wire:key="page-{{ $page }}" wire:click="gotoPage({{ $page }})" x-on:click="{{ $top }}" @if ($page === $at) aria-current="page" @endif
                        aria-label="{{ $page === 1 ? 'First page' : ($page === $end ? 'Last page, ' . $page : 'Page ' . $page) }}"
                        class="{{ $step }} {{ $page === $at ? 'bg-base-content text-base-100' : $idle }} {{ $end > 7 && ! in_array($page, [1, $at, $end], true) ? 'max-sm:hidden' : '' }}">{{ number_format($page) }}</button>
                @endif
            @endforeach
            <button type="button" class="{{ $step }} {{ $idle }}" wire:click="nextPage" x-on:click="{{ $top }}" @disabled(! $paginator->hasMorePages()) aria-label="Next page">
                @include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-5 rotate-180'])
            </button>
        </nav>
    @endif
</div>
@endif
