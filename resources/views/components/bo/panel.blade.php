{{-- A surface: <x-bo.panel title="Fares" hint="One per class."> <x-slot:actions>...</x-slot:actions> ... </x-bo.panel> --}}
@props(['title' => null, 'hint' => null, 'actions' => null])

<section {{ $attributes->class('min-w-0 rounded-3xl border border-base-300 bg-base-100 p-5 sm:p-7') }}>
    @if ($title || $actions)
        <div class="mb-5 flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
            <div class="min-w-0">
                @if ($title)
                    <h2 class="font-display text-2xl font-bold leading-tight tracking-tight">{{ $title }}</h2>
                @endif
                @if ($hint)
                    <p class="mt-1 max-w-prose text-sm text-base-content/70">{{ $hint }}</p>
                @endif
            </div>
            @if ($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endif
        </div>
    @endif
    {{ $slot }}
</section>
