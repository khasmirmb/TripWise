@php
    $desk = \App\Livewire\BookingsTable::class;
    $place = fn ($port) => \App\Models\Ports::place($port);
    $filtered = $search !== '' || $status !== '' || $day !== '' || $channel !== '';
    $targets = 'search, status, day, channel, rows, clearFilters, gotoPage, previousPage, nextPage';
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp
<div class="space-y-4" wire:poll.15s
    x-data="{ narrow: false }"
    x-init="const query = matchMedia('(max-width: 1279.98px)'); narrow = query.matches; query.addEventListener('change', event => narrow = event.matches)">

    {{-- Where every booking stands; each number is also the filter --}}
    <div class="grid grid-cols-2 gap-3 pr-1 sm:gap-4 lg:grid-cols-4" role="group" aria-label="Booking status">
        @foreach (['' => ['All bookings', null], 'Pending' => ['To be paid', 'bg-warning'], 'Paid' => ['Paid', 'bg-success'], 'Canceled' => ['Cancelled', 'bg-error']] as $value => [$label, $dot])
            <button type="button" wire:key="status-{{ $value ?: 'all' }}" wire:click="$set('status', '{{ $value }}')" aria-pressed="{{ $status === $value ? 'true' : 'false' }}"
                @class([
                    'flex min-w-0 items-center gap-x-3 rounded-xl border-2 bg-base-100 px-4 py-1.5 max-sm:flex-wraptext-left transition duration-150 ease-out active:scale-[.98] ' . $focus,
                    'border-base-content [box-shadow:4px_4px_0_0_oklch(var(--bc))]' => $status === $value,
                    'border-base-300 hover:-translate-y-0.5 hover:border-base-content/50' => $status !== $value,
                ])>
                <span class="font-display text-3xl font-extrabold leading-tight tracking-tight tabular-nums">{{ number_format($counts['status'][$value] ?? 0) }}</span>
                <span class="flex min-w-0 items-center gap-2 text-sm font-semibold text-base-content/70">
                    @if ($dot)<span class="size-2.5 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>@endif
                    <span class="truncate">{{ $label }}</span>
                </span>
            </button>
        @endforeach
    </div>

    <div class="flex flex-wrap items-center gap-3 xl:sticky xl:top-16 xl:z-20 xl:bg-base-200 xl:py-1">
        <label class="input flex min-w-0 flex-1 basis-60 items-center gap-2">
            @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/60'])
            <span class="sr-only">Search bookings</span>
            <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" class="min-w-0 grow" placeholder="Reference, name or email">
            <span wire:loading.delay wire:target="{{ $targets }}" class="loading loading-spinner loading-sm text-base-content/60" role="status" aria-label="Loading"></span>
        </label>
        @foreach (['day' => ['Sailing day', $desk::DAYS], 'channel' => ['How it is paid', $desk::CHANNELS]] as $filter => [$name, $choices])
            <div class="bo-seg max-sm:w-full" role="group" aria-label="{{ $name }}">
                @foreach ($choices as $value => $label)
                    <button type="button" wire:key="{{ $filter }}-{{ $value ?: 'all' }}" wire:click="$set('{{ $filter }}', '{{ $value }}')" aria-pressed="{{ $$filter === $value ? 'true' : 'false' }}" class="max-2xl:!gap-1.5 max-2xl:!px-2.5 max-2xl:!text-[.9375rem] max-sm:flex-1 max-sm:justify-center">
                        {{ $label }}
                        <span class="text-sm tabular-nums opacity-70">{{ number_format($counts[$filter][$value]) }}</span>
                    </button>
                @endforeach
            </div>
        @endforeach
    </div>

    @if ($bookings->isEmpty() && ! $filtered && ! $shown)
        <div class="flex flex-col items-start gap-4 rounded-3xl border-2 border-dashed border-base-300 px-6 py-14 sm:px-10">
            <h2 class="font-display text-3xl font-extrabold tracking-tight">No bookings yet</h2>
            <p class="max-w-md text-base-content/70">Online bookings appear here on their own. Sell a ticket at the counter to make the first one.</p>
            <a href="{{ route('admin.booking.add') }}" class="btn btn-primary">New booking</a>
        </div>
    @else
    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_24rem] 2xl:grid-cols-[minmax(0,1fr)_32rem] 2xl:gap-8">
        <div class="min-w-0" data-list>
            {{-- Up and Down walk through the tickets; beside the list, the panel follows --}}
            <ul class="space-y-1 pr-1 transition-opacity duration-150" wire:loading.class="opacity-50" wire:target="{{ $targets }}" aria-label="Bookings"
                x-data="{ step(by) {
                    const tickets = [...this.$root.querySelectorAll('[data-ticket]')];
                    const next = tickets[tickets.indexOf(document.activeElement) + by];
                    if (next) { next.focus(); if (! this.narrow) next.click() }
                } }"
                @keydown.down.prevent="step(1)" @keydown.up.prevent="step(-1)">
                @forelse ($bookings as $booking)
                    @php
                        $sailing = $booking->schedule;
                        $departs = $sailing->departsAt();
                        $people = $booking->passengers->count();
                        $cargo = $booking->cargoLines()->groupBy('category')->map->sum('quantity');
                        $party = collect([
                            $people . ' ' . Str::plural('passenger', $people),
                            isset($cargo['vehicle']) ? $cargo['vehicle'] . ' ' . Str::plural('vehicle', $cargo['vehicle']) : null,
                            isset($cargo['cargo']) ? $cargo['cargo'] . ' cargo' : null,
                        ])->filter()->implode(', ');
                        $chosen = $shown?->is($booking) ?? false;
                        $held = $booking->status === 'Pending' ? $booking->heldUntil() : null;
                        $cancelled = $booking->status === 'Canceled';
                    @endphp
                    <li wire:key="booking-{{ $booking->id }}">
                        <button type="button" data-ticket wire:click="show({{ $booking->id }})" aria-pressed="{{ $chosen ? 'true' : 'false' }}"
                            @class([
                                'grid w-full grid-cols-[minmax(0,1fr)_auto] rounded-xl border-2 bg-base-100 text-left leading-5 transition duration-150 ease-out active:scale-[.99] sm:grid-cols-[3.25rem_minmax(0,1.2fr)_minmax(0,1fr)_15rem] ' . $focus,
                                'border-base-300 hover:border-base-content/50 hover:bg-base-200' => ! $chosen,
                                'relative max-xl:border-base-300 xl:border-base-content xl:[box-shadow:4px_4px_0_0_oklch(var(--bc))]' => $chosen,
                            ])>
                            <img src="{{ asset('ferries/' . ($sailing->ferries->image ?: 'default.png')) }}" alt="" loading="lazy"
                                class="h-full max-h-[3.25rem] w-full rounded-l-[.6rem] object-cover max-sm:hidden {{ $cancelled ? 'grayscale' : '' }}">

                            <span class="min-w-0 px-3 pt-1.5 sm:py-1">
                                <span class="block truncate font-display text-[1.0625rem] font-bold tracking-tight {{ $cancelled ? 'text-base-content/60' : '' }}">{{ $place($sailing->departure_port) }} to {{ $place($sailing->arrival_port) }}</span>
                                <span class="block truncate text-sm font-semibold tabular-nums">{{ $departs->format('D, M j') }}, {{ $departs->format('g:i A') }}</span>
                            </span>
                            <span class="min-w-0 px-3 pb-1.5 max-sm:row-start-2 sm:py-1">
                                <span class="block truncate font-medium">{{ $booking->contactPerson->name }}</span>
                                <span class="block truncate text-sm text-base-content/70">{{ $party }}{{ $booking->trip_type === 'Round Trip' ? ', round trip' : '' }}</span>
                            </span>

                            {{-- The stub, behind the tear line --}}
                            <span class="my-1 flex min-w-0 flex-col justify-center border-l-2 border-dashed border-base-300 px-3 max-sm:row-span-2 max-sm:items-end max-sm:gap-1">
                                <span class="font-display text-[1.0625rem] font-bold tracking-tight tabular-nums">₱ {{ number_format((float) $booking->payment->payment_amount, 2) }}</span>
                                <span class="flex min-w-0 items-center gap-2 text-sm max-sm:flex-col max-sm:items-end max-sm:gap-1">
                                    @include('admin.components.status', ['status' => $booking->status])
                                    @if (! $held)
                                        <span class="truncate text-base-content/70">{{ \App\Livewire\PaymentsTable::methodLabel($booking->payment->payment_method) }}</span>
                                    @elseif ($held->isFuture())
                                        <span class="truncate font-semibold">Pay by {{ $held->format($held->isToday() ? 'g:i A' : 'M j') }}</span>
                                    @else
                                        <span class="truncate font-semibold text-error">Hold ended</span>
                                    @endif
                                </span>
                            </span>
                        </button>
                    </li>
                @empty
                    <li class="flex flex-col items-start gap-4 rounded-3xl border-2 border-dashed border-base-300 px-6 py-12 sm:px-10">
                        <h2 class="font-display text-2xl font-extrabold tracking-tight">Nothing matches</h2>
                        <p class="max-w-md text-base-content/70">No booking fits this search and these filters together.</p>
                        <button type="button" class="btn btn-outline" wire:click="clearFilters">Clear search and filters</button>
                    </li>
                @endforelse
            </ul>

            <div class="mt-3 pr-1 [&>div]:border-t-0 [&>div]:px-0">
                @include('livewire.fleet.pagination', ['paginator' => $bookings])
            </div>
        </div>

        {{-- The opened booking: beside the list, or a full-screen dialog where there is no room beside it --}}
        <div @class([
                'min-w-0 xl:self-stretch xl:pr-1',
                'max-xl:fixed max-xl:inset-0 max-xl:z-50 max-xl:flex max-xl:justify-end max-xl:bg-black/45' => $opened,
                'max-xl:hidden' => ! $opened,
            ])
            :role="narrow ? 'dialog' : 'region'" :aria-modal="narrow" aria-label="Booking details"
            x-trap.inert.noscroll="narrow && $wire.open !== ''"
            @keydown.escape.window="narrow && $wire.open !== '' && $wire.close()"
            @click="narrow && ! $event.target.closest('article') && $wire.close()">
            {{-- Like .bo-beside (admin.partials.styles), but it stops below the sticky filters --}}
            <div class="flex w-full justify-end xl:sticky xl:top-[min(8.5rem,calc(100vh-var(--beside,0px)-1rem))]"
                x-init="new ResizeObserver(() => document.documentElement.style.setProperty('--beside', $el.offsetHeight + 'px')).observe($el)">
                @if ($shown)
                    @include('admin.bookings.crud.read-booking', ['booking' => $shown])
                @else
                    <p class="w-full rounded-3xl border-2 border-dashed border-base-300 p-10 text-base-content/70 max-xl:hidden">Choose a booking to see its passengers, seats and payment here.</p>
                @endif
            </div>
        </div>
    </div>
    @endif
</div>
