{{-- Empty state of a list or table:
     @include('admin.components.empty', ['title' => 'No payments yet', 'text' => 'One sentence.', 'action' => 'Clear filters', 'click' => 'clearFilters'])
     Optional: `action` with `href` (a link) or `click` (a Livewire action), `icon` (a Heroicons outline path). --}}
<div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
    <svg class="mb-1 size-10 text-base-content/30" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.25" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon ?? 'M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H6.911a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661Z' }}" /></svg>
    <p class="font-semibold">{{ $title }}</p>
    @isset($text)
        <p class="max-w-sm text-sm text-base-content/60">{{ $text }}</p>
    @endisset
    @isset($action)
        @isset($href)
            <a href="{{ $href }}" class="btn btn-outline btn-sm mt-2">{{ $action }}</a>
        @else
            <button type="button" wire:click="{{ $click }}" class="btn btn-outline btn-sm mt-2">{{ $action }}</button>
        @endisset
    @endisset
</div>
