@php
    $filtered = trim($search) !== '' || $seatClass !== '' || $status !== '';
    $departs = \Carbon\Carbon::parse($schedule->departure_date . ' ' . $schedule->departure_time);
    $arrives = \Carbon\Carbon::parse($schedule->arrival_date . ' ' . $schedule->arrival_time);
    $percent = $total ? (int) round($booked / $total * 100) : 0;

    // A seat seen from above: the thick edge is its backrest
    $seatBase = 'grid shrink-0 place-items-center rounded-lg border border-b-[3px] text-[0.6875rem] font-semibold tabular-nums transition duration-150 ease-out';
    $seatLook = [
        'available' => 'border-base-content/30 bg-base-100 text-base-content',
        'booked' => 'border-base-content bg-base-content text-base-100',
    ];
@endphp
{{-- Refreshes every 5 seconds so seats booked by passengers or other staff show up without a reload --}}
<div class="space-y-6" wire:poll.5s>
    <div class="overflow-hidden rounded-2xl border border-base-300 bg-base-100">
        <div class="flex flex-wrap items-start justify-between gap-4 p-4 sm:p-5">
            <div class="min-w-0">
                <h2 class="flex flex-wrap items-center gap-x-2 font-display text-xl font-bold tracking-tight">
                    <span>{{ $schedule->departure_port }}</span>
                    @include('livewire.fleet.icon', ['name' => 'arrow', 'class' => 'size-5 text-base-content/40'])
                    <span class="sr-only">to</span>
                    <span>{{ $schedule->arrival_port }}</span>
                </h2>
                <p class="mt-1 text-sm">{{ $departs->format('D, M j, Y · g:i A') }}, arrives {{ $arrives->format($arrives->isSameDay($departs) ? 'g:i A' : 'M j · g:i A') }}</p>
                <p class="flex flex-wrap gap-x-2 text-sm text-base-content/60">
                    <span>{{ $schedule->ferries->name }}</span>
                    <span class="tabular-nums">{{ $schedule->schedule_number }}</span>
                </p>
            </div>
            @include('admin.components.status', ['status' => $schedule->schedule_status])
        </div>

        <dl class="grid grid-cols-2 gap-px border-t border-base-300 bg-base-300 sm:grid-cols-4">
            @foreach (['Ferry capacity' => $schedule->ferries->capacity, 'Seats on sale' => $total, 'Booked' => $booked, 'Available' => $available] as $label => $number)
                <div class="bg-base-100 px-4 py-3 sm:px-5">
                    <dt class="text-xs text-base-content/60">{{ $label }}</dt>
                    <dd class="font-display text-2xl font-bold tabular-nums">{{ $number }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="flex items-center gap-3 border-t border-base-300 px-4 py-3 sm:px-5">
            <div class="h-2 flex-1 overflow-hidden rounded-full bg-base-300" role="img" aria-label="{{ $booked }} of {{ $total }} seats booked">
                <div class="h-full rounded-full {{ $percent >= 85 ? 'bg-accent' : 'bg-primary' }} transition-[width] duration-300" style="width: {{ $percent }}%"></div>
            </div>
            <p class="shrink-0 text-sm tabular-nums text-base-content/60">{{ $percent }}% booked, updates live</p>
        </div>
    </div>

    <div class="rounded-2xl border border-base-300 bg-base-100">
        <div class="flex flex-wrap items-center gap-3 border-b border-base-300 p-4 sm:px-5">
            <h2 class="mr-auto font-display text-lg font-semibold">Deck plan</h2>
            <label class="input flex w-full items-center gap-2 sm:w-44">
                @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/50'])
                <span class="sr-only">Find a seat</span>
                <input type="search" class="min-w-0 grow" placeholder="Seat number" wire:model.live.debounce.300ms="search">
            </label>
            @if ($classes->count() > 1)
                <div class="bo-seg" role="group" aria-label="Class">
                    <button type="button" wire:click="$set('seatClass', '')" aria-pressed="{{ $seatClass === '' ? 'true' : 'false' }}">All classes</button>
                    @foreach ($classes as $class)
                        <button type="button" wire:click="$set('seatClass', @js($class))" aria-pressed="{{ $seatClass === $class ? 'true' : 'false' }}">{{ $class }}</button>
                    @endforeach
                </div>
            @endif
            <div class="bo-seg" role="group" aria-label="Status">
                @foreach (['' => 'Any status', 'available' => 'Available', 'booked' => 'Booked'] as $value => $label)
                    <button type="button" wire:click="$set('status', '{{ $value }}')" aria-pressed="{{ $status === $value ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div class="space-y-8 p-4 sm:p-5">
            @if ($total)
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-base-content/70">
                    <span class="flex items-center gap-2"><span class="{{ $seatBase }} {{ $seatLook['available'] }} size-7" aria-hidden="true"></span> Available</span>
                    <span class="flex items-center gap-2"><span class="{{ $seatBase }} {{ $seatLook['booked'] }} size-7" aria-hidden="true"></span> Booked</span>
                    @if ($scope === 'admin')
                        <span>Select a seat to change its number, class or status.</span>
                    @endif
                    @if ($filtered)
                        <span class="font-medium text-base-content">{{ $matches->count() }} {{ Str::plural('seat', $matches->count()) }} match</span>
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="clearFilters">Clear filters</button>
                    @endif
                </div>
            @endif

            @forelse ($plan as $class => $classSeats)
                @php $side = $classSeats->count() > 60 ? 3 : 2; @endphp
                <section wire:key="class-{{ $class }}">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="font-display text-base font-semibold">{{ $class }}</h3>
                        <p class="text-sm tabular-nums text-base-content/60">{{ $classSeats->where('seat_status', 'available')->count() }} of {{ $classSeats->count() }} available</p>
                    </div>

                    {{-- The hull: bow up on phones, bow to the right from 640px. Row numbers run down the aisle. --}}
                    <div class="mt-3 overflow-x-auto pb-1">
                        <div class="relative inline-flex flex-col items-start gap-1 rounded-b-2xl rounded-t-[5rem] border border-base-content/25 bg-base-200/60 px-4 pb-4 pt-14 sm:flex-row-reverse sm:rounded-l-2xl sm:rounded-r-[5rem] sm:py-4 sm:pl-4 sm:pr-16">
                            <span class="absolute left-1/2 top-5 -translate-x-1/2 text-xs text-base-content/50 sm:left-auto sm:right-5 sm:top-1/2 sm:-translate-y-1/2 sm:translate-x-0" aria-hidden="true">Bow</span>
                            @foreach ($classSeats->values()->chunk($side * 2) as $row)
                                <div class="flex items-center gap-1 sm:flex-col" wire:key="row-{{ $class }}-{{ $loop->iteration }}">
                                    @foreach ($row->values() as $place => $seat)
                                        @if ($place === $side)
                                            <span class="grid w-6 place-items-center text-[0.625rem] tabular-nums text-base-content/40 sm:h-5 sm:w-10" aria-hidden="true">{{ $loop->parent->iteration }}</span>
                                        @endif
                                        @php $look = $seatBase . ' size-10 ' . ($seatLook[$seat->seat_status] ?? $seatLook['available']) . ($matches->has($seat->id) ? '' : ' opacity-20'); @endphp
                                        @if ($scope === 'admin')
                                            {{-- The edit dialog lives in admin/schedules/seats/crud/edit-seat.blade.php and is filled by editSeat() --}}
                                            <button type="button" wire:key="seat-{{ $seat->id }}"
                                                class="{{ $look }} hover:-translate-y-0.5 hover:border-primary active:translate-y-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                                                title="{{ $seat->seat_number }}, {{ $seat->seat_status }}"
                                                data-action="{{ route('admin.schedule.seats.edit', ['seat' => $seat->id]) }}"
                                                data-number="{{ $seat->seat_number }}" data-class="{{ $seat->class }}" data-status="{{ $seat->seat_status }}"
                                                onclick="editSeat(this)">{{ $seat->seat_number }}<span class="sr-only">, {{ $seat->seat_status }}</span></button>
                                        @else
                                            <span wire:key="seat-{{ $seat->id }}" class="{{ $look }}" title="{{ $seat->seat_number }}, {{ $seat->seat_status }}">{{ $seat->seat_number }}<span class="sr-only">, {{ $seat->seat_status }}</span></span>
                                        @endif
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @empty
                <div class="flex flex-col items-center gap-3 px-4 py-10 text-center">
                    <span class="grid size-12 place-items-center rounded-2xl border border-base-300 text-base-content/50">
                        @include('livewire.fleet.icon', ['name' => 'seats', 'class' => 'size-6'])
                    </span>
                    <p class="max-w-sm text-sm text-base-content/70">
                        {{ $total === 0 ? 'This sailing has no seats yet.' . ($scope === 'admin' ? ' Use "Add all seats" to create them from the ferry\'s fares.' : '') : 'No seats in this class.' }}
                    </p>
                    @if ($total !== 0)
                        <button type="button" class="btn btn-outline btn-sm" wire:click="clearFilters">Clear filters</button>
                    @endif
                </div>
            @endforelse
        </div>
    </div>
</div>
