@php
    use App\Livewire\NextSailings;
    use App\Models\Ports;

    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp
<div>
    @if ($editing)
        @include('admin.ports.crud.add-port')
    @else
        <div wire:key="port-list" class="space-y-6">
            <x-bo.page title="Ports" lede="Every place a ferry can leave from or arrive at, with its routes and what sails there today.">
                <x-slot:actions>
                    <button type="button" class="btn btn-primary" wire:click="open" wire:loading.attr="disabled" wire:target="open">
                        @include('livewire.fleet.icon', ['name' => 'plus'])
                        Add port
                    </button>
                </x-slot:actions>
            </x-bo.page>

            @include('livewire.fleet.flash')

            @if ($total > 0)
                <section class="rounded-3xl border border-base-300 bg-base-100" aria-label="Ports" data-list>
                    @if ($total > 6)
                        <div class="p-4 pb-0">
                            <label class="input flex max-w-md items-center gap-2">
                                @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/50'])
                                <span class="sr-only">Search ports</span>
                                <input type="search" class="min-w-0 grow" placeholder="Search by name or city" maxlength="100" wire:model.live.debounce.300ms="search">
                                <span class="loading loading-spinner loading-xs text-base-content/50" wire:loading.delay wire:target="search" role="status" aria-label="Loading"></span>
                            </label>
                        </div>
                    @endif

                    {{-- On a phone the list scrolls in place, so the chosen port is never far below it --}}
                    <div class="grid gap-3 p-4 max-sm:max-h-[24rem] max-sm:overflow-y-auto sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @forelse ($ports as $one)
                            <button type="button" wire:key="pick-{{ $one->id }}" wire:click="show({{ $one->id }})" aria-pressed="{{ $one->is($place) ? 'true' : 'false' }}"
                                @class([
                                    'flex min-w-0 items-center gap-3 rounded-2xl border-2 bg-base-100 px-4 py-2.5 text-left transition duration-150 ease-out active:scale-[.98] ' . $focus,
                                    'border-base-content [box-shadow:3px_3px_0_0_oklch(var(--bc))]' => $one->is($place),
                                    'border-base-300 hover:border-base-content/50' => ! $one->is($place),
                                ])>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-display text-lg font-extrabold leading-tight">{{ Ports::place($one->name) }}</span>
                                    <span class="block truncate text-sm text-base-content/70">{{ $one->isClosed() ? 'Closed' : $one->location }}</span>
                                </span>
                                @if ($leaving[$one->name] ?? 0)
                                    <span class="shrink-0 text-sm text-base-content/70"><span class="font-semibold tabular-nums text-base-content">{{ $leaving[$one->name] }}</span> today</span>
                                @endif
                                <span class="loading loading-spinner loading-sm shrink-0" wire:loading.delay wire:target="show({{ $one->id }})" aria-hidden="true"></span>
                            </button>
                        @empty
                            <p class="col-span-full py-3 text-base-content/70">
                                No port matches.
                                <button type="button" class="min-h-11 font-semibold text-base-content underline underline-offset-4 {{ $focus }}" wire:click="$set('search', '')">Show all ports</button>
                            </p>
                        @endforelse
                    </div>

                    @include('livewire.fleet.pagination', ['paginator' => $ports])
                </section>
            @else
                <x-bo.empty title="No ports yet" text="Add the first two ports. Then a ferry can sail between them.">
                    <button type="button" class="btn btn-outline" wire:click="open">Add port</button>
                </x-bo.empty>
            @endif

            @if ($place)
                @php
                    $now = now('Asia/Manila');
                    $day = fn ($at) => match (true) {
                        $at->isSameDay($now) => 'Today',
                        $at->isSameDay($now->copy()->addDay()) => 'Tomorrow',
                        default => $at->format('D, M j'),
                    };
                    $clock = fn ($time) => date('g:i A', strtotime($time));
                    $figure = 'font-display text-4xl font-extrabold leading-tight tabular-nums';
                    [$photo, $shows, $credit] = $place->picture() ?? [null, null, null];
                    $planned = Ports::ready() ? $place->routes->keyBy('name') : collect();
                    // One line per port at the other end: the routes set up here, and whatever is on the timetable
                    $sailed = $crossings->groupBy(fn ($leg) => $leg->departure_port === $place->name ? $leg->arrival_port : $leg->departure_port);
                    $ends = $sailed->keys()->concat($planned->keys())->unique()->sort();
                    $details = array_filter([
                        'Address' => $place->address,
                        'Open' => $place->opening_hours,
                        'Phone' => $place->phone,
                        'Check-in opens' => $place->checkin_minutes === null ? null : $place->checkin_minutes . ' minutes before',
                    ]);
                @endphp
                <article wire:key="port-{{ $place->id }}" class="grid overflow-hidden rounded-3xl border border-base-300 bg-base-100 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.1fr)]">
                    @if ($photo)
                        <figure class="relative aspect-[16/9] lg:row-span-2 lg:aspect-auto lg:min-h-80 xl:row-span-1">
                            <img src="{{ $photo }}" alt="{{ $shows }}" class="absolute inset-0 size-full object-cover">
                            @if ($credit)
                                <figcaption class="absolute bottom-0 left-0 rounded-tr-xl bg-base-100 px-3 py-1.5 text-xs text-base-content/70">Photo: {{ $credit }}</figcaption>
                            @endif
                        </figure>
                    @endif

                    <div @class(['flex flex-col p-6 lg:p-8', 'xl:col-span-2' => ! $photo])>
                        <h2 class="font-display text-3xl font-extrabold leading-none tracking-tight xl:text-4xl">{{ $place->name }}</h2>
                        <p class="mt-2 flex items-center gap-1.5 text-base-content/70">
                            @include('livewire.fleet.icon', ['name' => 'pin', 'class' => 'size-5'])
                            {{ $place->location }}
                        </p>
                        @if ($place->isClosed())
                            <p class="mt-3 rounded-xl border-2 border-base-content px-3 py-2 font-semibold">Closed. It takes no new sailings.</p>
                        @endif

                        <dl class="mt-6 grid grid-cols-2 border-t border-base-300">
                            <div class="border-b border-r border-base-300 py-4 pr-4">
                                <dt class="text-sm text-base-content/70">Leaving today</dt>
                                <dd class="{{ $figure }}">{{ $leaving[$place->name] ?? 0 }}</dd>
                            </div>
                            <div class="border-b border-base-300 py-4 pl-4">
                                <dt class="text-sm text-base-content/70">Arriving today</dt>
                                <dd class="{{ $figure }}">{{ $arriving }}</dd>
                            </div>
                            <div class="col-span-2 border-b border-base-300 py-4">
                                <dt class="text-sm text-base-content/70">Next departure</dt>
                                @if ($next)
                                    <dd class="font-display text-xl font-extrabold leading-tight tabular-nums">{{ $day($next->departsAt()) }} at {{ $next->departsAt()->format('g:i A') }}</dd>
                                    <dd class="text-base-content/70">To {{ Ports::place($next->arrival_port) }} on {{ $ferries[$next->ferry_id]->name }}</dd>
                                @else
                                    <dd class="font-display text-xl font-extrabold leading-tight">None on the timetable</dd>
                                @endif
                            </div>
                            @foreach ($details as $label => $text)
                                <div class="col-span-2 flex justify-between gap-6 border-b border-base-300 py-3">
                                    <dt class="shrink-0 text-base-content/70">{{ $label }}</dt>
                                    <dd class="min-w-0 break-words text-right font-semibold">{{ $text }}</dd>
                                </div>
                            @endforeach
                        </dl>

                        @if ($place->notes)
                            <p class="mt-4 whitespace-pre-line break-words">{{ $place->notes }}</p>
                        @endif
                        @if ($place->map_url)
                            <a href="{{ $place->map_url }}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex min-h-11 items-center self-start font-semibold underline underline-offset-4 {{ $focus }}">Open the map<span class="sr-only"> of {{ $place->name }}</span></a>
                        @endif

                        <div class="mt-auto flex flex-wrap items-center gap-3 pt-6">
                            <button type="button" class="btn btn-outline" wire:click="open({{ $place->id }})" wire:loading.attr="disabled" wire:target="open({{ $place->id }})">
                                @include('livewire.fleet.icon', ['name' => 'pencil'])
                                Edit<span class="sr-only"> {{ $place->name }}</span>
                            </button>
                            @if ($used)
                                <p class="flex-1 basis-48 text-sm text-base-content/70">Schedules use this port, so it cannot be deleted. Close it to stop new sailings.</p>
                            @elseif ($planned->isNotEmpty())
                                <p class="flex-1 basis-48 text-sm text-base-content/70">Remove its routes first to be able to delete it.</p>
                            @else
                                <button type="button" class="btn btn-outline btn-error"
                                    data-action="{{ route('admin.port.delete', $place) }}"
                                    data-title="Delete {{ $place->name }}?"
                                    data-body="It can no longer be chosen for a schedule. This cannot be undone."
                                    data-confirm="Delete port"
                                    onclick="confirmDelete(this)">
                                    @include('livewire.fleet.icon', ['name' => 'trash'])
                                    Delete<span class="sr-only"> {{ $place->name }}</span>
                                </button>
                            @endif
                        </div>
                    </div>

                    <div class="border-t border-base-300 p-6 lg:p-8 xl:border-l xl:border-t-0">
                        <h3 class="font-display text-xl font-extrabold tracking-tight">Routes</h3>
                        <ul class="mt-3 divide-y divide-base-300">
                            @forelse ($ends as $other)
                                @php
                                    $legs = $sailed[$other] ?? collect();
                                    $route = $planned[$other]->pivot ?? null;
                                    [$out, $back] = $legs->partition(fn ($leg) => $leg->departure_port === $place->name);
                                    // An arrival "before" the departure is the next morning
                                    $minutes = $route?->crossing_minutes ?? intdiv(strtotime($legs[0]->arrival_time) - strtotime($legs[0]->departure_time), 60);
                                @endphp
                                <li class="flex gap-4 py-4">
                                    @if ($legs->isNotEmpty())
                                        <img src="{{ asset('ferries/' . ($ferries[$legs[0]->ferry_id]->image ?: 'default.png')) }}" alt="" class="size-14 shrink-0 rounded-xl object-cover" loading="lazy">
                                    @else
                                        <span class="grid size-14 shrink-0 place-items-center rounded-xl border-2 border-dashed border-base-content/30 text-base-content/50">@include('livewire.fleet.icon', ['name' => 'ship', 'class' => 'size-6'])</span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <p class="flex flex-wrap items-baseline justify-between gap-x-3">
                                            <span class="font-display text-lg font-extrabold leading-tight">{{ Ports::place($other) }}</span>
                                            <span class="text-sm text-base-content/70">{{ NextSailings::duration($minutes > 0 ? $minutes : $minutes + 1440) }}</span>
                                        </p>
                                        <p class="text-sm text-base-content/70">{{ $legs->isEmpty() ? 'No sailings on the timetable yet' : $legs->pluck('ferry_id')->unique()->map(fn ($id) => $ferries[$id]->name)->join(', ', ' and ') }}</p>
                                        @if ($route && ! $route->is_active)
                                            <p class="text-sm font-semibold">Switched off, no new sailings</p>
                                        @endif
                                        @if ($legs->isNotEmpty())
                                            <dl class="mt-1.5 flex flex-wrap gap-x-5 text-sm tabular-nums">
                                                @if ($out->isNotEmpty())
                                                    <div class="flex gap-1.5"><dt class="text-base-content/70">Leaves</dt><dd class="font-semibold">{{ $out->pluck('departure_time')->unique()->map($clock)->join(', ') }}</dd></div>
                                                @endif
                                                @if ($back->isNotEmpty())
                                                    <div class="flex gap-1.5"><dt class="text-base-content/70">Comes in</dt><dd class="font-semibold">{{ $back->pluck('arrival_time')->unique()->map($clock)->join(', ') }}</dd></div>
                                                @endif
                                            </dl>
                                        @endif
                                    </div>
                                </li>
                            @empty
                                <li class="py-4 text-base-content/70">
                                    No routes yet.
                                    <button type="button" class="min-h-11 font-semibold text-base-content underline underline-offset-4 {{ $focus }}" wire:click="open({{ $place->id }})">Add where ferries go from here</button>
                                </li>
                            @endforelse
                        </ul>
                    </div>
                </article>
            @endif

            @include('livewire.fleet.confirm')
        </div>
    @endif
</div>
