{{-- Route, vessel and times, shared by the add and edit forms.
     Sits inside <form x-data="schedulePlan({...})"> (see route-script). Expects $ports, $network, $ferries and, when editing, $schedule. --}}
@php
    $row = 'flex min-h-14 cursor-pointer items-center gap-3 rounded-2xl border-2 border-base-300 bg-base-100 px-4 py-2.5 transition duration-150 ease-out hover:border-base-content/50 active:scale-[.98] motion-reduce:transition-none peer-checked:border-base-content peer-checked:[box-shadow:4px_4px_0_0_oklch(var(--bc))] peer-disabled:pointer-events-none peer-disabled:border-dashed peer-disabled:opacity-45 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary';
@endphp

<x-bo.panel title="Route" hint="Where the vessel leaves from and where it lands.">
    <div class="grid items-start gap-5 md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
        @foreach (['origin' => 'Leaves from', 'destination' => 'Lands at'] as $field => $legend)
            @if ($field === 'destination')
                <button type="button" @click="[origin, destination] = [destination, origin]; read()" aria-label="Swap the two ports" title="Swap the two ports"
                    class="btn btn-outline btn-square justify-self-center md:mt-9">
                    <svg class="size-5 max-md:rotate-90" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" /></svg>
                </button>
            @endif
            <fieldset class="min-w-0">
                <legend class="mb-2 text-sm font-semibold">{{ $legend }}</legend>
                <div class="-m-1.5 grid max-h-96 gap-2.5 overflow-y-auto p-1.5">
                    @if ($field === 'destination')
                        <p x-show="! origin" class="rounded-2xl border-2 border-dashed border-base-300 px-4 py-4 text-sm text-base-content/70">Choose where it leaves from first.</p>
                        <p x-show="origin && ! routes.length" x-cloak class="rounded-2xl border-2 border-dashed border-base-300 px-4 py-4 text-sm text-base-content/70">No route starts at this port yet. Routes are set up under Ports.</p>
                    @endif
                    @foreach ($ports as $port)
                        <label class="block" @if ($field === 'destination') x-show="routes.includes(@js($port->name))" x-cloak @endif>
                            <input type="radio" name="{{ $field }}" value="{{ $port->name }}" class="peer sr-only" required x-model="{{ $field }}"
                                @if ($field === 'destination') :disabled="! routes.includes(@js($port->name))" @endif>
                            <span class="{{ $row }}">
                                @include('livewire.fleet.icon', ['name' => 'pin', 'class' => 'size-5 text-primary'])
                                <span class="min-w-0"><span class="block truncate font-semibold leading-tight">{{ $port->location }}</span><span class="block truncate text-sm text-base-content/60">{{ $port->name }}</span></span>
                                @if ($field === 'destination')<span class="ml-auto shrink-0 text-sm font-medium tabular-nums text-base-content/70" x-text="long(network[origin]?.[@js($port->name)])"></span>@endif
                            </span>
                        </label>
                    @endforeach
                </div>
                @error($field) <p class="mt-2 text-sm font-medium text-error">{{ $message }}</p> @enderror
            </fieldset>
        @endforeach
    </div>
</x-bo.panel>

<x-bo.panel title="Vessel" hint="Every sailing gets the seats this vessel's fares sell.">
    <fieldset>
        <legend class="sr-only">Vessel</legend>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($ferries as $ferry)
                @php $seats = $ferry->fares->sum('seats'); @endphp
                <label class="block">
                    <input type="radio" name="vessel" value="{{ $ferry->id }}" class="peer sr-only" required x-model="vessel" @disabled(! $seats && ($schedule->ferry_id ?? null) !== $ferry->id)>
                    <span class="group block h-full cursor-pointer overflow-hidden rounded-2xl border-2 border-base-300 bg-base-100 transition duration-150 ease-out hover:border-base-content/50 active:scale-[.98] motion-reduce:transition-none peer-checked:border-base-content peer-checked:[box-shadow:4px_4px_0_0_oklch(var(--bc))] peer-disabled:pointer-events-none peer-disabled:border-dashed peer-disabled:opacity-60 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary">
                        <span class="relative block h-32 overflow-hidden bg-base-200">
                            <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="" class="size-full object-cover transition-transform duration-300 ease-out group-hover:scale-105 motion-reduce:transition-none">
                            <span class="absolute right-2 top-2 grid size-8 place-items-center rounded-full border-2 border-base-content bg-primary text-primary-content" x-show="vessel == {{ $ferry->id }}" x-cloak aria-hidden="true"><svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg></span>
                        </span>
                        <span class="block p-4">
                            <span class="block font-display text-lg font-bold leading-tight">{{ $ferry->name }}</span>
                            @if ($seats)
                                <span class="mt-1 block text-sm text-base-content/70">{{ $ferry->fares->sortByDesc('price')->map(fn ($fare) => "{$fare->seats} {$fare->type}")->implode(', ') }}</span>
                            @else
                                <span class="mt-1 block text-sm font-medium text-error">No fares yet, so it cannot sail.</span>
                            @endif
                        </span>
                    </span>
                </label>
            @endforeach
        </div>
        @error('vessel') <p class="mt-3 text-sm font-medium text-error">{{ $message }}</p> @enderror
    </fieldset>
</x-bo.panel>
