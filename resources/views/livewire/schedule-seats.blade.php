@php
    $manage = auth()->user()->can('sailings');
    $taken = ($counts['passenger'] ?? 0) + ($counts['blocked'] ?? 0);
    $onSale = $schedule->ferries->fares->sum('seats');
    $missing = $onSale - $seats->count();
    $initials = fn ($p) => mb_strtoupper(mb_substr($p->first_name, 0, 1) . mb_substr($p->last_name, 0, 1));
    $fullName = fn ($p) => ucfirst($p->first_name) . ' ' . ucfirst($p->last_name);
@endphp

{{-- Refreshes on its own, so seats passengers choose show up. `pick` is what x-ferry-decks sets when a seat is tapped --}}
<div wire:poll.10s class="grid grid-cols-[minmax(0,1fr)] items-start gap-8 lg:grid-cols-[minmax(0,1fr)_21rem] xl:grid-cols-[minmax(0,1fr)_25rem]"
    x-data="{ pick: @js($seat ? ['id' => $seat->id, 'number' => $seat->seat_number] : null) }" x-init="$watch('pick', (seat) => {
        $wire.$set('seatId', seat?.id ?? null)
        // On a phone the panel is below the plan
        if (seat && innerWidth < 1024) $refs.chosen.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
    })">

    <div class="min-w-0 space-y-6">
        <section class="grid gap-6 rounded-3xl border border-base-300 bg-base-100 p-5 sm:grid-cols-[auto_minmax(0,1fr)] sm:items-center sm:p-6" aria-label="Seats sold">
            <img src="{{ asset('ferries/' . ($schedule->ferries->image ?: 'default.png')) }}" alt="{{ $schedule->ferries->name }}" class="h-36 w-full rounded-2xl object-cover sm:h-28 sm:w-44">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <h2 class="font-display text-2xl font-bold tracking-tight">{{ $schedule->ferries->name }}</h2>
                    @include('admin.components.status', ['status' => $schedule->schedule_status === 'In Progress' ? \App\Livewire\NextSailings::status($schedule, now('Asia/Manila')) : $schedule->schedule_status])
                </div>
                <div class="mt-4 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    @foreach ($schedule->ferries->fares->sortByDesc('price') as $fare)
                        @php $sold = $fare->seats - ($left[$fare->type] ?? $fare->seats); @endphp
                        <div>
                            <p class="flex items-baseline justify-between gap-3"><span class="font-medium">{{ $fare->type }}</span><span class="text-sm tabular-nums text-base-content/70"><span class="font-display text-2xl font-extrabold text-base-content">{{ $sold }}</span> of {{ $fare->seats }} sold</span></p>
                            <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-base-300"><div class="h-full rounded-full bg-primary transition-[width] duration-300 motion-reduce:transition-none" style="width: {{ $fare->seats ? min(100, round($sold / $fare->seats * 100)) : 0 }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="rounded-3xl border border-base-300 bg-base-100 p-4 sm:p-6" aria-label="Decks">
            @if ($decks->isEmpty())
                <x-bo.empty title="No seats yet" text="{{ $onSale ? 'Passengers cannot choose a seat until this sailing has some.' : 'This vessel has no fares, so there is nothing to make seats from.' }}">
                    @if ($manage && $onSale)
                        <form method="POST" action="{{ route('admin.schedule.seats.add-process', $schedule->id) }}">@csrf<button type="submit" class="btn btn-primary">Add {{ $onSale }} seats</button></form>
                    @endif
                </x-bo.empty>
            @else
                {{-- Off sale is hatched, so it is not mistaken for a seat with somebody in it --}}
                <style>
                    .seat-plan .ferry-seat[data-state=taken] { cursor: pointer; }
                    .seat-plan .ferry-seat[data-state=taken]:not([title$="off sale"]), .seat-key-taken { border-color: oklch(var(--bc)) !important; background: oklch(var(--bc)) !important; color: oklch(var(--b1)) !important; }
                    .seat-plan .ferry-seat[title$="off sale"], .seat-key-off { border: 1.5px dashed oklch(var(--bc) / .55) !important; background: oklch(var(--b2)) !important; color: oklch(var(--bc) / .6) !important; text-decoration: line-through; box-shadow: none !important; }
                    .seat-plan .ferry-seat[aria-pressed=true] { outline: 3px solid oklch(var(--p)); outline-offset: 2px; }
                </style>
                <x-ferry-decks manage class="seat-plan" :decks="$decks" :start="$start" label="Deck plan of {{ $schedule->ferries->name }}" />

                <ul class="ferry-key mt-5 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm" aria-label="What the seats mean">
                    <li class="flex items-center gap-2"><span class="ferry-seat size-7" data-state="available" aria-hidden="true"></span> Free <span class="font-semibold tabular-nums">{{ $counts['free'] ?? 0 }}</span></li>
                    <li class="flex items-center gap-2"><span class="ferry-seat seat-key-taken size-7" data-state="taken" aria-hidden="true"></span> Passenger <span class="font-semibold tabular-nums">{{ $counts['passenger'] ?? 0 }}</span></li>
                    <li class="flex items-center gap-2"><span class="ferry-seat seat-key-off size-7" data-state="taken" aria-hidden="true"></span> Off sale <span class="font-semibold tabular-nums">{{ $counts['blocked'] ?? 0 }}</span></li>
                </ul>
            @endif
        </section>

        @if ($manage && $seats->isNotEmpty())
            <section class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-base-300 bg-base-100 p-5 sm:p-6">
                <div class="min-w-0 flex-1 basis-72">
                    <h2 class="font-display text-lg font-bold">All seats at once</h2>
                    <p class="mt-0.5 text-sm text-base-content/70">
                        @if ($taken || $bookings)
                            Seats cannot be added or deleted together once some are taken or booked.
                        @elseif ($missing > 0)
                            {{ $missing }} of the {{ $onSale }} seats this vessel sells are missing here.
                        @else
                            Nobody has booked, so you can still delete them and start over.
                        @endif
                    </p>
                </div>
                @unless ($taken || $bookings)
                    <div class="flex flex-wrap gap-2">
                        @if ($missing > 0)
                            <form method="POST" action="{{ route('admin.schedule.seats.add-process', $schedule->id) }}">@csrf<button type="submit" class="btn btn-outline">Add {{ $missing }} {{ Str::plural('seat', $missing) }}</button></form>
                        @endif
                        <button type="button" class="btn btn-outline btn-error" onclick="confirmDelete(this)"
                            data-action="{{ route('admin.schedule.seats-deleteall', $schedule->id) }}"
                            data-title="Delete all {{ $seats->count() }} seats?"
                            data-body="Passengers cannot choose a seat on sailing {{ $schedule->schedule_number }} until you add them again."
                            data-confirm="Delete all seats">Delete all seats</button>
                    </div>
                @endunless
            </section>
        @endif
    </div>

    <aside class="space-y-6 lg:sticky lg:top-24">
        {{-- The seat that was tapped --}}
        <section x-ref="chosen" class="rounded-3xl border-2 bg-base-100 p-6 {{ $seat ? 'border-base-content [box-shadow:6px_6px_0_0_oklch(var(--b3))]' : 'border-dashed border-base-300' }}" aria-live="polite" aria-label="Chosen seat">
            <div :style="{ opacity: (pick?.id ?? null) === @js($seat?->id) ? 1 : .5 }" class="transition-opacity duration-150">
                @if (! $seat)
                    <h2 class="font-display text-xl font-bold">Tap a seat</h2>
                    <p class="mt-1 text-base-content/70">See {{ $names ? 'who sits there' : 'if it is taken' }}{{ $manage ? ', rename it, or take it off sale' : '' }}.</p>
                @else
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-sm text-base-content/70">{{ $seat->class }}</p>
                            <h2 class="font-display text-5xl font-extrabold leading-none tracking-tight">{{ $seat->seat_number }}</h2>
                        </div>
                        <button type="button" class="btn btn-ghost btn-square" @click="pick = null" aria-label="Close seat {{ $seat->seat_number }}">@include('livewire.fleet.icon', ['name' => 'x'])</button>
                    </div>

                    @if ($seatState === 'passenger')
                        @if ($names)
                            <div class="mt-5 flex items-center gap-3 border-t border-dashed border-base-content/30 pt-5">
                                <span class="grid size-12 shrink-0 place-items-center rounded-full bg-primary font-display text-lg font-bold text-primary-content" aria-hidden="true">{{ $initials($sitter) }}</span>
                                <div class="min-w-0">
                                    <p class="break-words text-lg font-semibold leading-tight">{{ $fullName($sitter) }}</p>
                                    <p class="text-sm text-base-content/70">{{ $sitter->boarded_at ? 'On board since ' . $sitter->boarded_at->timezone('Asia/Manila')->format('g:i A') : 'Booking is ' . strtolower($sitter->booking->status === 'Canceled' ? 'cancelled' : $sitter->booking->status) }}</p>
                                </div>
                            </div>
                            <p class="mt-4 text-sm text-base-content/70">Reference</p>
                            <p class="break-all font-semibold">{{ $sitter->booking->reference_number }}</p>
                        @else
                            <p class="mt-5 border-t border-dashed border-base-content/30 pt-5 font-medium">A passenger holds this seat.</p>
                        @endif
                        @can('bookings')
                            <a href="{{ route('admin.booking.edit', $sitter->booking_id) }}" class="btn btn-primary mt-5 w-full">Open booking</a>
                        @endcan
                        @if ($manage)
                            <p class="mt-4 text-sm text-base-content/70">It stays theirs until they are moved from their booking, so it cannot be renamed or freed here.</p>
                        @endif
                    @else
                        <p class="mt-5 border-t border-dashed border-base-content/30 pt-5 font-medium">{{ $seatState === 'blocked' ? 'Off sale. Nobody can choose this seat.' : 'Free. Passengers can choose this seat.' }}</p>
                        @if ($manage)
                            {{-- Left alone by the refresh while someone types in it --}}
                            <div wire:key="seat-form-{{ $seat->id }}-{{ $seatState }}" wire:ignore>
                                <form method="POST" action="{{ route('admin.schedule.seats.edit', $seat->id) }}" class="mt-4">
                                    @csrf
                                    <input type="hidden" name="seat_status" value="{{ $seatState === 'blocked' ? 'available' : 'booked' }}">
                                    <button type="submit" class="btn w-full {{ $seatState === 'blocked' ? 'btn-primary' : 'btn-outline' }}">{{ $seatState === 'blocked' ? 'Put back on sale' : 'Take off sale' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.schedule.seats.edit', $seat->id) }}" class="mt-5">
                                    @csrf
                                    <label for="seat-number" class="mb-1.5 block text-sm font-semibold">Seat number</label>
                                    <div class="flex gap-2">
                                        <input id="seat-number" type="text" name="seat_number" value="{{ $seat->seat_number }}" required maxlength="6" pattern="[A-Za-z0-9]+" title="Letters and numbers only" autocomplete="off" class="input min-w-0 flex-1">
                                        <button type="submit" class="btn btn-outline">Rename</button>
                                    </div>
                                </form>
                            </div>
                        @endif
                    @endif
                @endif
            </div>
        </section>

        {{-- Everyone on this sailing, for roles that may see passengers --}}
        @if ($names)
            <section class="rounded-3xl border border-base-300 bg-base-100 p-6" aria-labelledby="people-title">
                <h2 id="people-title" class="font-display text-xl font-bold">Passengers</h2>
                <p class="mt-1 text-sm text-base-content/70">{{ ($counts['passenger'] ?? 0) ?: 'Nobody' }} seated{{ $waiting ? ", $waiting still to choose a seat" : '' }}.</p>
                @if ($people->isNotEmpty() || $search !== '')
                    <label class="input mt-4 flex w-full items-center gap-2">
                        @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/50'])
                        <span class="sr-only">Find a passenger</span>
                        <input type="search" class="min-w-0 grow" maxlength="60" placeholder="Name or seat" wire:model.live.debounce.300ms="search">
                    </label>
                    <ul class="mt-3 max-h-[26rem] space-y-1 overflow-y-auto">
                        @forelse ($people as $person)
                            @php $theirs = $seats->firstWhere('id', $person->seat_id); @endphp
                            <li wire:key="person-{{ $person->id }}">
                                @if ($theirs)
                                    <button type="button" @click="pick = @js(['id' => $theirs->id, 'number' => $theirs->seat_number]); const plan = document.querySelector('.seat-plan'); Alpine.$data(plan).go({{ $decks->search(fn ($deck) => collect($deck['seats'])->contains('id', $theirs->id)) }})"
                                        aria-pressed="{{ $seat?->id === $theirs->id ? 'true' : 'false' }}"
                                        class="flex min-h-12 w-full items-center justify-between gap-3 rounded-xl px-3 text-left transition duration-150 ease-out hover:bg-base-200 active:scale-[.98] aria-pressed:bg-base-200 motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">
                                        <span class="truncate font-medium">{{ $fullName($person) }}</span><span class="shrink-0 font-display font-bold tabular-nums">{{ $theirs->seat_number }}</span>
                                    </button>
                                @else
                                    <p class="flex min-h-12 items-center justify-between gap-3 px-3"><span class="truncate font-medium">{{ $fullName($person) }}</span><span class="shrink-0 text-sm text-base-content/60">No seat, {{ $person->accommodation }}</span></p>
                                @endif
                            </li>
                        @empty
                            <li class="px-3 py-3 text-sm text-base-content/70">Nobody by that name or seat.</li>
                        @endforelse
                    </ul>
                @endif
            </section>
        @endif
    </aside>
</div>
