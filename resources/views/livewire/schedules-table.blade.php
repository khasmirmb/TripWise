@php
    $board = \App\Livewire\NextSailings::class;
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));
    $portOptions = $ports->mapWithKeys(fn ($port) => [$port->name => ['label' => $port->location, 'hint' => $port->name]])->all();
    $filtered = trim($search) !== '' || $origin !== '' || $destination !== '';
    $manage = auth()->user()->can('sailings');
    $today = $now->toDateString();
    $press = 'transition duration-150 ease-out active:scale-[.98] motion-reduce:transition-none motion-reduce:active:scale-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $raised = 'border-base-content [box-shadow:4px_4px_0_0_oklch(var(--bc))]';

    // The day's totals leave cancelled sailings out
    $chosen = $days->first(fn ($d) => $d['date']->isSameDay($day));
    $dayVehicles = $vehicles?->only($sailings->where('schedule_status', '!=', 'Canceled')->pluck('id'))->sum();
    $weekTotals = ['sailings' => $days->sum('sailings'), 'sold' => $days->sum('sold'), 'seats' => $days->sum('seats')];
@endphp

<div class="space-y-8">
    {{-- The week, on the day board only: a search is about every day --}}
    @unless ($mode)
    <section aria-label="Week of {{ $days[0]['date']->format('F j') }}">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
            <div>
                <h2 class="font-display text-2xl font-bold tracking-tight">
                    {{ $days[0]['date']->format('M j') }} to {{ $days[6]['date']->format($days[0]['date']->isSameMonth($days[6]['date']) ? 'j, Y' : 'M j, Y') }}
                </h2>
                <p class="mt-0.5 text-base-content/70"><span class="tabular-nums">{{ $weekTotals['sailings'] }}</span> {{ Str::plural('sailing', $weekTotals['sailings']) }} this week, <span class="tabular-nums">{{ number_format($weekTotals['sold']) }}</span> of <span class="tabular-nums">{{ number_format($weekTotals['seats']) }}</span> seats sold</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-outline btn-square" wire:click="showDay('{{ $day->copy()->subWeek()->toDateString() }}')" aria-label="Previous week">@include('livewire.fleet.icon', ['name' => 'back'])</button>
                <button type="button" class="btn btn-outline" wire:click="showDay('{{ $today }}')" @disabled(! $mode && $day->toDateString() === $today)>Today</button>
                <button type="button" class="btn btn-outline btn-square" wire:click="showDay('{{ $day->copy()->addWeek()->toDateString() }}')" aria-label="Next week">@include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-5 rotate-180'])</button>
            </div>
        </div>

        <div class="-mx-4 mt-4 flex snap-x scroll-px-4 gap-3 overflow-x-auto px-4 pb-2 pt-1 [scrollbar-width:none] lg:mx-0 lg:grid lg:grid-cols-7 lg:overflow-visible lg:px-0 [&::-webkit-scrollbar]:hidden" role="group" aria-label="Choose a day"
            x-data x-init="$el.querySelector('[aria-pressed=true]')?.scrollIntoView({ block: 'nearest', inline: 'center' })"
            @keydown.arrow-right.prevent="$event.target.closest('button')?.nextElementSibling?.focus()"
            @keydown.arrow-left.prevent="$event.target.closest('button')?.previousElementSibling?.focus()">
            @foreach ($days as $d)
                @php $on = ! $mode && $d['date']->isSameDay($day); $isToday = $d['date']->toDateString() === $today; @endphp
                <button type="button" wire:key="day-{{ $d['date']->toDateString() }}" wire:click="showDay('{{ $d['date']->toDateString() }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                    aria-label="{{ $d['date']->format('l, F j') }}: {{ $d['sailings'] }} {{ Str::plural('sailing', $d['sailings']) }}, {{ $d['percent'] }}% of seats sold"
                    class="{{ $press }} w-36 shrink-0 snap-start rounded-2xl border-2 bg-base-100 p-4 text-left lg:w-auto {{ $on ? $raised : 'border-base-300 hover:border-base-content/50' }}">
                    <span class="flex items-baseline justify-between gap-2 text-sm">
                        <span class="font-semibold">{{ $d['date']->format('D') }}</span>
                        <span class="{{ $isToday ? 'font-semibold text-primary' : 'text-base-content/60' }}">{{ $isToday ? 'Today' : $d['date']->format('M') }}</span>
                    </span>
                    <span class="mt-1 block font-display text-4xl font-extrabold leading-none tabular-nums {{ $d['sailings'] ? '' : 'text-base-content/40' }}">{{ $d['date']->format('j') }}</span>
                    <span class="mt-4 block text-sm font-medium">{{ $d['sailings'] ? $d['sailings'] . ' ' . Str::plural('sailing', $d['sailings']) : 'No sailings' }}</span>
                    <span class="mt-2 block h-1.5 overflow-hidden rounded-full bg-base-300"><span class="block h-full rounded-full bg-primary transition-[width] duration-300 motion-reduce:transition-none" style="width: {{ $d['percent'] }}%"></span></span>
                    <span class="mt-1.5 block text-xs tabular-nums text-base-content/70">{{ $d['seats'] ? $d['percent'] . '% sold' : 'Nothing on sale' }}{{ $d['canceled'] ? ', ' . $d['canceled'] . ' cancelled' : '' }}</span>
                </button>
            @endforeach
        </div>
    </section>
    @endunless

    {{-- Find a sailing on any day --}}
    <section class="rounded-3xl border border-base-300 bg-base-100 p-4 sm:p-5" aria-label="Find a sailing">
        <div class="grid items-end gap-4 md:grid-cols-2 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,.9fr)]">
            <label class="block">
                <span class="mb-1.5 block text-sm font-semibold">Find a sailing</span>
                <span class="input flex !h-11 !min-h-11 w-full items-center gap-2">
                    @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/50'])
                    <input type="search" class="min-w-0 grow" maxlength="100" placeholder="Vessel, port or sailing number" wire:model.live.debounce.300ms="search">
                </span>
            </label>
            <x-bo.select name="origin" label="From" :options="['' => 'Any port'] + $portOptions" :value="$origin" placeholder="Any port" wire:model.live="origin" />
            <x-bo.select name="destination" label="To" :options="['' => 'Any port'] + $portOptions" :value="$destination" placeholder="Any port" wire:model.live="destination" />
            <x-bo.date name="date" label="Go to a day" :value="$day->toDateString()" wire:model.live="date" />
        </div>
    </section>

    <div class="grid items-start gap-8 {{ $mode ? '' : 'xl:grid-cols-[minmax(0,1fr)_21rem]' }}">
        <section class="min-w-0" aria-labelledby="board-title">
            <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
                <div>
                    @if ($mode)
                        <h2 id="board-title" class="font-display text-3xl font-extrabold tracking-tight">Sailings on every day</h2>
                        <p class="mt-1 text-base-content/70" aria-live="polite"><span class="font-semibold tabular-nums text-base-content">{{ number_format($list->total()) }}</span> {{ Str::plural('sailing', $list->total()) }} {{ $filtered ? 'found' : '' }}</p>
                    @else
                        <h2 id="board-title" class="font-display text-3xl font-extrabold tracking-tight">{{ $day->format('l, F j') }}</h2>
                        <p class="mt-1 text-base-content/70">
                            @if ($chosen['sailings'])
                                <span class="tabular-nums">{{ $chosen['sold'] }}</span> of <span class="tabular-nums">{{ $chosen['seats'] }}</span> seats sold on {{ $chosen['sailings'] }} {{ Str::plural('sailing', $chosen['sailings']) }}@if ($vehicles !== null), {{ $dayVehicles }} {{ Str::plural('vehicle', $dayVehicles) }} on deck @endif
                            @else
                                No vessel leaves on this day.
                            @endif
                        </p>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($mode)
                        <div class="bo-seg" role="group" aria-label="Which sailings">
                            @foreach (\App\Livewire\SchedulesTable::WHEN as $key => $label)
                                <button type="button" wire:click="$set('when', '{{ $key }}')" aria-pressed="{{ $mode === $key ? 'true' : 'false' }}">{{ $label }} <span class="tabular-nums opacity-70">{{ number_format($counts[$key]) }}</span></button>
                            @endforeach
                        </div>
                        <button type="button" class="btn btn-outline" wire:click="clearFilters">Back to the day</button>
                    @else
                        <button type="button" class="btn btn-outline" wire:click="$set('when', 'upcoming')">List every day</button>
                    @endif
                </div>
            </div>

            <div class="mt-5 transition-opacity duration-150" wire:loading.class="opacity-50" wire:target="showDay, when, search, origin, destination, date, rows, gotoPage, nextPage, previousPage, clearFilters">
                @if ($sailings->isNotEmpty())
                    @php $shown = null; @endphp
                    <ul class="bo-rows" data-list>
                        @foreach ($sailings as $sailing)
                            @php
                                $departs = $board::at($sailing->departure_date, $sailing->departure_time);
                                $arrives = $board::at($sailing->arrival_date, $sailing->arrival_time);
                                $load = $loads[$sailing->id];
                                $off = $sailing->schedule_status === 'Canceled';
                                $status = $sailing->schedule_status === 'In Progress' ? $board::status($sailing, $now) : $sailing->schedule_status;
                                // The row shows the date already
                                $status = str_starts_with($status, 'Leaves ') && ! $departs->isSameDay($now) && ! $departs->isSameDay($now->copy()->addDay()) ? 'Scheduled' : $status;
                                $name = "sailing {$sailing->schedule_number}, " . $departs->format('g:i A') . ' ' . $place($sailing->departure_port) . ' to ' . $place($sailing->arrival_port);
                            @endphp
                            @if ($mode && $shown !== $sailing->departure_date)
                                @php $shown = $sailing->departure_date; @endphp
                                <li wire:key="day-of-{{ $shown }}" class="px-4 pb-2 pt-5"><h3 class="font-display text-lg font-bold">{{ $departs->format($departs->isSameYear($now) ? 'l, F j' : 'l, F j, Y') }}</h3></li>
                            @endif
                            <li wire:key="sailing-{{ $sailing->id }}" x-data="{ open: false }">
                                <button type="button" class="bo-row gap-x-3 grid-cols-[5.5rem_minmax(0,1fr)_auto] md:grid-cols-[5.5rem_3.5rem_minmax(0,1.15fr)_minmax(0,1fr)_7.75rem_1.25rem]" aria-expanded="false" :aria-expanded="open" aria-controls="sailing-{{ $sailing->id }}" @click="open = ! open">
                                    <span class="{{ $off ? 'text-base-content/60' : '' }}">
                                        <span class="block whitespace-nowrap font-display text-lg font-extrabold leading-6 tabular-nums {{ $off ? 'line-through' : '' }}">{{ $departs->format('g:i A') }}</span>
                                        <span class="block whitespace-nowrap text-xs tabular-nums text-base-content/70">to {{ $arrives->format('g:i A') }}{{ $arrives->isSameDay($departs) ? '' : ' ' . $arrives->format('D') }}</span>
                                    </span>
                                    <img src="{{ asset('ferries/' . ($sailing->ferries->image ?: 'default.png')) }}" alt="" loading="lazy" class="hidden h-10 w-14 rounded-lg object-cover md:block {{ $off ? 'opacity-50 grayscale' : '' }}">
                                    <span>
                                        <span class="block font-semibold leading-tight">{{ $place($sailing->departure_port) }} to {{ $place($sailing->arrival_port) }}</span>
                                        <span class="block truncate text-sm text-base-content/70">{{ $sailing->ferries->name }}<span class="max-md:hidden">, {{ $sailing->schedule_number }}</span></span>
                                        <span class="mt-1 block md:hidden">@include('admin.components.status', ['status' => $status])</span>
                                    </span>
                                    <span class="hidden text-sm tabular-nums md:block">
                                        <span class="block truncate"><span class="font-semibold">{{ $load['sold'] }}</span> of {{ $load['seats'] }} seats sold</span>
                                        <span class="block text-xs text-base-content/70">{{ $load['classes']->map(fn ($seats, $class) => "$class {$seats['sold']}/{$seats['seats']}")->implode(', ') ?: 'No fares, nothing on sale' }}</span>
                                    </span>
                                    <span>
                                        <span class="max-md:hidden">@include('admin.components.status', ['status' => $status])</span>
                                        <span class="text-sm tabular-nums text-base-content/70 md:hidden"><span class="font-semibold text-base-content">{{ $load['percent'] }}%</span> sold</span>
                                    </span>
                                    <span class="hidden transition-transform duration-150 motion-reduce:transition-none md:block" :class="open && '-rotate-180'" aria-hidden="true"><svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg></span>
                                </button>
                                <div id="sailing-{{ $sailing->id }}" x-show="open" x-cloak class="px-4 pb-5 pt-4">
                                    <div class="grid gap-x-8 gap-y-3 sm:grid-cols-2">
                                    @forelse ($load['classes'] as $class => $seats)
                                        @php $full = $seats['seats'] ? (int) round($seats['sold'] / $seats['seats'] * 100) : 0; @endphp
                                        <div>
                                            <p class="flex items-baseline justify-between gap-3 text-sm">
                                                <span class="font-medium">{{ $class }}</span>
                                                <span class="tabular-nums text-base-content/70"><span class="font-semibold text-base-content">{{ $seats['sold'] }}</span> of {{ $seats['seats'] }} sold</span>
                                            </p>
                                            <div class="mt-1 h-2 overflow-hidden rounded-full bg-base-300"><div class="h-full rounded-full {{ $off ? 'bg-base-content/30' : 'bg-primary' }}" style="width: {{ $full }}%"></div></div>
                                        </div>
                                    @empty
                                        <p class="text-sm font-medium text-error">This vessel has no fares, so nothing is on sale.</p>
                                    @endforelse
                                    @if ($vehicles !== null)
                                        <p class="flex items-baseline justify-between gap-3 text-sm">
                                            <span class="font-medium">Cargo Deck</span>
                                            <span class="tabular-nums text-base-content/70"><span class="font-semibold text-base-content">{{ \App\Models\BookingCargo::amount($spaces[$sailing->id]['used']) }}</span> of {{ $sailing->ferries->vehicle_capacity }} spaces taken</span>
                                        </p>
                                    @endif
                                    </div>
                                <div class="mt-5 flex flex-wrap items-center gap-2">
                                    @if ($sailing->isOpen() && $sailing->stage($now) !== 'Scheduled')
                                        <x-trip-timeline :sailing="$sailing" compact class="mr-auto" />
                                    @else
                                        <div class="mr-auto">
                                            @if ($sailing->isOpen())<span class="text-sm tabular-nums text-base-content/70">Be at the port by {{ $sailing->stepTime('arrive') }}, boarding {{ $sailing->stepTime('boarding') }}</span>@endif
                                        </div>
                                    @endif
                                    <a href="{{ route('admin.schedule.seats', $sailing->id) }}" class="btn btn-outline">Seat plan<span class="sr-only"> of {{ $name }}</span></a>
                                    @if ($manage)
                                        @if ($departs->gt($now) || $booked->has($sailing->id))
                                            <a href="{{ route('admin.schedule.edit', $sailing->id) }}" class="btn btn-outline">Change<span class="sr-only"> {{ $name }}</span></a>
                                        @endif
                                        @unless ($booked->has($sailing->id))
                                            <button type="button" class="btn btn-outline btn-error btn-square" aria-label="Delete {{ $name }}" title="Delete"
                                                data-action="{{ route('admin.schedule.delete', $sailing->id) }}"
                                                data-title="Delete sailing {{ $sailing->schedule_number }}?"
                                                data-body="{{ $place($sailing->departure_port) }} to {{ $place($sailing->arrival_port) }}, {{ $departs->format('D, M j \a\t g:i A') }}. It has no bookings. Its seats are deleted with it, and this cannot be undone."
                                                data-confirm="Delete sailing" onclick="confirmDelete(this)">@include('livewire.fleet.icon', ['name' => 'trash', 'class' => 'size-5'])</button>
                                        @endunless
                                    @endif
                                </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @if ($list)
                        @include('livewire.fleet.pagination', ['paginator' => $list])
                    @endif
                @elseif ($mode)
                    <x-bo.empty title="No sailings found" :text="$filtered ? 'Nothing matches here. Try another port, a shorter search, or one of the other tabs.' : 'There is nothing in this list yet.'">
                        <button type="button" class="btn btn-outline" wire:click="clearFilters">Back to the day</button>
                    </x-bo.empty>
                @else
                    <x-bo.empty title="Nothing leaves on {{ $day->format('F j') }}" text="Pick another day above, or plan a sailing for this one.">
                        @if ($manage)
                            <a href="{{ route('admin.schedule.add', ['date' => $day->toDateString()]) }}" class="btn btn-primary">Add sailings</a>
                        @endif
                    </x-bo.empty>
                @endif
            </div>
        </section>

        {{-- Where each vessel is that day, midnight to midnight --}}
        @if (! $mode)
            <aside class="xl:sticky xl:top-24" aria-labelledby="fleet-title">
                <h2 id="fleet-title" class="font-display text-2xl font-bold tracking-tight">Vessels that day</h2>
                <p class="mt-1 text-sm text-base-content/70">When each one is sailing, midnight to midnight.</p>
                <ul class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
                    @foreach ($fleet as $ferry)
                        @php $trips = $crossings[$ferry->id] ?? collect(); @endphp
                        <li wire:key="vessel-{{ $ferry->id }}" class="rounded-2xl border border-base-300 bg-base-100 p-4">
                            <div class="flex items-center gap-3">
                                <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="" loading="lazy" class="h-12 w-[4.5rem] shrink-0 rounded-xl object-cover">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold">{{ $ferry->name }}</p>
                                    <p class="text-sm text-base-content/70">{{ $trips->isEmpty() ? 'Free all day' : $trips->count() . ' ' . Str::plural('crossing', $trips->count()) }}</p>
                                </div>
                            </div>
                            <div class="relative mt-4 h-9 rounded-lg bg-base-200" aria-hidden="true">
                                @foreach ([6, 12, 18] as $hour)<span class="absolute inset-y-0 border-l border-base-300" style="left: {{ $hour / 24 * 100 }}%"></span>@endforeach
                                @foreach ($trips as $trip)
                                    @php
                                        $from = max(0, $day->diffInMinutes($board::at($trip->departure_date, $trip->departure_time), false));
                                        $until = min(1440, $day->diffInMinutes($board::at($trip->arrival_date, $trip->arrival_time), false));
                                    @endphp
                                    <span class="absolute inset-y-1 rounded-md border border-base-content bg-primary" style="left: {{ $from / 14.4 }}%; width: {{ max(1, ($until - $from) / 14.4) }}%"></span>
                                @endforeach
                            </div>
                            <div class="relative mt-1 h-4 text-xs text-base-content/60" aria-hidden="true">
                                @foreach ([6 => '6 AM', 12 => 'Noon', 18 => '6 PM'] as $hour => $label)<span class="absolute -translate-x-1/2 whitespace-nowrap" style="left: {{ $hour / 24 * 100 }}%">{{ $label }}</span>@endforeach
                            </div>
                            @if ($trips->isNotEmpty())
                                <ul class="mt-3 space-y-1 text-sm">
                                    @foreach ($trips as $trip)
                                        <li class="flex justify-between gap-3"><span class="truncate">{{ $place($trip->departure_port) }} to {{ $place($trip->arrival_port) }}</span><span class="shrink-0 tabular-nums text-base-content/70">{{ $board::at($trip->departure_date, $trip->departure_time)->format('g:i A') }}</span></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </aside>
        @endif
    </div>

    @if ($manage)
        @include('livewire.fleet.confirm')
    @endif
</div>
