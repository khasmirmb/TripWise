@php
    $tag = 'inline-flex items-center gap-1.5 rounded-md border border-base-300 px-2 py-1 text-xs text-base-content/70';
    $action = 'btn btn-ghost btn-sm gap-1.5 px-2 font-medium';
    $cargo = \App\Models\CargoRate::ready();
@endphp
<div class="rounded-2xl border border-base-300 bg-base-100">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-base-300 p-4 sm:px-5">
        <label class="input flex min-w-0 flex-1 basis-72 items-center gap-2 sm:max-w-md">
            @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/50'])
            <span class="sr-only">Search ferries</span>
            <input type="search" class="min-w-0 grow" placeholder="Search by name or capacity" wire:model.live.debounce.300ms="search">
            <span class="loading loading-spinner loading-xs text-base-content/50" wire:loading.delay wire:target="search" role="status" aria-label="Loading"></span>
        </label>
        <p class="ml-auto text-sm text-base-content/60" aria-live="polite">
            <span class="font-semibold tabular-nums text-base-content">{{ $ferries->total() }}</span> {{ Str::plural('vessel', $ferries->total()) }}
        </p>
    </div>

    <ul class="divide-y divide-base-300 transition-opacity duration-150" wire:loading.class="opacity-50">
        @forelse ($ferries as $ferry)
            <li wire:key="ferry-{{ $ferry->id }}" class="flex flex-col gap-4 p-4 transition-colors duration-150 hover:bg-base-200/60 sm:flex-row sm:p-5">
                <button type="button" class="shrink-0 overflow-hidden rounded-xl border border-base-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" aria-label="View {{ $ferry->name }}"
                    onclick="document.getElementById('read-ferry{{ $ferry->id }}').showModal()">
                    <img class="aspect-[3/2] w-full object-cover transition-transform duration-300 ease-out hover:scale-105 sm:w-52" loading="lazy" src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="{{ $ferry->name }}">
                </button>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                        <div class="min-w-0">
                            <h2 class="font-display text-xl font-bold tracking-tight">{{ $ferry->name }}</h2>
                            <p class="text-sm tabular-nums text-base-content/60">
                                {{ $ferry->capacity }} seats in {{ $ferry->fares->count() }} {{ Str::plural('class', $ferry->fares->count()) }}@if ($cargo), vehicle deck for {{ (int) $ferry->vehicle_capacity }} {{ Str::plural('vehicle', (int) $ferry->vehicle_capacity) }}@endif
                            </p>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" class="{{ $action }}" onclick="document.getElementById('read-ferry{{ $ferry->id }}').showModal()">
                                @include('livewire.fleet.icon', ['name' => 'eye'])
                                View
                            </button>
                            <a href="{{ route('admin.ferry.edit', ['ferry' => $ferry->id]) }}" class="{{ $action }}">
                                @include('livewire.fleet.icon', ['name' => 'pencil'])
                                Edit
                            </a>
                            <button type="button" class="{{ $action }} text-base-content/40 hover:text-error" title="Delete" aria-label="Delete {{ $ferry->name }}"
                                data-action="{{ route('admin.ferry.delete', $ferry->id) }}"
                                data-title="Delete {{ $ferry->name }}?"
                                data-body="The ferry and its fares are deleted. This cannot be undone."
                                data-confirm="Delete ferry"
                                onclick="confirmDelete(this)">
                                @include('livewire.fleet.icon', ['name' => 'trash'])
                            </button>
                        </div>
                    </div>

                    @if ($ferry->description)
                        <p class="mt-2 line-clamp-2 max-w-prose text-sm text-base-content/70">{{ $ferry->description }}</p>
                    @endif

                    <ul class="mt-3 flex flex-wrap gap-1.5" aria-label="Fares">
                        @forelse ($ferry->fares as $fare)
                            <li class="{{ $tag }}">
                                <span class="font-semibold text-base-content">{{ $fare->type }}</span>
                                <span class="tabular-nums">₱ {{ number_format($fare->price, 2) }}</span>
                                <span class="tabular-nums text-base-content/50">{{ $fare->seats }} seats</span>
                            </li>
                        @empty
                            <li class="text-sm text-base-content/60">No fares yet: add one before scheduling this ferry.</li>
                        @endforelse
                        <li class="{{ $tag }} tabular-nums">{{ number_format($ferry->schedules_count) }} {{ Str::plural('sailing', $ferry->schedules_count) }} scheduled</li>
                    </ul>
                </div>

                @include('admin.ferries.crud.read-ferry')
            </li>
        @empty
            <li class="flex flex-col items-center gap-3 px-4 py-16 text-center">
                <span class="grid size-12 place-items-center rounded-2xl border border-base-300 text-base-content/50">
                    @include('livewire.fleet.icon', ['name' => 'ship', 'class' => 'size-6'])
                </span>
                @if (trim($search) !== '')
                    <p class="max-w-sm text-sm text-base-content/70">No ferries match this search.</p>
                    <button type="button" class="btn btn-outline btn-sm" wire:click="$set('search', '')">Clear search</button>
                @else
                    <p class="max-w-sm text-sm text-base-content/70">No ferries yet. Add the first one to start scheduling sailings.</p>
                    <a href="{{ route('admin.ferry.add') }}" class="btn btn-outline btn-sm">Add ferry</a>
                @endif
            </li>
        @endforelse
    </ul>

    <div class="border-t border-base-300">
        @include('livewire.fleet.pagination', ['paginator' => $ferries])
    </div>

    @include('livewire.fleet.confirm')
</div>
