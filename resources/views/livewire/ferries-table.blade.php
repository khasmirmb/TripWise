@php
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp
<div class="space-y-8">
    @if ($fleetSize > 0)
        <section class="rounded-3xl border border-base-300 bg-base-100" aria-label="Vessels" data-list>
            @if ($fleetSize > 6)
                <div class="p-4 pb-0">
                    <label class="input flex max-w-md items-center gap-2">
                        @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/50'])
                        <span class="sr-only">Search ferries</span>
                        <input type="search" class="min-w-0 grow" placeholder="Search by name" maxlength="100" wire:model.live.debounce.300ms="search">
                        <span class="loading loading-spinner loading-xs text-base-content/50" wire:loading.delay wire:target="search" role="status" aria-label="Loading"></span>
                    </label>
                </div>
            @endif

            {{-- On a phone the list scrolls in place, so the chosen vessel is never far below it --}}
            <div class="grid gap-3 p-4 max-sm:max-h-[24rem] max-sm:overflow-y-auto sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                @forelse ($ferries as $vessel)
                    @php
                        $leg = ($crossings[$vessel->id] ?? collect())->first();
                        $chosen = $vessel->is($ferry);
                    @endphp
                    <button type="button" wire:key="card-{{ $vessel->id }}" wire:click="show({{ $vessel->id }})" aria-pressed="{{ $chosen ? 'true' : 'false' }}"
                        @class([
                            'flex min-w-0 items-center gap-3 rounded-2xl border-2 bg-base-100 p-2 text-left transition duration-150 ease-out active:scale-[.98] ' . $focus,
                            'border-base-content [box-shadow:3px_3px_0_0_oklch(var(--bc))]' => $chosen,
                            'border-base-300 hover:border-base-content/50' => ! $chosen,
                        ])>
                        <img src="{{ asset('ferries/' . ($vessel->image ?: 'default.png')) }}" alt="" class="h-14 w-16 shrink-0 rounded-xl object-cover" loading="lazy">
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-display text-lg font-extrabold leading-tight">{{ $vessel->name }}</span>
                            <span class="block text-sm leading-tight text-base-content/70">
                                {{ $today[$vessel->id] ?? ($leg ? \App\Models\Ports::place($leg->departure_port) . ' and ' . \App\Models\Ports::place($leg->arrival_port) : 'Nothing on the timetable') }}
                            </span>
                        </span>
                        <span class="loading loading-spinner loading-sm mr-1 shrink-0" wire:loading.delay wire:target="show({{ $vessel->id }})" aria-hidden="true"></span>
                    </button>
                @empty
                    <p class="col-span-full py-3 text-base-content/70">
                        No ferry by that name.
                        <button type="button" class="min-h-11 font-semibold text-base-content underline underline-offset-4 {{ $focus }}" wire:click="$set('search', '')">Show all ferries</button>
                    </p>
                @endforelse
            </div>

            @include('livewire.fleet.pagination', ['paginator' => $ferries])
        </section>
    @else
        <x-bo.empty title="No ferries yet" text="Add the first vessel with its classes and fares. Then it can be put on the timetable.">
            <a href="{{ route('admin.ferry.add') }}" class="btn btn-outline">Add ferry</a>
        </x-bo.empty>
    @endif

    @if ($ferry)
        {{-- Keyed, so another vessel gets a fresh deck drawing --}}
        <div wire:key="vessel-{{ $ferry->id }}">
            @include('admin.ferries.crud.read-ferry')
        </div>
    @endif

    @include('livewire.fleet.confirm')
</div>
