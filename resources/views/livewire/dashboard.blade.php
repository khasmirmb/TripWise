@php
    use App\Livewire\Dashboard;
    use App\Livewire\NextSailings;

    $user = auth()->user();
    $place = fn (?string $port) => trim(Str::replaceLast('Port', '', (string) $port));
    $peso = fn ($amount) => '₱ ' . number_format((float) $amount, 2);
    $photo = fn (?string $image) => asset('ferries/' . ($image ?: 'default.png'));

    $greeting = match (true) {
        $now->hour < 12 => 'Good morning',
        $now->hour < 18 => 'Good afternoon',
        default => 'Good evening',
    } . ', ' . ucfirst((string) $user->firstname);

    $lede = '';
    if (isset($sections['board'])) {
        $gone = $sections['board']->whereIn('state', ['Departed', 'Completed'])->count();
        $toGo = $sections['board']->whereNotIn('state', ['Departed', 'Completed', 'Cancelled', 'Canceled'])->count();
        $lede .= $sections['board']->isEmpty()
            ? 'No sailings on the timetable today.'
            : $sections['board']->count() . ' ' . Str::plural('sailing', $sections['board']->count()) . " today: $gone departed, $toGo still to leave.";
    } elseif (isset($sections['money'])) {
        $lede .= $peso($sections['money']['today']) . ' taken so far today.';
    }
    if (! $needs) {
        $lede .= ' Nothing needs you now.';
    }

    // The first three things this role can do; the first is the page's primary button
    $actions = array_slice(array_filter([
        ['bookings', 'Add booking', 'admin.booking.add'],
        ['scan', 'Scan tickets', 'admin.scan'],
        ['sailings', 'Add schedule', 'admin.schedule.add'],
        ['cargo', 'Vehicles and cargo', 'admin.cargo'],
        ['messages', 'Read messages', 'admin.message'],
        ['payments', 'See payments', 'admin.record.payment'],
    ], fn ($action) => $user->can($action[0])), 0, 3);

    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $panel = 'min-w-0 rounded-3xl border border-base-300 bg-base-100';
    $title = 'font-display text-2xl font-bold leading-tight tracking-tight';
    $more = 'inline-flex min-h-11 items-center rounded-lg text-sm font-semibold underline decoration-base-content/30 underline-offset-4 transition-colors duration-150 ease-out hover:decoration-base-content ' . $focus;
    // The public vessel picker's card: a hard ink edge answers the pointer
    $card = 'rounded-2xl border-2 border-base-300 transition duration-150 ease-out hover:-translate-y-0.5 hover:border-base-content hover:[box-shadow:4px_4px_0_0_oklch(var(--bc))] active:translate-y-0 active:[box-shadow:none] ' . $focus;
    // As many sailing cards to a line as fit, so the same section fills half a row or a whole one
    $cards = 'grid gap-4 grid-cols-[repeat(auto-fit,minmax(min(100%,13rem),1fr))]';
    $track = 'overflow-hidden rounded-full bg-base-content/10';
    $ferryIcon = '<svg class="size-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2.5 15h19l-2.3 4.3a1.5 1.5 0 0 1-1.3.7H6.1a1.5 1.5 0 0 1-1.3-.7L2.5 15Z" /><path d="M6 10h12a1 1 0 0 1 1 1v2.5H5V11a1 1 0 0 1 1-1Z" /><path d="M9 6h5.5a1 1 0 0 1 1 1v1.5H8V7a1 1 0 0 1 1-1Z" /><path d="M11 2.5h2V5h-2z" /></svg>';
    $arrow = '<svg class="size-5 shrink-0 text-base-content/50" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>';
@endphp

<div wire:poll.15s="refresh" class="space-y-6 lg:space-y-8">
    <x-bo.page :title="$greeting" :lede="$lede">
        <x-slot:actions>
            @foreach ($actions as [$ability, $label, $route])
                <a href="{{ route($route) }}" class="btn {{ $loop->first ? 'btn-primary' : 'btn-outline' }}">{{ $label }}</a>
            @endforeach
        </x-slot:actions>
    </x-bo.page>

    {{-- One card or six, the line is always full --}}
    @if ($needs)
        <section aria-labelledby="needs-title">
            <h2 id="needs-title" class="{{ $title }}">Needs you now</h2>
            <ul class="mt-4 grid grid-cols-[repeat(auto-fit,minmax(min(100%,18rem),1fr))] gap-4">
                @foreach ($needs as [$count, $what, $detail, $href])
                    <li>
                        <a href="{{ $href }}" class="{{ $card }} flex h-full items-center gap-4 bg-base-100 p-4 sm:px-6">
                            <span class="min-w-10 text-center font-display text-4xl font-extrabold leading-none tabular-nums">{{ $count }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold leading-snug">{{ $what }}</span>
                                <span class="block text-sm text-base-content/70">{{ $detail }}</span>
                            </span>
                            {!! $arrow !!}
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

        {{-- Next departure: everyone in the terminal works towards it --}}
        <section class="{{ $panel }} grid overflow-hidden {{ $next ? 'md:grid-cols-2 xl:grid-cols-3' : '' }}" aria-labelledby="next-title">
            @if ($next)
                <div class="relative min-h-48 border-b border-base-300 md:row-span-2 md:border-b-0 md:border-r xl:row-span-1">
                    <img src="{{ $photo($next->image) }}" alt="{{ $next->vessel }}" class="absolute inset-0 size-full object-cover">
                </div>
                <div class="min-w-0 p-6 md:pb-0 lg:p-8 lg:pb-0 xl:pb-8">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="next-title" class="font-semibold text-base-content/70">Next departure</h2>
                        @include('admin.components.status', ['status' => $next->state])
                    </div>
                    <p class="mt-3 font-display text-3xl font-extrabold leading-none tracking-tight lg:text-4xl">{{ $place($next->from) }} <span class="text-base-content/60">to</span> {{ $place($next->to) }}</p>
                    <p class="mt-3 text-base-content/70">{{ $next->vessel }}, leaves {{ $when($next->departs) }}</p>

                    {{-- The server prints the minutes; the page then counts the seconds itself --}}
                    <div class="mt-6" wire:key="countdown-{{ $next->id }}"
                        x-data="{ left: null, timer: null, init() { const end = Date.now() + {{ $next->departs->getTimestampMs() - $now->getTimestampMs() }}, tick = () => this.left = Math.max(0, end - Date.now()); tick(); this.timer = setInterval(tick, 1000) }, destroy() { clearInterval(this.timer) }, pad: (n) => String(Math.floor(n)).padStart(2, '0') }">
                        <p class="text-sm text-base-content/70">Leaves in</p>
                        <p class="font-display text-5xl font-extrabold leading-none tabular-nums tracking-tight lg:text-6xl" role="timer" aria-live="off">
                            <span x-show="left === null">{{ NextSailings::duration((int) $now->diffInMinutes($next->departs)) }}</span>
                            <span x-show="left !== null" x-cloak x-text="left <= 0 ? 'Now' : (left >= 86400000 ? Math.floor(left / 86400000) + 'd ' : '') + pad(left / 3600000 % 24) + ':' + pad(left / 60000 % 60) + ':' + pad(left / 1000 % 60)"></span>
                        </p>
                    </div>
                </div>
                <div class="flex min-w-0 flex-col justify-between px-6 pb-6 lg:px-8 lg:pb-8 xl:pl-0 xl:pt-8">
                        <div class="space-y-3 border-t border-dashed border-base-300 pt-5 xl:border-t-0 xl:pt-0">
                            @forelse ($next->classes as $class)
                                <div>
                                    <p class="flex items-baseline justify-between gap-3">
                                        <span class="font-semibold">{{ $class->type }}</span>
                                        <span class="text-sm tabular-nums text-base-content/70"><span class="font-display text-lg font-bold text-base-content">{{ $class->seats - $class->left }}</span> of {{ $class->seats }} seats taken</span>
                                    </p>
                                    <div class="mt-1.5 h-2 {{ $track }}" aria-hidden="true"><div class="h-full rounded-full bg-primary" style="width: {{ $class->seats ? ($class->seats - $class->left) / $class->seats * 100 : 0 }}%"></div></div>
                                </div>
                            @empty
                                <p class="text-sm text-base-content/70">This vessel has no fares yet, so no seats are on sale.</p>
                            @endforelse
                        </div>
                        @can('schedules')
                            <div class="mt-5 flex flex-wrap gap-3">
                                <a href="{{ route('admin.schedule.seats', ['schedule' => $next->id]) }}" class="btn btn-outline">Seat plan</a>
                                @can('scan')
                                    <a href="{{ route('admin.boarding') }}" class="btn btn-outline">Boarding list</a>
                                @endcan
                            </div>
                        @endcan
                </div>
                <div class="border-t border-base-300 p-6 md:col-span-2 lg:px-8 xl:col-span-3">
                    <x-trip-timeline :sailing="$next->trip" :notes="false" />
                </div>
            @else
                <div class="p-6 lg:p-8">
                    <h2 id="next-title" class="{{ $title }}">Nothing on the timetable</h2>
                    <p class="mt-2 text-base-content/70">No upcoming sailing is open for booking.</p>
                    @can('sailings')
                        <a href="{{ route('admin.schedule.add') }}" class="btn btn-outline mt-5">Add a schedule</a>
                    @endcan
                </div>
            @endif
        </section>

    @foreach ($rows as $row)
        @php
            // An inbox without unread messages leaves its place to the bookings beside it
            if (count($row) > 1 && in_array('messages', $row) && ! $sections['messages']['count']) {
                $row = array_values(array_diff($row, ['messages']));
            }
        @endphp
        <div wire:key="row-{{ implode('-', $row) }}" class="grid gap-6 {{ count($row) === 1 ? '' : ($row[0] === 'boarding' ? 'xl:grid-cols-2' : 'xl:grid-cols-3') }}">
            @foreach ($row as $section)
                @switch($section)
                    @case('board')
                        {{-- The terminal departures board of the public site, with how full each sailing is --}}
                        <section class="{{ $panel }} overflow-hidden" aria-labelledby="board-title">
                            <div class="flex h-1.5" aria-hidden="true">
                                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                                    <span class="flex-1" style="background: {{ $stripe }}"></span>
                                @endforeach
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 border-b border-base-300 px-5 py-4 lg:px-8">
                                <h2 id="board-title" class="{{ $title }}">Today's sailings</h2>
                                <div class="flex flex-wrap items-center gap-x-6">
                                    @if ($sections['board']->isNotEmpty())
                                        <p class="text-sm tabular-nums text-base-content/70"><span class="font-display text-lg font-bold text-base-content">{{ number_format($sections['board']->sum('taken')) }}</span> of {{ number_format($sections['board']->sum('capacity')) }} seats taken</p>
                                    @endif
                                    <a href="{{ route('admin.schedule') }}" class="{{ $more }}">All schedules</a>
                                </div>
                            </div>

                            @if ($sections['board']->isEmpty())
                                <div class="px-5 py-10 lg:px-8">
                                    <p class="font-display text-xl font-bold">Nothing leaves port today</p>
                                    @if ($next)
                                        <p class="mt-1 text-base-content/70">The next sailing is {{ $place($next->from) }} to {{ $place($next->to) }}, {{ $when($next->departs) }}.</p>
                                    @endif
                                    @can('sailings')
                                        <a href="{{ route('admin.schedule.add') }}" class="btn btn-outline mt-5">Add a schedule</a>
                                    @endcan
                                </div>
                            @else
                                @php
                                    // Four lines around now: the last one that left, then what is still to come
                                    $gone = $sections['board']->takeWhile(fn ($sailing) => $sailing->departs->lte($now))->count();
                                    $lines = $sections['board']->slice(max(0, min($gone - 1, $sections['board']->count() - 4)), 4);
                                @endphp
                                <ul class="divide-y divide-base-300">
                                    @foreach ($lines as $sailing)
                                        @php
                                            $cancelled = in_array($sailing->state, ['Cancelled', 'Canceled']);
                                            $past = $cancelled || in_array($sailing->state, ['Departed', 'Completed']);
                                            // Where the timetable puts the ferry on its crossing
                                            $crossing = max(1, $sailing->departs->diffInMinutes($sailing->arrives));
                                            $progress = in_array($sailing->state, ['Departed', 'Completed']) ? min(1, $sailing->departs->diffInMinutes($now) / $crossing) : 0;
                                        @endphp
                                        <li wire:key="sailing-{{ $sailing->id }}">
                                            <a href="{{ route('admin.schedule.seats', ['schedule' => $sailing->id]) }}"
                                                class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-3 px-5 py-4 transition-colors duration-150 ease-out hover:bg-base-200 active:bg-base-300 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary lg:grid-cols-[8.5rem_minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,11rem)_8.5rem] lg:gap-x-8 lg:px-8">
                                                <span class="flex items-end gap-1.5 {{ $past ? 'text-base-content/60' : '' }}">
                                                    <span class="flex gap-0.5" aria-hidden="true">
                                                        @foreach (str_split($sailing->departs->format('g:i')) as $char)
                                                            @if ($char === ':')
                                                                <span class="flex h-11 items-center font-display text-3xl font-bold text-base-content/50">:</span>
                                                            @else
                                                                <span class="relative flex h-11 w-7 items-center justify-center rounded-md bg-base-content/10 font-display text-3xl font-bold tabular-nums after:absolute after:inset-x-0 after:top-1/2 after:h-px after:bg-base-100">{{ $char }}</span>
                                                            @endif
                                                        @endforeach
                                                    </span>
                                                    <span class="pb-1 text-sm font-semibold" aria-hidden="true">{{ $sailing->departs->format('A') }}</span>
                                                    <span class="sr-only">{{ $sailing->departs->format('g:i A') }}</span>
                                                </span>

                                                <span class="col-span-2 row-start-2 block min-w-0 lg:col-span-1 lg:row-start-auto">
                                                    <span class="flex items-baseline justify-between gap-3 font-display text-xl font-bold leading-tight {{ $past ? 'text-base-content/70' : '' }}">
                                                        <span class="truncate">{{ $place($sailing->from) }}</span>
                                                        <span class="sr-only">to</span>
                                                        <span class="truncate text-right">{{ $place($sailing->to) }}</span>
                                                    </span>
                                                    <span class="relative mt-2 block h-6" aria-hidden="true">
                                                        <span class="absolute inset-x-1 top-1/2 border-t-2 border-dotted border-base-content/30"></span>
                                                        <span class="absolute left-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full bg-base-content"></span>
                                                        <span class="absolute right-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full border-2 border-base-content bg-base-100"></span>
                                                        @if (! $cancelled)
                                                            <span class="absolute top-0 text-primary" style="left: calc(1rem + (100% - 3.5rem) * {{ round($progress, 3) }})">{!! $ferryIcon !!}</span>
                                                        @endif
                                                    </span>
                                                    <span class="mt-1 block text-sm text-base-content/70">{{ NextSailings::duration($crossing) }}, arrives {{ $sailing->arrives->format('g:i A') }}{{ $sailing->arrives->isSameDay($sailing->departs) ? '' : ' ' . $sailing->arrives->format('D') }}</span>
                                                </span>

                                                <span class="row-start-3 flex min-w-0 items-center gap-3 lg:row-start-auto">
                                                    <img src="{{ $photo($sailing->image) }}" alt="" loading="lazy" class="size-14 shrink-0 rounded-xl object-cover">
                                                    <span class="min-w-0">
                                                        <span class="block truncate font-semibold">{{ $sailing->vessel }}</span>
                                                        <span class="block truncate text-sm text-base-content/70">Trip {{ $sailing->number }}</span>
                                                    </span>
                                                </span>

                                                <span class="row-start-3 block w-32 lg:row-start-auto lg:w-auto">
                                                    @if ($sailing->capacity)
                                                        <span class="flex items-baseline justify-between gap-2 text-sm tabular-nums text-base-content/70">
                                                            <span><span class="font-display text-lg font-bold text-base-content">{{ $sailing->taken }}</span> of {{ $sailing->capacity }}<span class="sr-only"> seats taken</span></span>
                                                            <span>{{ $sailing->percent }}%</span>
                                                        </span>
                                                        <span class="mt-1.5 block h-2 {{ $track }}" aria-hidden="true"><span class="block h-full rounded-full {{ $past ? 'bg-base-content/40' : 'bg-primary' }}" style="width: {{ $sailing->percent }}%"></span></span>
                                                    @else
                                                        <span class="text-sm text-base-content/70">No fares set</span>
                                                    @endif
                                                </span>

                                                <span class="col-start-2 row-start-1 justify-self-end text-right lg:col-start-auto lg:row-start-auto">
                                                    @include('admin.components.status', ['status' => $sailing->state])
                                                    @if (in_array($sailing->state, ['Scheduled', 'Check-in open', 'Boarding']))
                                                        <span class="mt-1 block whitespace-nowrap text-sm tabular-nums text-base-content/70">{{ $sailing->state === 'Boarding' ? 'Closes ' . $sailing->trip->stepTime('closes') : 'Boarding ' . $sailing->trip->timeline()['boarding']->format('g:i A') }}</span>
                                                    @endif
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                                @if ($sections['board']->count() > $lines->count())
                                    <p class="border-t border-base-300 px-5 py-2 lg:px-8"><a href="{{ route('admin.schedule') }}" class="{{ $more }}">See all {{ $sections['board']->count() }} sailings today</a></p>
                                @endif
                            @endif
                        </section>
                        @break

                    @case('boarding')
                        <x-bo.panel title="Boarding" hint="Paid passengers checked in at the gate">
                            <x-slot:actions><a href="{{ route('admin.boarding') }}" class="{{ $more }}">Boarding lists</a></x-slot:actions>
                            @if ($sections['boarding']->isEmpty())
                                <p class="text-base-content/70">No sailing is open, so there is nobody to board.</p>
                            @else
                                <div class="{{ $cards }}">
                                    @foreach ($sections['boarding']->take(count($row) > 1 ? 2 : 4) as $sailing)
                                        <a wire:key="boarding-{{ $sailing->id }}" href="{{ route('admin.boarding') }}" class="{{ $card }} block p-4">
                                            <span class="block font-semibold">{{ $place($sailing->from) }} to {{ $place($sailing->to) }}</span>
                                            <span class="block text-sm text-base-content/70">{{ $sailing->vessel }}, {{ $when($sailing->departs) }}</span>
                                            <span class="mt-4 flex items-baseline gap-2"><span class="font-display text-4xl font-extrabold leading-none tabular-nums">{{ $sailing->boarded }}</span><span class="text-sm text-base-content/70">{{ $sailing->expected ? "of {$sailing->expected} on board, " . ($sailing->expected - $sailing->boarded) . ' to go' : 'paid passengers yet' }}</span></span>
                                            <span class="mb-2 mt-5 block h-2 {{ $track }}" aria-hidden="true"><span class="block h-full rounded-full bg-primary" style="width: {{ $sailing->expected ? $sailing->boarded / $sailing->expected * 100 : 0 }}%"></span></span>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </x-bo.panel>
                        @break

                    @case('vehicles')
                        <x-bo.panel title="Cargo Deck" hint="Vehicles booked on the next sailings">
                            <x-slot:actions><a href="{{ route('admin.cargo') }}" class="{{ $more }}">Vehicles and cargo</a></x-slot:actions>
                            @if ($sections['vehicles']->isEmpty())
                                <p class="text-base-content/70">No sailing is open, so there is nothing to load.</p>
                            @else
                                <div class="{{ $cards }}">
                                    @foreach ($sections['vehicles']->take(count($row) > 1 ? 2 : 4) as $sailing)
                                        <a wire:key="vehicles-{{ $sailing->id }}" href="{{ route('admin.cargo', ['sailing' => $sailing->id]) }}" class="{{ $card }} block p-4">
                                            <span class="block font-semibold">{{ $place($sailing->from) }} to {{ $place($sailing->to) }}</span>
                                            <span class="block text-sm text-base-content/70">{{ $sailing->vessel }}, {{ $when($sailing->departs) }}</span>
                                            @if ($sailing->deck)
                                                <span class="mt-4 flex items-baseline gap-2"><span class="font-display text-4xl font-extrabold leading-none tabular-nums">{{ \App\Models\BookingCargo::amount($sailing->vehicles) }}</span><span class="text-sm text-base-content/70">of {{ $sailing->deck }} spaces taken</span></span>
                                                @if ($sailing->deck <= 40)
                                                    {{-- The deck from above: one bay per space --}}
                                                    <span class="mt-3 flex flex-wrap gap-1" aria-hidden="true">
                                                        @for ($bay = 0; $bay < $sailing->deck; $bay++)
                                                            <span class="h-6 w-3.5 rounded-[4px] border {{ $bay < $sailing->vehicles ? 'border-primary bg-primary' : 'border-base-content/40' }}"></span>
                                                        @endfor
                                                    </span>
                                                @else
                                                    <span class="mt-3 block h-2 {{ $track }}" aria-hidden="true"><span class="block h-full rounded-full bg-primary" style="width: {{ min(100, $sailing->vehicles / $sailing->deck * 100) }}%"></span></span>
                                                @endif
                                            @else
                                                <span class="mt-4 block text-sm text-base-content/70">This vessel takes no vehicles</span>
                                            @endif
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </x-bo.panel>
                        @break

                    @case('money')
                        @php $money = $sections['money']; @endphp
                        <x-bo.panel title="Money taken" class="xl:col-span-2">
                            <x-slot:actions><a href="{{ route('admin.record.payment') }}" class="{{ $more }}">All payments</a></x-slot:actions>

                            <dl class="grid gap-x-8 gap-y-5 border-b border-dashed border-base-300 pb-6 sm:grid-cols-2">
                                <div>
                                    <dt class="text-sm text-base-content/70">Today</dt>
                                    <dd class="font-display text-4xl font-extrabold leading-tight tabular-nums tracking-tight 2xl:text-5xl">{{ $peso($money['today']) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm text-base-content/70">{{ $now->format('F') }}</dt>
                                    <dd class="font-display text-4xl font-extrabold leading-tight tabular-nums tracking-tight 2xl:text-5xl">{{ $peso($money['month']) }}</dd>
                                    @if ($money['change'] !== null)
                                        <dd class="mt-1 text-sm text-base-content/70"><span class="font-semibold text-base-content">{{ $money['change'] >= 0 ? 'Up' : 'Down' }} {{ abs($money['change']) }}%</span> on {{ $money['lastMonthName'] }} ({{ $peso($money['lastMonth']) }})</dd>
                                    @endif
                                </div>
                            </dl>

                            <div class="mt-5 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                                <h3 class="font-semibold">Paid each month in {{ $now->year }}</h3>
                                <p class="text-sm tabular-nums text-base-content/70">{{ $peso($money['yearTotal']) }} this year</p>
                            </div>
                            @if ($money['yearTotal'] > 0)
                                {{-- revenueChart() is defined by the page (admin.index); it draws once, then follows $wire.sales --}}
                                <div class="mt-2 h-48" wire:ignore wire:key="revenue-chart">
                                    <canvas x-data x-effect="revenueChart($el, [...$wire.sales])" aria-hidden="true"></canvas>
                                </div>
                                <table class="sr-only">
                                    <caption>Paid each month in {{ $now->year }}</caption>
                                    @foreach ($money['year'] as $month => $amount)
                                        <tr><th scope="row">{{ $now->copy()->startOfYear()->addMonths($month)->format('F') }}</th><td>{{ $peso($amount) }}</td></tr>
                                    @endforeach
                                </table>
                            @else
                                <p class="mt-3 text-base-content/70">No paid revenue in {{ $now->year }} yet. Each month gets a bar once a booking is paid.</p>
                            @endif

                            @if ($money['methods'])
                                <h3 class="mt-6 font-semibold">How people paid in {{ $now->format('F') }}</h3>
                                <ul class="mt-3 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                                    @foreach ($money['methods'] as $method => $amount)
                                        <li>
                                            <div class="flex items-baseline justify-between gap-3">
                                                <span>{{ $method }}</span>
                                                <span class="font-semibold tabular-nums">{{ $peso($amount) }}</span>
                                            </div>
                                            <div class="mt-1.5 h-2 {{ $track }}" aria-hidden="true"><div class="h-full rounded-full bg-primary" style="width: {{ $amount / $money['month'] * 100 }}%"></div></div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </x-bo.panel>
                        @break

                    @case('unpaid')
                        @php $unpaid = $sections['unpaid']; @endphp
                        <x-bo.panel title="To pay at the counter" class="flex flex-col">
                            @if (! $unpaid['count'])
                                <p class="text-base-content/70">No booking is waiting to be paid. Counter bookings show up here with the time their places are given back.</p>
                            @else
                                <p class="text-base-content/70"><span class="font-display text-3xl font-extrabold tabular-nums text-base-content">{{ $peso($unpaid['amount']) }}</span> from {{ $unpaid['count'] }} {{ Str::plural('booking', $unpaid['count']) }}</p>
                                <ul class="mt-3 divide-y divide-dashed divide-base-300">
                                    @foreach ($unpaid['list'] as $booking)
                                        <li wire:key="unpaid-{{ $booking->id }}">
                                            <a href="{{ route('admin.record.payment', [$user->can('collect') ? 'collect' : 'search' => $booking->reference_number]) }}" class="-mx-3 block rounded-xl px-3 py-3 transition-colors duration-150 ease-out hover:bg-base-200 active:bg-base-300 {{ $focus }}">
                                                <span class="flex items-baseline justify-between gap-4 font-semibold">
                                                    <span class="truncate">{{ $booking->contactPerson?->name }}</span>
                                                    <span class="shrink-0 tabular-nums">{{ $peso($booking->payment->payment_amount) }}</span>
                                                </span>
                                                <span class="block truncate text-sm text-base-content/70">{{ $booking->reference_number }}</span>
                                                <span class="block text-sm {{ $booking->lapses->diffInMinutes($now) < 120 ? 'font-semibold text-error' : 'text-base-content/70' }}">Hold lapses {{ $when($booking->lapses) }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ $unpaid['href'] }}" class="{{ $more }} mt-auto self-start">See all unpaid</a>
                            @endif
                        </x-bo.panel>
                        @break

                    @case('bookings')
                        @php $bookings = $sections['bookings']; @endphp
                        <x-bo.panel title="Latest bookings" :hint="number_format($bookings['today']) . ' today, ' . number_format($bookings['month']) . ' in ' . $now->format('F')" :class="count($row) > 1 ? 'xl:col-span-2' : ''">
                            <x-slot:actions><a href="{{ route('admin.booking') }}" class="{{ $more }}">All bookings</a></x-slot:actions>
                            @if ($bookings['list']->isEmpty())
                                <p class="text-base-content/70">No bookings yet. Online bookings appear here as they are made.</p>
                            @else
                                <ul class="grid gap-4 md:grid-cols-2 {{ count($row) > 1 ? '' : 'xl:grid-cols-3' }}">
                                    @foreach ($bookings['list']->take(count($row) > 1 ? 4 : 6) as $booking)
                                        <li wire:key="recent-{{ $booking->id }}" class="min-w-0 {{ $loop->index > 2 ? 'hidden md:block' : '' }}">
                                            {{-- A ticket: the trip, a perforation, and the stub with the fare --}}
                                            <a href="{{ route('admin.booking.edit', ['booking' => $booking->id]) }}" class="{{ $card }} flex h-full">
                                                <span class="min-w-0 flex-1 p-4">
                                                    <span class="block truncate font-display text-xl font-bold leading-tight">{{ $place($booking->schedule->departure_port) }}</span>
                                                    <span class="block truncate font-display text-xl font-bold leading-tight"><span class="text-base-content/60">to</span> {{ $place($booking->schedule->arrival_port) }}</span>
                                                    <span class="mt-2 block truncate text-sm font-semibold">{{ $booking->contactPerson?->name }}</span>
                                                    <span class="block truncate text-sm text-base-content/70">{{ $booking->passengers_count }} {{ Str::plural('passenger', $booking->passengers_count) }}</span>
                                                    <span class="block truncate text-sm text-base-content/70">{{ $booking->reference_number }}</span>
                                                </span>
                                                <span class="flex w-32 shrink-0 flex-col items-end justify-between gap-2 border-l-2 border-dashed border-base-300 p-4 text-right">
                                                    @include('admin.components.status', ['status' => $booking->status])
                                                    <span>
                                                        <span class="block font-semibold tabular-nums">{{ $peso($booking->payment?->payment_amount) }}</span>
                                                        <span class="block text-sm text-base-content/70">{{ $booking->created_at?->diffForHumans(null, true, true) }} ago</span>
                                                    </span>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </x-bo.panel>
                        @break

                    @case('messages')
                        <x-bo.panel title="Unread messages">
                            <x-slot:actions><a href="{{ route('admin.message') }}" class="{{ $more }}">Inbox</a></x-slot:actions>
                            @if (! $sections['messages']['count'])
                                <p class="text-base-content/70">Every message has been read.</p>
                            @else
                                <ul class="-mt-2 divide-y divide-dashed divide-base-300">
                                    @foreach ($sections['messages']['list'] as $message)
                                        <li wire:key="message-{{ $message->id }}">
                                            <a href="{{ route('admin.message', ['filter' => 'unread']) }}" class="-mx-3 block rounded-xl px-3 py-3 transition-colors duration-150 ease-out hover:bg-base-200 active:bg-base-300 {{ $focus }}">
                                                <span class="flex items-baseline justify-between gap-3">
                                                    <span class="truncate font-semibold">{{ $message->subject }}</span>
                                                    <span class="shrink-0 text-sm text-base-content/70">{{ $message->created_at?->diffForHumans(null, true, true) }} ago</span>
                                                </span>
                                                <span class="block truncate text-sm text-base-content/70">{{ $message->email }}</span>
                                                <span class="mt-0.5 line-clamp-2 text-sm">{{ $message->message }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                                @if ($sections['messages']['count'] > $sections['messages']['list']->count())
                                    <a href="{{ route('admin.message', ['filter' => 'unread']) }}" class="{{ $more }}">See all {{ number_format($sections['messages']['count']) }} unread</a>
                                @endif
                            @endif
                        </x-bo.panel>
                        @break

                    @case('watch')
                        <x-bo.panel title="Sailings to look at">
                            <div class="grid gap-8 lg:grid-cols-3">
                                @foreach ([
                                    ['filling', 'Filling up', Dashboard::FILLING . '% or more of the seats are taken', 'No sailing is close to full.'],
                                    ['empty', 'Leaving nearly empty', 'Within two days, under ' . Dashboard::NEARLY_EMPTY . '% taken', 'No nearly empty sailing in the next two days.'],
                                    ['idle', 'Vessels with no sailing ahead', 'Not on the timetable', 'Every vessel is on the timetable.'],
                                ] as [$key, $heading, $hint, $none])
                                    @php $items = $sections['watch'][$key]; @endphp
                                    <div class="min-w-0">
                                        <div class="flex items-end gap-3">
                                            <p class="font-display text-5xl font-extrabold leading-none tabular-nums">{{ $items->count() }}</p>
                                            <div>
                                                <h3 class="font-semibold leading-tight">{{ $heading }}</h3>
                                                <p class="text-sm text-base-content/70">{{ $hint }}</p>
                                            </div>
                                        </div>
                                        <ul class="mt-4 divide-y divide-dashed divide-base-300 border-t border-base-300">
                                            @forelse ($items->take(2) as $item)
                                                <li wire:key="{{ $key }}-{{ $item->id }}">
                                                    <a href="{{ $key === 'idle' ? route('admin.schedule.add') : route('admin.schedule.seats', ['schedule' => $item->id]) }}" class="-mx-3 flex items-center gap-3 rounded-xl px-3 py-3 transition-colors duration-150 ease-out hover:bg-base-200 active:bg-base-300 {{ $focus }}">
                                                        <img src="{{ $photo($item->image) }}" alt="" loading="lazy" class="size-12 shrink-0 rounded-xl object-cover">
                                                        @if ($key === 'idle')
                                                            <span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $item->name }}</span><span class="block text-sm text-base-content/70">Add a schedule</span></span>
                                                        @else
                                                            <span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $place($item->from) }} to {{ $place($item->to) }}</span><span class="block truncate text-sm text-base-content/70">{{ $item->vessel }}, {{ $when($item->departs) }}</span></span>
                                                            <span class="shrink-0 text-sm tabular-nums"><span class="font-display text-lg font-bold">{{ $item->taken }}</span> of {{ $item->capacity }}</span>
                                                        @endif
                                                    </a>
                                                </li>
                                            @empty
                                                <li class="py-3 text-base-content/70">{{ $none }}</li>
                                            @endforelse
                                        </ul>
                                        @if ($items->count() > 2)
                                            <a href="{{ route($key === 'idle' ? 'admin.schedule.add' : 'admin.schedule') }}" class="{{ $more }}">and {{ $items->count() - 2 }} more</a>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </x-bo.panel>
                        @break
                @endswitch
            @endforeach
        </div>
    @endforeach
</div>
