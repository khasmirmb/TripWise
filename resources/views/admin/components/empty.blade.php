{{-- Empty state of a Livewire list; same look as <x-bo.empty>, for callers that pass one action by name:
     @include('admin.components.empty', ['title' => 'No payments yet', 'text' => 'One sentence.', 'action' => 'Clear filters', 'click' => 'clearFilters'])
     Optional: `action` with `href` (a link) or `click` (a Livewire action). --}}
<x-bo.empty :title="$title" :text="$text ?? null">
    @isset($action)
        @isset($href)
            <a href="{{ $href }}" class="btn btn-outline">{{ $action }}</a>
        @else
            <button type="button" wire:click="{{ $click }}" class="btn btn-outline">{{ $action }}</button>
        @endisset
    @endisset
</x-bo.empty>
