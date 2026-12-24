@php
    $filtered = trim($search) !== '' || $origin !== '' || $destination !== '' || $date !== '' || $month !== '';
    $today = now('Asia/Manila')->toDateString();
    $tomorrow = now('Asia/Manila')->addDay()->toDateString();

    // A filter reads as one control: its name sits inside the field, and the border turns teal while it is set
    $filter = fn ($set) => 'flex h-10 items-center rounded-xl border bg-base-100 pl-3 text-sm transition-colors hover:border-base-content/40 focus-within:border-primary focus-within:outline focus-within:outline-[3px] focus-within:outline-primary/25 ' . ($set ? 'border-primary' : 'border-base-300');
    $control = 'h-full min-w-0 flex-1 cursor-pointer appearance-none rounded-xl border-0 bg-transparent pl-1.5 pr-8 font-medium focus:outline-none';
    $chevron = ['name' => 'chevron', 'class' => 'pointer-events-none -ml-7 mr-3 size-4 text-base-content/50'];
    $action = 'btn btn-ghost btn-sm gap-1.5 px-2 font-medium';
@endphp
<div class="rounded-2xl border border-base-300 bg-base-100">
    <div class="space-y-3 border-b border-base-300 p-4 sm:px-5">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <label class="input flex min-w-0 flex-1 basis-72 items-center gap-2">
                @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/50'])
                <span class="sr-only">Search sailings</span>
                <input type="search" class="min-w-0 grow" placeholder="Vessel, port, status or sailing number" wire:model.live.debounce.300ms="search">
            </label>
            <p class="text-sm text-base-content/60" aria-live="polite">
                <span class="font-semibold tabular-nums text-base-content">{{ number_format($schedules->total()) }}</span>
                {{ Str::plural('sailing', $schedules->total()) }}{{ $filtered ? ' found' : '' }}
            </p>
        </div>

        <div class="grid grid-cols-2 items-center gap-2 xl:flex xl:flex-wrap">
            <label class="{{ $filter($origin !== '') }}">
                <span class="text-base-content/60">From</span>
                <select class="{{ $control }}" wire:model.live="origin">
                    <option value="">Any port</option>
                    @foreach ($ports as $port)
                        <option value="{{ $port->name }}">{{ $port->name }}</option>
                    @endforeach
                </select>
                @include('livewire.fleet.icon', $chevron)
            </label>
            <label class="{{ $filter($destination !== '') }}">
                <span class="text-base-content/60">To</span>
                <select class="{{ $control }}" wire:model.live="destination">
                    <option value="">Any port</option>
                    @foreach ($ports as $port)
                        <option value="{{ $port->name }}">{{ $port->name }}</option>
                    @endforeach
                </select>
                @include('livewire.fleet.icon', $chevron)
            </label>
            <label class="{{ $filter($date !== '') }}">
                <span class="text-base-content/60">On</span>
                <input type="date" class="{{ str_replace('pr-8', 'pr-2', $control) }}" wire:model.live="date">
            </label>
            <label class="{{ $filter($month !== '') }}">
                <span class="text-base-content/60">Month</span>
                <select class="{{ $control }}" wire:model.live="month">
                    <option value="">Any</option>
                    @foreach (range(1, 12) as $number)
                        <option value="{{ $number }}">{{ date('F', mktime(0, 0, 0, $number, 1)) }}</option>
                    @endforeach
                </select>
                @include('livewire.fleet.icon', $chevron)
            </label>
            @if ($filtered)
                <button type="button" class="btn btn-ghost btn-sm" wire:click="clearFilters">Clear filters</button>
            @endif
            <span class="loading loading-spinner loading-sm text-base-content/50" wire:loading.delay role="status" aria-label="Loading"></span>
        </div>
    </div>

    <div class="transition-opacity duration-150" wire:loading.class="opacity-50">
        @forelse ($days as $day => $sailings)
            @php
                $on = \Carbon\Carbon::parse($day);
                $dayBooked = $sailings->sum(fn ($sailing) => $loads[$sailing->id]['booked']);
                $dayTotal = $sailings->sum(fn ($sailing) => $loads[$sailing->id]['total']);
            @endphp
            <section wire:key="day-{{ $day }}" aria-labelledby="day-{{ $day }}" class="border-t border-base-300 first:border-t-0">
                {{-- Stays under the top bar (4rem) while its sailings scroll past --}}
                <div class="sticky top-16 z-10 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 border-b border-base-300 bg-base-200 px-4 py-2 sm:px-5">
                    <h2 id="day-{{ $day }}" class="font-display text-base font-bold">
                        {{ $on->format('l, M j') }}
                        <span class="font-sans text-sm font-normal text-base-content/60">{{ $on->format('Y') }}</span>
                        @if ($day === $today || $day === $tomorrow)
                            <span class="ml-1 rounded-md bg-base-content px-1.5 py-0.5 align-middle font-sans text-xs font-semibold text-base-100">{{ $day === $today ? 'Today' : 'Tomorrow' }}</span>
                        @endif
                    </h2>
                    <p class="text-xs tabular-nums text-base-content/60">
                        {{ $sailings->count() }} {{ Str::plural('sailing', $sailings->count()) }}, {{ number_format($dayBooked) }} of {{ number_format($dayTotal) }} seats booked
                    </p>
                </div>

                <ul class="divide-y divide-base-300">
                    @foreach ($sailings as $schedule)
                        @php
                            $load = $loads[$schedule->id];
                            $departs = \Carbon\Carbon::parse($schedule->departure_date . ' ' . $schedule->departure_time);
                            $arrives = \Carbon\Carbon::parse($schedule->arrival_date . ' ' . $schedule->arrival_time);
                        @endphp
                        <li wire:key="schedule-{{ $schedule->id }}" class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2 px-4 py-3 transition-colors duration-150 hover:bg-base-200/60 sm:grid-cols-[6rem_minmax(0,1fr)_10rem_auto] sm:items-center sm:gap-y-1.5 sm:px-5 xl:grid-cols-[7rem_minmax(0,1fr)_13rem_8rem_auto] xl:gap-x-6">
                            <p class="col-start-1 row-start-1 flex items-baseline gap-2 sm:row-span-2 sm:flex-col sm:gap-0 xl:row-span-1">
                                <span class="font-display text-lg font-bold leading-tight tabular-nums">{{ $departs->format('g:i A') }}</span>
                                <span class="whitespace-nowrap text-sm tabular-nums text-base-content/60"><span aria-hidden="true">to</span><span class="sr-only">arrives</span> {{ $arrives->format('g:i A') }}@if ($schedule->arrival_date !== $schedule->departure_date) <span title="Arrives {{ $arrives->format('M j') }}">+1</span>@endif</span>
                            </p>

                            <div class="col-span-2 row-start-2 min-w-0 sm:col-span-1 sm:col-start-2 sm:row-span-2 sm:row-start-1 xl:row-span-1">
                                <p class="flex flex-wrap items-center gap-x-1.5 font-semibold">
                                    <span>{{ $schedule->departure_port }}</span>
                                    @include('livewire.fleet.icon', ['name' => 'arrow', 'class' => 'size-4 text-base-content/40'])
                                    <span class="sr-only">to</span>
                                    <span>{{ $schedule->arrival_port }}</span>
                                </p>
                                <p class="flex flex-wrap gap-x-2 text-sm text-base-content/60">
                                    <span>{{ $schedule->ferries->name }}</span>
                                    <span class="tabular-nums">{{ $schedule->schedule_number }}</span>
                                </p>
                            </div>

                            <div class="col-span-2 row-start-3 sm:col-span-1 sm:col-start-3 sm:row-start-1">
                                @if ($load['total'])
                                    <p class="flex items-baseline justify-between gap-2 text-xs tabular-nums">
                                        <span><span class="text-sm font-semibold">{{ $load['booked'] }}</span> <span class="text-base-content/60">of {{ $load['total'] }} seats booked</span></span>
                                        <span class="text-base-content/60">{{ $load['percent'] }}%</span>
                                    </p>
                                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-base-300" aria-hidden="true">
                                        <div class="h-full rounded-full {{ $load['percent'] >= 85 ? 'bg-accent' : 'bg-primary' }}" style="width: {{ $load['percent'] }}%"></div>
                                    </div>
                                @else
                                    <p class="text-sm text-base-content/60">No seats on sale yet</p>
                                @endif
                            </div>

                            <div class="col-start-2 row-start-1 justify-self-end sm:col-start-3 sm:row-start-2 sm:justify-self-start xl:col-start-4 xl:row-start-1">
                                @include('admin.components.status', ['status' => $schedule->schedule_status])
                            </div>

                            <div class="col-span-2 row-start-4 flex items-center gap-1 sm:col-span-1 sm:col-start-4 sm:row-span-2 sm:row-start-1 sm:justify-end xl:col-start-5 xl:row-span-1">
                                <a href="{{ route($scope . '.schedule.seats', ['schedule' => $schedule->id]) }}" class="{{ $action }}" title="Seats" aria-label="Seats of sailing {{ $schedule->schedule_number }}">
                                    @include('livewire.fleet.icon', ['name' => 'seats'])
                                    <span class="sm:max-xl:hidden" aria-hidden="true">Seats</span>
                                </a>
                                <button type="button" class="{{ $action }}" title="View" aria-label="View sailing {{ $schedule->schedule_number }}" onclick="document.getElementById('schedule-read{{ $schedule->id }}').showModal()">
                                    @include('livewire.fleet.icon', ['name' => 'eye'])
                                    <span class="sm:hidden" aria-hidden="true">View</span>
                                </button>
                                @if ($scope === 'admin')
                                    <a href="{{ route('admin.schedule.edit', ['schedule' => $schedule->id]) }}" class="{{ $action }}" title="Edit" aria-label="Edit sailing {{ $schedule->schedule_number }}">
                                        @include('livewire.fleet.icon', ['name' => 'pencil'])
                                        <span class="sm:hidden" aria-hidden="true">Edit</span>
                                    </a>
                                    <button type="button" class="{{ $action }} ml-auto text-base-content/40 hover:text-error sm:ml-0" title="Delete" aria-label="Delete sailing {{ $schedule->schedule_number }}"
                                        data-action="{{ route('admin.schedule.delete', $schedule->id) }}"
                                        data-title="Delete sailing {{ $schedule->schedule_number }}?"
                                        data-body="{{ $schedule->departure_port }} to {{ $schedule->arrival_port }}, {{ $departs->format('M j, Y · g:i A') }}. Its seats are deleted with it. This cannot be undone."
                                        data-confirm="Delete sailing"
                                        onclick="confirmDelete(this)">
                                        @include('livewire.fleet.icon', ['name' => 'trash'])
                                    </button>
                                @endif
                            </div>

                            @include('admin.schedules.crud.read-schedule')
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <div class="flex flex-col items-center gap-3 px-4 py-16 text-center">
                <span class="grid size-12 place-items-center rounded-2xl border border-base-300 text-base-content/50">
                    @include('livewire.fleet.icon', ['name' => 'calendar', 'class' => 'size-6'])
                </span>
                @if ($filtered)
                    <p class="max-w-sm text-sm text-base-content/70">No sailings match this search and these filters.</p>
                    <button type="button" class="btn btn-outline btn-sm" wire:click="clearFilters">Clear filters</button>
                @else
                    <p class="max-w-sm text-sm text-base-content/70">No sailings are scheduled yet.{{ $scope === 'admin' ? ' Add a schedule to put seats on sale.' : '' }}</p>
                    @if ($scope === 'admin')
                        <a href="{{ route('admin.schedule.add') }}" class="btn btn-outline btn-sm">Add schedule</a>
                    @endif
                @endif
            </div>
        @endforelse
    </div>

    <div class="border-t border-base-300">
        @include('livewire.fleet.pagination', ['paginator' => $schedules])
    </div>

    @if ($scope === 'admin')
        @include('livewire.fleet.confirm')
    @endif
</div>
