@php
    use App\Livewire\NextSailings;

    $admin = $scope === 'admin';
    $port = fn (?string $name) => Str::before((string) $name, ' Port');
    $peso = fn ($amount) => '₱ ' . number_format((float) $amount, 2);
    $departed = $sailings->whereIn('state', ['Departed', 'Completed'])->count();
    $toGo = $sailings->whereIn('state', ['Scheduled', 'Boarding soon'])->count();
    $panel = 'rounded-2xl border border-base-300 bg-base-100';
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-primary';
    $arrow = '<svg class="size-4 shrink-0 text-base-content/40" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>';
    // 14 bars, today last and in teal; an empty day keeps a 2px stub so the baseline still reads
    $spark = function (array $values) {
        $max = max($values) ?: 1;

        return collect($values)->map(fn ($value, $i) => [
            'x' => $i * 8,
            'h' => $value > 0 ? max(4, round($value / $max * 30, 1)) : 2,
            'today' => $i === count($values) - 1,
        ]);
    };
    // Sailing row columns: time | route | day chart (wide screens) | seats | status
    $columns = 'grid grid-cols-[minmax(0,1fr)_auto] items-stretch gap-x-4 sm:grid-cols-[5rem_minmax(0,1fr)_8rem_7.5rem] xl:grid-cols-[5rem_15rem_minmax(0,1fr)_8rem_7.5rem]';
@endphp

<div wire:poll.15s="refresh" class="space-y-6">
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="flex flex-col justify-between gap-5 xl:col-span-2">
            <div>
                <h1 class="font-display text-3xl font-bold tracking-tight">{{ $now->format('l, j F') }}</h1>
                <p class="mt-1 text-base-content/60">
                    @if ($sailings->isEmpty())
                        No sailings on the timetable today.
                    @else
                        {{ $sailings->count() }} {{ Str::plural('sailing', $sailings->count()) }} today: {{ $departed }} departed, {{ $toGo }} still to leave.
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route($scope . '.booking.add') }}" class="btn btn-primary">
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                    Add booking
                </a>
                <a href="{{ route($scope . '.scan.qr') }}" class="btn btn-outline">
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5ZM13.5 13.5h.75v.75h-.75v-.75ZM19.5 13.5h.75v.75h-.75v-.75ZM16.5 16.5h.75v.75h-.75v-.75ZM13.5 19.5h.75v.75h-.75v-.75ZM19.5 19.5h.75v.75h-.75v-.75Z" /></svg>
                    Scan a ticket
                </a>
                @if ($admin)
                    <a href="{{ route('admin.schedule.add') }}" class="btn btn-outline">Add schedule</a>
                @endif
            </div>
        </div>

        {{-- Next departure: the one ink surface on the page --}}
        <section class="relative overflow-hidden rounded-2xl bg-neutral px-6 pb-5 pt-6 text-neutral-content" aria-labelledby="next-title">
            <div class="absolute inset-x-0 top-0 flex h-1.5" aria-hidden="true">
                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $colour)
                    <span class="flex-1" style="background: {{ $colour }}"></span>
                @endforeach
            </div>
            <h2 id="next-title" class="text-sm font-medium text-neutral-content/60">Next departure</h2>

            @if ($next)
                @php
                    $leaves = NextSailings::at($next->departure_date, $next->departure_time);
                    $day = match (true) {
                        $leaves->isSameDay($now) => 'today',
                        $leaves->isSameDay($now->copy()->addDay()) => 'tomorrow',
                        default => 'on ' . $leaves->format('D, M j'),
                    };
                @endphp
                <p class="mt-2 flex flex-wrap items-center gap-x-2 font-display text-2xl font-bold leading-tight tracking-tight">
                    <span>{{ $port($next->departure_port) }}</span>
                    <svg class="size-5 shrink-0 text-neutral-content/50" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                    <span>{{ $port($next->arrival_port) }}</span>
                </p>
                <p class="mt-1 text-sm text-neutral-content/70">{{ $next->ferries?->name }}, {{ $leaves->format('g:i A') }} {{ $day }}</p>

                {{-- The server prints the minutes; the page then counts the seconds itself --}}
                <div class="mt-4 flex items-end justify-between gap-4" wire:key="countdown-{{ $next->id }}"
                    x-data="{ left: null, timer: null, init() { const tick = () => this.left = Math.max(0, {{ $leaves->getTimestampMs() }} - Date.now()); tick(); this.timer = setInterval(tick, 1000) }, destroy() { clearInterval(this.timer) }, pad: (n) => String(Math.floor(n)).padStart(2, '0') }">
                    <div>
                        <p class="text-xs text-neutral-content/60">Leaves in</p>
                        <p class="font-display text-[2.75rem] font-extrabold leading-none tabular-nums tracking-tight" role="timer" aria-live="off">
                            <span x-show="left === null">{{ NextSailings::duration((int) $now->diffInMinutes($leaves)) }}</span>
                            <span x-show="left !== null" x-cloak x-text="left <= 0 ? 'Now' : (left >= 86400000 ? Math.floor(left / 86400000) + 'd ' : '') + pad(left / 3600000 % 24) + ':' + pad(left / 60000 % 60) + ':' + pad(left / 1000 % 60)"></span>
                        </p>
                    </div>
                    <a href="{{ route($scope . '.schedule.seats', ['schedule' => $next->id]) }}" class="inline-flex h-10 shrink-0 items-center rounded-xl bg-neutral-content px-4 text-sm font-semibold text-neutral transition-transform duration-150 ease-out active:translate-y-0.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neutral-content">Seat plan</a>
                </div>
            @else
                <p class="mt-2 font-display text-2xl font-bold leading-tight tracking-tight">Nothing on the timetable</p>
                <p class="mt-1 text-sm text-neutral-content/70">No upcoming sailing is open for booking.</p>
                @if ($admin)
                    <a href="{{ route('admin.schedule.add') }}" class="mt-6 inline-flex h-10 items-center rounded-xl bg-neutral-content px-4 text-sm font-semibold text-neutral focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neutral-content">Add a schedule</a>
                @endif
            @endif
        </section>
    </div>

    {{-- Today's sailings: the board the office works from --}}
    <section class="{{ $panel }} overflow-hidden" aria-labelledby="board-title">
        <div class="flex items-center justify-between gap-3 px-5 py-4">
            <h2 id="board-title" class="font-display text-lg font-semibold">Today's sailings</h2>
            <div class="flex items-center gap-5 text-sm text-base-content/70">
                @if ($axis && $axis['now'] !== null)
                    <span class="hidden items-center gap-2 xl:flex" aria-hidden="true"><span class="h-4 w-0.5 bg-base-content"></span>Now, {{ $now->format('g:i A') }}</span>
                @endif
                <a href="{{ route($scope . '.schedule') }}" class="link-hover link font-medium">All schedules</a>
            </div>
        </div>

        @if ($sailings->isEmpty())
            <div class="flex flex-col items-center gap-3 border-t border-base-300 px-6 py-14 text-center">
                <svg class="size-10 text-base-content/30" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.25" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21.63 14.66l-.41 1.86C20.51 19.72 18 22 14.38 22H9.62C6 22 3.49 19.72 2.78 16.52l-.41-1.86c-.2-.91.34-1.94 1.21-2.29L5 11.8l5.51-2.21a4.05 4.05 0 0 1 2.98 0L19 11.8l1.42.57c.87.35 1.41 1.38 1.21 2.29ZM19 11.8V8c0-1.65-1.35-3-3-3H8C6.35 5 5 6.35 5 8v3.8M14.5 5V3c0-.55-.45-1-1-1h-3c-.55 0-1 .45-1 1v2" /></svg>
                <p class="max-w-sm text-base-content/70">
                    Nothing leaves port today.
                    @if ($next)
                        The next sailing is {{ $port($next->departure_port) }} to {{ $port($next->arrival_port) }} on {{ NextSailings::at($next->departure_date, $next->departure_time)->format('D, M j') }}.
                    @endif
                </p>
                <a href="{{ $admin ? route('admin.schedule.add') : route('staff.schedule') }}" class="btn btn-outline btn-sm">{{ $admin ? 'Add a schedule' : 'See all schedules' }}</a>
            </div>
        @else
            {{-- Hour scale of the day chart; only where there is room for the chart --}}
            <div class="{{ $columns }} hidden border-t border-base-300 px-5 xl:grid" aria-hidden="true">
                <div class="col-span-2"></div>
                <div class="relative h-7 text-xs text-base-content/50">
                    @foreach ($axis['hours'] as $hour)
                        <span class="absolute top-1.5 -translate-x-1/2 whitespace-nowrap tabular-nums first:translate-x-0 last:-translate-x-full" style="left: {{ $hour['left'] }}%">{{ $hour['label'] }}</span>
                    @endforeach
                </div>
                <div class="col-span-2"></div>
            </div>

            <ul>
                @foreach ($sailings as $sailing)
                    @php
                        $past = in_array($sailing->state, ['Departed', 'Completed', 'Cancelled']);
                        $bar = $axis['bars'][$sailing->id];
                    @endphp
                    <li wire:key="sailing-{{ $sailing->id }}" class="border-t border-base-300">
                        <a href="{{ route($scope . '.schedule.seats', ['schedule' => $sailing->id]) }}"
                            class="{{ $columns }} px-5 transition-colors duration-150 ease-out hover:bg-base-200 {{ $focus }}"
                            aria-label="{{ $sailing->departs->format('g:i A') }}, {{ $port($sailing->from) }} to {{ $port($sailing->to) }}, {{ $sailing->vessel }}, {{ $sailing->sold }} of {{ $sailing->capacity }} seats sold, {{ $sailing->state }}. Open the seat plan.">
                            <div class="flex items-baseline gap-1 pb-1 pt-4 sm:py-4 {{ $past ? 'text-base-content/50' : '' }}">
                                <span class="font-display text-xl font-bold tabular-nums leading-none">{{ $sailing->departs->format('g:i') }}</span>
                                <span class="text-xs font-medium">{{ $sailing->departs->format('A') }}</span>
                            </div>

                            <div class="col-span-2 row-start-2 min-w-0 self-center pb-3 sm:col-span-1 sm:row-start-auto sm:py-3">
                                <p class="flex items-center gap-1.5 font-semibold {{ $past ? 'text-base-content/60' : '' }}">
                                    <span class="truncate">{{ $port($sailing->from) }}</span>
                                    {!! $arrow !!}
                                    <span class="truncate">{{ $port($sailing->to) }}</span>
                                </p>
                                <p class="truncate text-sm text-base-content/60">{{ $sailing->vessel }}, arrives {{ $sailing->arrives->format('g:i A') }}{{ $sailing->arrives->isSameDay($sailing->departs) ? '' : ' ' . $sailing->arrives->format('D') }}</p>
                            </div>

                            {{-- Day chart: the crossing from departure to arrival, and where "now" is --}}
                            <div class="relative hidden xl:block">
                                @foreach ($axis['hours'] as $hour)
                                    <span class="absolute inset-y-0 w-px bg-base-300/60" style="left: {{ $hour['left'] }}%"></span>
                                @endforeach
                                <span @class([
                                    'absolute top-1/2 h-2.5 -translate-y-1/2 rounded-full',
                                    'bg-base-300' => in_array($sailing->state, ['Departed', 'Completed']),
                                    'bg-primary' => $sailing->state === 'Scheduled',
                                    'bg-warning' => $sailing->state === 'Boarding soon',
                                    'border border-dashed border-base-content/40' => $sailing->state === 'Cancelled',
                                ]) style="left: {{ $bar['left'] }}%; width: {{ min($bar['width'], 100 - $bar['left']) }}%"></span>
                                @if ($axis['now'] !== null)
                                    <span class="absolute inset-y-0 w-0.5 -translate-x-1/2 bg-base-content" style="left: {{ $axis['now'] }}%"></span>
                                @endif
                            </div>

                            <div class="col-span-2 row-start-3 pb-4 sm:col-span-1 sm:row-start-auto sm:self-center sm:pb-0">
                                <div class="flex items-baseline justify-between gap-2 text-sm">
                                    <span class="text-base-content/60 sm:sr-only">Seats sold</span>
                                    <span class="tabular-nums"><span class="font-semibold">{{ $sailing->sold }}</span><span class="text-base-content/60"> / {{ $sailing->capacity }}</span></span>
                                    <span class="hidden tabular-nums text-base-content/60 sm:inline">{{ $sailing->percent }}%</span>
                                </div>
                                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-base-300/70">
                                    <div class="h-full rounded-full {{ $sailing->percent >= 90 ? 'bg-warning' : 'bg-primary' }}" style="width: {{ $sailing->percent }}%"></div>
                                </div>
                            </div>

                            <div class="col-start-2 row-start-1 self-end justify-self-end sm:col-start-auto sm:row-start-auto sm:self-center">
                                @include('admin.components.status', ['status' => $sailing->state])
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- The ledger: four figures, each one a door to the list behind it --}}
    <section class="grid gap-px overflow-hidden rounded-2xl border border-base-300 bg-base-300 sm:grid-cols-2 xl:grid-cols-4" aria-label="Key figures">
        @php
            $tile = 'group flex flex-col bg-base-100 p-5 transition-colors duration-150 ease-out hover:bg-base-200 ' . $focus;
            $label = 'flex items-center justify-between gap-3 text-sm font-medium text-base-content/60';
            $figure = 'mt-3 font-display text-4xl font-bold leading-none tabular-nums tracking-tight';
            $open = '<svg class="size-4 shrink-0 text-base-content/30 transition-transform duration-150 ease-out group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-base-content" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 19.5 15-15m0 0H8.25m11.25 0v11.25" /></svg>';
        @endphp

        <a href="{{ route($scope . '.booking') }}" class="{{ $tile }}">
            <p class="{{ $label }}">Bookings today {!! $open !!}</p>
            <p class="{{ $figure }}">{{ number_format($bookings['today']) }}</p>
            <p class="mt-2 text-sm text-base-content/60">{{ number_format($bookings['month']) }} in {{ $now->format('F') }}</p>
            <svg class="mt-4 h-8 w-full" viewBox="0 0 109 32" preserveAspectRatio="none" role="img" aria-label="Bookings per day, last 14 days">
                @foreach ($spark($bookings['daily']) as $bar)
                    <rect x="{{ $bar['x'] }}" y="{{ 32 - $bar['h'] }}" width="5" height="{{ $bar['h'] }}" class="{{ $bar['today'] ? 'fill-primary' : 'fill-base-content/20' }}" />
                @endforeach
            </svg>
            <p class="mt-1 text-xs text-base-content/50">Last 14 days</p>
        </a>

        <a href="{{ route($scope . '.record.payment', ['status' => 'Paid', 'month' => $now->format('Y-m')]) }}" class="{{ $tile }}">
            <p class="{{ $label }}">Paid revenue, {{ $now->format('F') }} {!! $open !!}</p>
            <p class="{{ $figure }} !text-3xl sm:!text-4xl xl:!text-3xl 2xl:!text-4xl">{{ $peso($revenue['month']) }}</p>
            <p class="mt-2 text-sm text-base-content/60">
                @if ($revenue['change'] !== null)
                    <span class="font-semibold {{ $revenue['change'] >= 0 ? 'text-success' : 'text-error' }}">{{ $revenue['change'] >= 0 ? 'Up' : 'Down' }} {{ abs($revenue['change']) }}%</span>
                    on {{ $revenue['lastMonthName'] }} ({{ $peso($revenue['lastMonth']) }})
                @else
                    {{ $peso($revenue['yearTotal']) }} so far in {{ $now->year }}
                @endif
            </p>
            <svg class="mt-4 h-8 w-full" viewBox="0 0 109 32" preserveAspectRatio="none" role="img" aria-label="Paid revenue per day, last 14 days">
                @foreach ($spark($revenue['daily']) as $bar)
                    <rect x="{{ $bar['x'] }}" y="{{ 32 - $bar['h'] }}" width="5" height="{{ $bar['h'] }}" class="{{ $bar['today'] ? 'fill-primary' : 'fill-base-content/20' }}" />
                @endforeach
            </svg>
            <p class="mt-1 text-xs text-base-content/50">Last 14 days</p>
        </a>

        <a href="{{ route($scope . '.record.payment', ['status' => 'Pending']) }}" class="{{ $tile }}">
            <p class="{{ $label }}">Payments pending {!! $open !!}</p>
            <p class="{{ $figure }} flex items-center gap-3">
                {{ number_format($pending['count']) }}
                @if ($pending['count'] > 0)
                    <span class="size-2.5 rounded-full bg-accent" aria-hidden="true"></span>
                @endif
            </p>
            <p class="mt-2 text-sm text-base-content/60">
                @if ($pending['count'] > 0)
                    {{ $peso($pending['amount']) }} waiting, the oldest since {{ $pending['oldest']?->format('M j') }}
                @else
                    Nothing is waiting to be paid
                @endif
            </p>
            <div class="mt-auto pt-4">
                <div class="h-2 overflow-hidden rounded-full bg-base-content/10" role="img" aria-label="{{ $pending['percent'] }}% of all payments are pending">
                    <div class="h-full rounded-full bg-accent" style="width: {{ $pending['percent'] }}%"></div>
                </div>
                <p class="mt-2 text-xs text-base-content/50">{{ $pending['percent'] }}% of all payments</p>
            </div>
        </a>

        <a href="{{ route($scope . '.schedule') }}" class="{{ $tile }}">
            <p class="{{ $label }}">Seats sold today {!! $open !!}</p>
            <p class="{{ $figure }}">{{ number_format($seats['sold']) }}<span class="ml-2 font-sans text-base font-medium tracking-normal text-base-content/60">of {{ number_format($seats['capacity']) }}</span></p>
            <p class="mt-2 text-sm text-base-content/60">
                @if ($sailings->isEmpty())
                    No sailings today
                @else
                    Across {{ $sailings->count() }} {{ Str::plural('sailing', $sailings->count()) }}
                @endif
            </p>
            <div class="mt-auto pt-4">
                <div class="h-2 overflow-hidden rounded-full bg-base-content/10" role="img" aria-label="{{ $seats['percent'] }}% of today's seats are sold">
                    <div class="h-full rounded-full bg-primary" style="width: {{ $seats['percent'] }}%"></div>
                </div>
                <p class="mt-2 text-xs text-base-content/50">{{ $seats['percent'] }}% full</p>
            </div>
        </a>
    </section>

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="{{ $panel }} xl:col-span-2" aria-labelledby="revenue-title">
            <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 px-5 pt-4">
                <h2 id="revenue-title" class="font-display text-lg font-semibold">Paid revenue in {{ $now->year }}</h2>
                <p class="text-sm text-base-content/60"><span class="font-display text-lg font-bold tabular-nums text-base-content">{{ $peso($revenue['yearTotal']) }}</span> this year</p>
            </div>
            <div class="relative p-5">
                {{-- revenueChart() is defined by the page (admin.index); it draws once, then follows $wire.sales --}}
                <div class="h-60" wire:ignore>
                    <canvas x-data x-effect="revenueChart($el, [...$wire.sales])" role="img" aria-label="Paid revenue for each month of {{ $now->year }}"></canvas>
                </div>
                @if ($revenue['yearTotal'] <= 0)
                    {{-- Covers the empty grid: twelve zero bars say nothing --}}
                    <div class="absolute inset-0 flex flex-col items-center justify-center gap-3 rounded-b-2xl bg-base-100 px-6 text-center">
                        <svg class="h-12 w-28 text-base-content/20" viewBox="0 0 112 48" fill="currentColor" aria-hidden="true">
                            @foreach ([14, 22, 18, 30, 26, 38, 24, 34, 44, 30, 20, 36] as $i => $h)
                                <rect x="{{ $i * 9.5 }}" y="{{ 48 - $h }}" width="6" height="{{ $h }}" rx="1.5" />
                            @endforeach
                        </svg>
                        <p class="font-semibold">No paid revenue in {{ $now->year }} yet</p>
                        <p class="max-w-sm text-sm text-base-content/60">Each month gets a bar once a booking is paid. Over-the-counter payments count when the booking is marked as paid.</p>
                    </div>
                @endif
            </div>
        </section>

        <section class="{{ $panel }} overflow-hidden" aria-labelledby="recent-title">
            <div class="flex items-center justify-between gap-3 px-5 py-4">
                <h2 id="recent-title" class="font-display text-lg font-semibold">Latest bookings</h2>
                <a href="{{ route($scope . '.booking') }}" class="link-hover link text-sm font-medium text-base-content/70">All bookings</a>
            </div>
            @if ($recentBookings->isEmpty())
                <div class="flex flex-col items-center gap-3 border-t border-base-300 px-6 py-10 text-center">
                    <p class="text-base-content/70">No bookings yet. Online bookings appear here as they are made.</p>
                    <a href="{{ route($scope . '.booking.add') }}" class="btn btn-outline btn-sm">Add a booking</a>
                </div>
            @else
                <ul>
                    @foreach ($recentBookings as $booking)
                        <li wire:key="recent-{{ $booking->id }}" class="border-t border-base-300">
                            <a href="{{ route($scope . '.booking.edit', ['booking' => $booking->id]) }}" class="flex items-center gap-3 px-5 py-3 transition-colors duration-150 ease-out hover:bg-base-200 {{ $focus }}">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold">{{ $booking->reference_number }}</p>
                                    <p class="truncate text-xs text-base-content/60">{{ $booking->contactPerson?->name }}@if ($booking->schedule), {{ $port($booking->schedule->departure_port) }} to {{ $port($booking->schedule->arrival_port) }}@endif</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-sm font-semibold tabular-nums">{{ $peso($booking->payment?->payment_amount) }}</p>
                                    <p class="text-xs text-base-content/60">{{ $booking->created_at?->diffForHumans(null, true, true) }} ago</p>
                                </div>
                                @include('admin.components.status', ['status' => $booking->status])
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="{{ $panel }} grid gap-px overflow-hidden !bg-base-300 md:grid-cols-2" aria-label="Breakdowns">
        <div class="bg-base-100 p-5">
        <h2 class="font-display text-lg font-semibold">Bookings by status</h2>
        @if ($statuses->isEmpty())
            <p class="mt-3 text-sm text-base-content/60">No bookings yet.</p>
        @else
            <ul class="mt-4 space-y-3.5">
                @foreach ($statuses as $status => $total)
                    <li>
                        <div class="flex items-center justify-between gap-3 text-sm">
                            @include('admin.components.status', ['status' => $status])
                            <span class="tabular-nums"><span class="font-semibold">{{ number_format($total) }}</span> <span class="text-base-content/60">{{ round($total / $statuses->sum() * 100) }}%</span></span>
                        </div>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-base-content/10">
                            <div @class([
                                'h-full rounded-full',
                                'bg-success' => in_array($status, ['Paid', 'Completed']),
                                'bg-warning' => $status === 'Pending',
                                'bg-error' => in_array($status, ['Canceled', 'Cancelled', 'Refunded']),
                                'bg-base-content/40' => ! in_array($status, ['Paid', 'Completed', 'Pending', 'Canceled', 'Cancelled', 'Refunded']),
                            ]) style="width: {{ $total / $statuses->sum() * 100 }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        </div>
        <div class="bg-base-100 p-5">
        <h2 class="font-display text-lg font-semibold">Payments by method</h2>
        @if ($methods->isEmpty())
            <p class="mt-3 text-sm text-base-content/60">No payments yet.</p>
        @else
            <ul class="mt-4 space-y-3.5">
                @foreach ($methods as $method => $total)
                    <li>
                        <div class="flex items-center justify-between gap-3 text-sm">
                            <span class="font-medium">{{ $method }}</span>
                            <span class="tabular-nums"><span class="font-semibold">{{ number_format($total) }}</span> <span class="text-base-content/60">{{ round($total / $methods->sum() * 100) }}%</span></span>
                        </div>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-base-content/10">
                            <div class="h-full rounded-full bg-primary" style="width: {{ $total / $methods->sum() * 100 }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        </div>
    </section>
</div>
