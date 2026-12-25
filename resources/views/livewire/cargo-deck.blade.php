@php
    $board = \App\Livewire\NextSailings::class;
    $amount = \App\Models\BookingCargo::amount(...);
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));
    $shape = fn ($name) => match (true) {
        Str::contains($name, ['motor', 'bike', 'scooter', 'tricycle'], true) => 'motorcycle',
        Str::contains($name, ['truck', 'bus', 'trailer'], true) => 'truck',
        default => 'car',
    };
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $press = "transition duration-150 ease-out active:scale-[.98] motion-reduce:transition-none $focus";
@endphp

<div class="space-y-8" @if ($ready) wire:poll.15s @endif
    x-data="{
        picked: null, undoing: null, undoName: '',
        pick(id) { this.picked = id; document.getElementById('line-' + id)?.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }) },
    }">

    {{-- Vehicles seen from above, front to the right; see .veh for how loaded, waiting and unpaid are drawn --}}
    <svg class="absolute size-0" width="0" height="0" aria-hidden="true">
        <symbol id="veh-car" viewBox="0 0 100 48">
            <path d="M58 7V3h7v4M58 41v4h7v-4" fill="none" />
            <rect class="veh-body" x="4" y="7" width="92" height="34" rx="12" />
            <path class="veh-glass" d="M60 13.5 71 11q4 13 0 26l-11-2.5q2.5-10.5 0-21ZM29 14l-9-2q-3.5 12 0 24l9-2q-2-10 0-20Z" />
            <path d="M34 11.5h21M34 36.5h21M91 14v4M91 30v4" fill="none" />
        </symbol>
        <symbol id="veh-truck" viewBox="0 0 100 48">
            <path d="M62 24h10M76 8V3h6v5M76 40v5h6v-5" fill="none" />
            <rect class="veh-body" x="70" y="8" width="26" height="32" rx="6" />
            <path class="veh-glass" d="M81 13h7q3 11 0 22h-7Z" />
            <rect class="veh-body" x="4" y="4" width="60" height="40" rx="3" />
            <path d="M19 9v30M34 9v30M49 9v30" fill="none" />
        </symbol>
        <symbol id="veh-motorcycle" viewBox="0 0 100 48">
            <rect class="veh-body" x="8" y="20" width="24" height="8" rx="4" />
            <rect class="veh-body" x="70" y="20" width="24" height="8" rx="4" />
            <path d="M68 7q7 17 0 34" fill="none" stroke-width="4" stroke-linecap="round" />
            <path class="veh-body" d="M24 24q4-8 14-7 8 1 14-2 14-5 22 9-8 14-22 9-6-3-14-2-10 1-14-7Z" />
            <path class="veh-glass" d="M30 24q3-4 10-3.5t12-.5v8q-5 0-12-.5T30 24Z" />
        </symbol>
    </svg>

    <style>
        .veh { --veh: oklch(var(--b1)); --glass: oklch(var(--bc) / .12); width: 6rem; height: 2.875rem; overflow: visible; stroke: currentColor; stroke-width: 2; stroke-linejoin: round; transition: transform .45s cubic-bezier(.2, .8, .3, 1); }
        .veh-body { fill: var(--veh); transition: fill .3s ease-out; }
        .veh-glass { fill: var(--glass); stroke-width: 1.5; }
        .veh-loaded { --veh: oklch(var(--p)); --glass: oklch(var(--b1)); }
        .veh-unpaid { stroke-dasharray: 4 3; }

        /* The deck: bow up on a phone, bow to the right on a wide screen. At most --lane places in a row. */
        .deck { border: 3px solid oklch(var(--bc)); border-radius: 50% 50% 1.25rem 1.25rem / 6rem 6rem 1.25rem 1.25rem; padding: 5rem .75rem 0; background: oklch(var(--b1)); }
        .deck-places { display: grid; grid-auto-flow: dense; grid-template-columns: repeat(auto-fill, minmax(5.25rem, 1fr)); gap: .5rem; }
        .deck-cell { grid-row: span var(--span); display: grid; gap: .5rem; }
        .deck-half { min-height: 4.5rem; }
        .deck-half .veh { width: 3.5rem; height: 1.7rem; }
        .deck-place { min-height: 9.5rem; }
        .deck-car { width: 2.875rem; height: 6rem; display: grid; grid-template: 100% / 100%; place-items: center; }
        .deck-car .veh { transform: rotate(-90deg); }
        .deck-long { width: 3.875rem; height: 8rem; }
        .deck-long .veh { width: 8rem; height: 3.875rem; }
        .deck-ramp { margin: .75rem auto 0; width: 60%; height: 1.75rem; border: 3px solid oklch(var(--bc)); border-bottom: 0; }
        @media (min-width: 640px) {
            .deck { display: flex; border-radius: 1.25rem 9rem 9rem 1.25rem / 1.25rem min(50%, 7rem) min(50%, 7rem) 1.25rem; padding: 1rem 4.5rem 1rem 0; }
            .deck-places { flex: 1; min-width: 0; align-content: center; grid-template-columns: repeat(auto-fill, minmax(max(5.25rem, (100% - (var(--lane) - 1) * .5rem) / var(--lane)), 1fr)); }
            .deck-place { min-height: 6.5rem; }
            .deck-cell { grid-row: auto; grid-column: span var(--span); }
            .deck-half { min-height: 3rem; }
            .deck-car { width: 100%; height: 2.875rem; }
            .deck-car .veh { width: min(100%, 6rem); transform: translateX(-.25rem); }
            .deck-car .veh-loaded { transform: none; }
            .deck-long { width: 100%; height: 3.875rem; }
            .deck-long .veh { width: min(100%, 8rem); }
            .deck-ramp { order: -1; margin: auto .75rem auto 0; width: 2rem; height: 55%; min-height: 5rem; border: 3px solid oklch(var(--bc)); border-left: 0; }
        }
        @media (prefers-reduced-motion: reduce) { .veh, .veh-body { transition: none; } }

        /* On paper only the loading list is left, in ink on white whatever the theme */
        @media print {
            :root, [data-theme] { --b1: 1 0 0; --b2: 1 0 0; --b3: .8 0 0; --bc: .15 0 0; }
            .bo header, .bo .drawer-side, .bo footer { display: none !important; }
            .bo main { max-width: none !important; padding: 0 !important; }
            .bo, .bo .drawer-content { background: #fff !important; min-height: 0 !important; }
            @page { margin: 14mm; }
        }
    </style>

    <div class="print:hidden">
        <x-bo.page title="Vehicles and cargo" lede="See what is booked on the cargo deck, and tick each item as it goes on board.">
            <x-slot:actions>
                @if ($ready && $lines->isNotEmpty())
                    <button type="button" class="btn btn-outline" onclick="window.print()">
                        <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 8.25v-4.5h10.5v4.5M6.75 17.25H4.5a1.5 1.5 0 0 1-1.5-1.5v-6a1.5 1.5 0 0 1 1.5-1.5h15a1.5 1.5 0 0 1 1.5 1.5v6a1.5 1.5 0 0 1-1.5 1.5h-2.25M6.75 13.5h10.5v6.75H6.75z" /></svg>
                        Print loading list
                    </button>
                @endif
            </x-slot:actions>
        </x-bo.page>
    </div>

    @if (! $ready)
        {{-- The owner has not run the cargo migration yet: nothing can be booked or loaded, so say so instead of failing --}}
        <section class="grid items-center gap-x-12 gap-y-8 rounded-3xl border border-base-300 bg-base-100 p-5 sm:p-8 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
            <div class="rounded-2xl bg-secondary/10 p-4 sm:p-6" aria-hidden="true">
                <div class="deck" style="--lane: 4">
                    <div class="deck-places">
                        @foreach (['car', 'car', 'motorcycle', null, 'truck', 'car', null, null] as $kind)
                            <div class="deck-place grid place-items-center rounded-xl border-2 border-dashed border-base-content/20 {{ $loop->index > 5 ? 'max-sm:hidden' : '' }}">
                                @if ($kind)
                                    <span class="deck-car opacity-60"><svg class="veh veh-unpaid"><use href="#veh-{{ $kind }}" /></svg></span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="deck-ramp"></div>
                </div>
            </div>
            <div class="max-w-prose max-xl:order-first">
                <h2 class="font-display text-2xl font-bold tracking-tight sm:text-3xl">The cargo deck opens after the database update</h2>
                <p class="mt-3 text-base-content/70">TripWise needs one database update before customers can book vehicles and cargo. Until then a booking holds passengers only, so there is nothing to load.</p>
                <h3 class="mt-6 font-semibold">After the update, this page shows</h3>
                <ul class="mt-2 divide-y divide-base-300 border-y border-base-300 text-sm">
                    @foreach (['Each sailing’s cargo deck, with every booked vehicle and its plate', 'How many places are left', 'The cargo of each booking, who owns it and whether it is paid', 'A loading list to tick off or print'] as $item)
                        <li class="py-2.5">{{ $item }}</li>
                    @endforeach
                </ul>
                <p class="mt-5 text-sm text-base-content/70">
                    @can('settings')
                        On the server, back up the database, then run <code class="rounded-md border border-base-300 bg-base-200 px-1.5 py-0.5 font-semibold text-base-content">php artisan migrate</code>
                    @else
                        Ask your administrator when the update is planned.
                    @endcan
                </p>
                @can('schedules')
                    <a href="{{ route('admin.schedule') }}" class="btn btn-outline mt-5">See the schedules</a>
                @endcan
            </div>
        </section>
    @else
        <div class="space-y-4 print:hidden">
            {{-- Day strip --}}
            <div role="group" aria-label="Day" class="-mx-1 flex snap-x scroll-px-1 gap-2 overflow-x-auto p-1 [scrollbar-width:thin]"
                x-init="$el.scrollLeft = ($el.querySelector('[aria-pressed=true]')?.offsetLeft ?? 0) - $el.offsetLeft - 96">
                @foreach ($days as $day)
                    @php
                        $date = $day->toDateString();
                        $sails = $byDay->get($date, collect());
                        $shown = $current?->departure_date === $date;
                        $count = $sails->sum(fn ($s) => $booked[$s->id]['vehicle'] ?? 0);
                        $note = $sails->isEmpty() ? 'No trips' : ($count ? $count . ' ' . Str::plural('vehicle', $count) : 'No vehicles');
                    @endphp
                    <button type="button" wire:key="day-{{ $date }}" wire:click="showDay('{{ $date }}')" aria-pressed="{{ $shown ? 'true' : 'false' }}" @disabled($sails->isEmpty())
                        aria-label="{{ $day->format('l, F j') }}, {{ strtolower($note) }}"
                        class="{{ $press }} flex w-[5.5rem] shrink-0 snap-start flex-col items-center rounded-2xl border px-1 py-2.5
                            {{ $shown ? 'border-primary bg-primary text-primary-content' : ($sails->isEmpty() ? 'cursor-not-allowed border-dashed border-base-300 text-base-content/50' : 'border-base-300 bg-base-100 hover:border-base-content') }}">
                        <span class="text-xs font-medium">{{ $day->isToday() ? 'Today' : $day->format('D') }}</span>
                        <span class="font-display text-2xl font-bold leading-tight">{{ $day->format('j') }}</span>
                        <span class="text-xs">{{ $day->format('M') }}</span>
                        <span class="mt-1.5 whitespace-nowrap text-xs font-semibold tabular-nums {{ $shown || ! $count ? '' : 'text-primary' }}">{{ $note }}</span>
                    </button>
                @endforeach
            </div>

            {{-- That day's sailings, picked like the vessels on the public site --}}
            @if ($current && $byDay->has($current->departure_date))
                {{-- One line however many sail that day; keyed by day so the chosen one is scrolled into view again --}}
                <div role="group" aria-label="Sailing" wire:key="sailings-{{ $current->departure_date }}" class="relative -mx-1 flex snap-x scroll-px-1 gap-3 overflow-x-auto px-1 pb-2 pt-1 [scrollbar-width:thin]"
                    x-init="$nextTick(() => { const on = $el.querySelector('[aria-pressed=true]'); if (on) $el.scrollLeft = on.offsetLeft - ($el.clientWidth - on.offsetWidth) / 2 })">
                    @foreach ($byDay[$current->departure_date] as $s)
                        @php
                            $on = $s->id === $current->id;
                            $deck = $rooms[$s->id]['deck']['spaces'];
                        @endphp
                        <button type="button" wire:key="sailing-{{ $s->id }}" wire:click="choose('{{ $s->id }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                            class="{{ $press }} flex w-[19rem] max-w-[85vw] shrink-0 snap-start items-center gap-3 rounded-2xl border-2 bg-base-100 p-3 text-left {{ $on ? 'border-base-content [box-shadow:4px_4px_0_0_oklch(var(--bc))]' : 'border-base-300 hover:border-base-content/50' }}">
                            <img src="{{ asset('ferries/' . ($s->ferries->image ?: 'default.png')) }}" alt="" class="size-16 shrink-0 rounded-xl object-cover {{ $s->isOpen() ? '' : 'grayscale' }}">
                            <span class="min-w-0 flex-1">
                                <span class="flex items-baseline justify-between gap-2">
                                    <span class="font-display text-xl font-bold leading-tight tabular-nums">{{ $s->departsAt()->format('g:i A') }}</span>
                                    <span class="shrink-0 text-xs text-base-content/60">{{ $s->isOpen() ? '' : ($s->schedule_status === 'Canceled' ? 'Cancelled' : 'Sailed') }}</span>
                                </span>
                                <span class="block truncate text-sm">{{ $place($s->departure_port) }} to {{ $place($s->arrival_port) }}</span>
                                <span class="block truncate text-sm text-base-content/60">{{ $s->ferries->name }}, {{ $deck['limit'] ? "{$amount($deck['used'])} of {$amount($deck['limit'])} spaces" : 'no cargo deck' }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        @if (! $current)
            <x-bo.empty title="No sailings in the next two weeks" text="The cargo deck and its loading list appear here as soon as a sailing is on the timetable." class="print:hidden">
                @can('sailings')
                    <a href="{{ route('admin.schedule.add') }}" class="btn btn-primary">Add a sailing</a>
                @endcan
            </x-bo.empty>
        @else
            @php
                $departs = $current->departsAt();
                $open = $current->isOpen();
                $now = now('Asia/Manila');
                $state = match (true) {
                    $current->schedule_status === 'Canceled' => 'Cancelled',
                    ! $open => 'Sailed',
                    default => 'Leaves in ' . $board::duration($now->diffInMinutes($departs)),
                };
                $matches = $found->pluck('id')->flip();
                $room = $rooms[$current->id];
                $drawn = $cells->sum('span');
                $lanes = max($capacity, $drawn) > 24 ? 4 : (max($capacity, $drawn) > 12 ? 3 : 2);
                $heavies = collect(['deck' => 'vehicles', 'hold' => 'cargo'])
                    ->filter(fn ($what, $part) => $room[$part]['kg']['limit'] !== null && $loadedKg[$part] > $room[$part]['kg']['limit']);
            @endphp

            @foreach ($heavies as $part => $what)
                <p role="alert" class="rounded-2xl border-2 border-error bg-error/10 px-5 py-4 font-semibold print:hidden">
                    The {{ $what }} on board {{ $part === 'deck' ? 'weigh' : 'weighs' }} {{ $amount($loadedKg[$part]) }} kg, {{ $amount($loadedKg[$part] - $room[$part]['kg']['limit']) }} kg over the limit of {{ $amount($room[$part]['kg']['limit']) }} kg.{{ $open ? ' Take something off before leaving.' : '' }}
                </p>
            @endforeach

            @if ($tracks && $open && $toLoad->isNotEmpty() && $now->diffInMinutes($departs) < 60)
                @php $left = $toLoad->sum('quantity'); @endphp
                <div role="status" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 rounded-2xl border-2 border-warning bg-warning/10 px-5 py-4 print:hidden">
                    <p class="font-semibold">{{ $left }} paid {{ Str::plural('item', $left) }} not loaded yet, and the ferry leaves in {{ $board::duration($now->diffInMinutes($departs)) }}.</p>
                    @if (! $waiting)
                        <button type="button" wire:click="$set('waiting', true)" class="btn btn-outline">Show what is left</button>
                    @endif
                </div>
            @endif

            <div class="grid items-start gap-6 print:hidden xl:grid-cols-[minmax(0,1fr)_23rem] 2xl:grid-cols-[minmax(0,1fr)_30rem]">
                {{-- The deck --}}
                <section aria-labelledby="deck-title" class="min-w-0 overflow-hidden rounded-3xl border border-base-300 bg-base-100">
                    <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2 p-5 sm:p-6">
                        <div class="min-w-0">
                            <h2 id="deck-title" class="flex flex-wrap items-center gap-x-3 font-display text-2xl font-bold leading-tight tracking-tight sm:text-3xl">
                                {{ $place($current->departure_port) }}
                                @include('livewire.fleet.icon', ['name' => 'arrow', 'class' => 'size-6 text-base-content/40'])
                                <span class="sr-only">to</span>
                                {{ $place($current->arrival_port) }}
                            </h2>
                            <p class="mt-1 text-base-content/70">{{ $departs->format('l, F j, g:i A') }}, {{ $current->ferries->name }}, trip {{ $current->schedule_number }}</p>
                        </div>
                        <p class="font-semibold {{ $open ? '' : 'text-base-content/60' }}">{{ $state }}</p>
                    </div>

                    <dl class="grid grid-cols-2 border-y border-base-300 sm:grid-cols-3">
                        <div class="border-base-300 p-5 max-sm:col-span-2 max-sm:border-b sm:px-6">
                            <dt class="text-sm text-base-content/60">Vehicle spaces left</dt>
                            <dd class="mt-1 font-display text-4xl font-extrabold leading-none tabular-nums">{{ $amount($free) }} <span class="text-lg font-bold text-base-content/60">of {{ $amount($capacity) }}</span></dd>
                            @if ($over)
                                <dd class="mt-2 text-sm font-semibold text-error">{{ $amount($over) }} more booked than this deck holds</dd>
                            @endif
                        </div>
                        @foreach ($tally as $t)
                            <div class="border-l border-base-300 p-5 sm:px-6 {{ $loop->first ? 'max-sm:border-l-0' : '' }}">
                                <dt class="text-sm text-base-content/60">{{ $t['label'] }} loaded</dt>
                                <dd class="mt-1 font-display text-4xl font-extrabold leading-none tabular-nums">{{ $t['loaded'] }} <span class="text-lg font-bold text-base-content/60">of {{ $t['expected'] }}</span></dd>
                                <dd class="mt-3 h-1.5 overflow-hidden rounded-full bg-base-content/10" aria-hidden="true"><div class="h-full rounded-full bg-primary transition-[width] duration-300 motion-reduce:transition-none" style="width: {{ $t['expected'] ? round($t['loaded'] / $t['expected'] * 100) : 0 }}%"></div></dd>
                                @if ($t['unpaid'])
                                    <dd class="mt-2 text-sm text-base-content/70">{{ $t['unpaid'] }} not paid yet</dd>
                                @endif
                            </div>
                        @endforeach
                    </dl>

                    @if ($weighs)
                        {{-- Weight: solid = on board, pale = booked and still to come --}}
                        <div class="grid border-b border-base-300 sm:grid-cols-2">
                            @foreach (['deck' => 'Cargo Deck', 'hold' => 'Cargo hold'] as $part => $title)
                                @continue($part === 'deck' && ! $capacity && $vehicles->isEmpty())
                                @php
                                    $kg = $room[$part]['kg'];
                                    $items = $room['hold']['items'];
                                    $scale = max($kg['limit'] ?? 0, $kg['used'], $loadedKg[$part], 1);
                                    $heavy = $kg['limit'] !== null && $kg['used'] > $kg['limit'];
                                @endphp
                                <div class="border-base-300 p-5 last:max-sm:border-t sm:px-6 sm:[&+&]:border-l" data-weight="{{ $part }}">
                                    <p class="flex flex-wrap items-baseline justify-between gap-x-4">
                                        <span class="font-semibold">{{ $title }}</span>
                                        <span class="tabular-nums {{ $heavy ? 'font-semibold text-error' : 'text-base-content/70' }}">{{ $kg['limit'] === null ? 'No weight limit set' : ($heavy ? $amount($kg['used'] - $kg['limit']) . ' kg over' : $amount($kg['left']) . ' kg left') }}</span>
                                    </p>
                                    <div class="mt-2.5 flex h-3 overflow-hidden rounded-full border border-base-content/30" aria-hidden="true">
                                        <div class="{{ $kg['limit'] !== null && $loadedKg[$part] > $kg['limit'] ? 'bg-error' : 'bg-primary' }} transition-[width] duration-300 motion-reduce:transition-none" style="width: {{ $loadedKg[$part] / $scale * 100 }}%"></div>
                                        <div class="{{ $heavy ? 'bg-error/40' : 'bg-primary/30' }}" style="width: {{ max(0, $kg['used'] - $loadedKg[$part]) / $scale * 100 }}%"></div>
                                    </div>
                                    <p class="mt-2 text-sm tabular-nums text-base-content/70">{{ $amount($loadedKg[$part]) }} kg on board, {{ $amount($kg['used']) }}{{ $kg['limit'] === null ? '' : ' of ' . $amount($kg['limit']) }} kg booked</p>
                                    @if ($part === 'hold')
                                        <p class="text-sm tabular-nums text-base-content/70">{{ $amount($items['used']) }}{{ $items['limit'] === null ? '' : ' of ' . $amount($items['limit']) }} items booked{{ $items['limit'] === null ? '' : ', ' . $amount($items['left']) . ' left' }}</p>
                                    @elseif ($room['deck']['heaviest'] !== null)
                                        <p class="text-sm tabular-nums text-base-content/70">One vehicle up to {{ $amount($room['deck']['heaviest']) }} kg</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if (! $capacity && $vehicles->isEmpty())
                        <div class="grid items-center gap-6 p-5 sm:grid-cols-[14rem_minmax(0,1fr)] sm:p-6">
                            <img src="{{ asset('ferries/' . ($current->ferries->image ?: 'default.png')) }}" alt="{{ $current->ferries->name }}" class="aspect-[4/3] w-full rounded-2xl object-cover">
                            <div>
                                <h3 class="font-display text-xl font-bold">{{ $current->ferries->name }} has no cargo deck</h3>
                                <p class="mt-2 max-w-prose text-base-content/70">Customers cannot book a vehicle on this vessel. Boxes, sacks and other cargo still go on the loading list.</p>
                                @can('fleet')
                                    <a href="{{ route('admin.ferry.edit', $current->ferry_id) }}" class="btn btn-outline mt-4">Change its vehicle capacity</a>
                                @endcan
                            </div>
                        </div>
                    @else
                        <div class="bg-secondary/10 p-3 sm:p-6">
                            <div class="deck" style="--lane: {{ max(2, (int) ceil(max($capacity, $drawn) / $lanes)) }}">
                                <ol class="deck-places" aria-label="Vehicles on the deck">
                                    @php $filled = 0; @endphp
                                    @foreach ($cells as $i => ['span' => $span, 'vehicles' => $inside])
                                    @php $filled += $span; $half = ($inside[0]['line']->deck_spaces ?? 1) <= .5; @endphp
                                    <li wire:key="cell-{{ $i }}-{{ $inside[0]['line']->id }}" class="deck-cell" style="--span: {{ min($span, 2) }}">
                                    @foreach ($inside as $n => ['line' => $line, 'plate' => $plate])
                                        @php
                                            $paid = $line->booking->status === 'Paid';
                                            $says = $line->loaded_at ? 'loaded' : ($paid ? 'waiting to load' : 'not paid yet');
                                        @endphp
                                            <button wire:key="place-{{ $line->id }}-{{ $i }}-{{ $n }}" type="button" @click="pick({{ $line->id }})" @mouseenter="picked = {{ $line->id }}" @mouseleave="picked = null" @focusin="picked = {{ $line->id }}" @focusout="picked = null"
                                                title="{{ $line->name }}, {{ $says }}" data-place="{{ $line->loaded_at ? 'loaded' : ($paid ? 'waiting' : 'unpaid') }}"
                                                :class="picked === {{ $line->id }} && '!border-base-content'"
                                                class="{{ $press }} {{ $half ? 'deck-half gap-0.5' : 'deck-place gap-1.5' }} flex size-full flex-col items-center justify-center rounded-xl border-2 p-1.5 {{ $filled > $capacity ? 'border-error' : 'border-base-300' }} {{ $term !== '' ? ($matches->has($line->id) ? '!border-base-content' : 'opacity-30') : '' }}">
                                                <span class="{{ $half ? 'grid' : 'deck-car' . ($span > 1 ? ' deck-long' : '') }}"><svg class="veh {{ $line->loaded_at ? 'veh-loaded' : ($paid ? '' : 'veh-unpaid') }}" aria-hidden="true"><use href="#veh-{{ $shape($line->name) }}" /></svg></span>
                                                <span class="max-w-full truncate text-xs font-bold uppercase tabular-nums">{{ $plate ?: 'No plate' }}</span>
                                                <span class="sr-only">{{ $line->name }}, {{ $says }}. Show in the loading list</span>
                                            </button>
                                    @endforeach
                                    </li>
                                    @endforeach
                                    @for ($i = $drawn; $i < $capacity; $i++)
                                        <li wire:key="free-{{ $i }}" class="deck-place grid place-items-center rounded-xl border-2 border-dashed border-base-content/20 text-sm text-base-content/60" data-place="free">Free</li>
                                    @endfor
                                </ol>
                                <div class="deck-ramp" title="Ramp"><span class="sr-only">Loading ramp</span></div>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-6 gap-y-3 p-5 text-sm sm:px-6">
                            @php $states = $vehicles->countBy(fn ($p) => $p['line']->loaded_at ? 'loaded' : ($p['line']->booking->status === 'Paid' ? 'waiting' : 'unpaid')); @endphp
                            @foreach (['loaded' => ['Loaded', 'veh-loaded'], 'waiting' => ['Paid, waiting to load', ''], 'unpaid' => ['Not paid yet', 'veh-unpaid']] as $key => [$label, $class])
                                <span class="flex items-center gap-2"><svg class="veh !h-5 !w-10 {{ $class }}" aria-hidden="true"><use href="#veh-car" /></svg>{{ $label }} <strong class="tabular-nums">{{ $states[$key] ?? 0 }}</strong></span>
                            @endforeach
                            <span class="text-base-content/60">Drawn in booking order, not as parked.</span>
                        </div>
                    @endif
                </section>

                {{-- The loading list --}}
                <section aria-labelledby="list-title" class="min-w-0 overflow-clip rounded-3xl border border-base-300 bg-base-100">
                    <div class="grid gap-4 border-b border-base-300 bg-base-100 p-5 max-xl:sticky max-xl:top-16 max-xl:z-20">
                        <h2 id="list-title" class="font-display text-2xl font-bold tracking-tight max-sm:sr-only">Loading list</h2>
                        <label class="relative block">
                            <span class="sr-only">Search this sailing by plate, reference or owner</span>
                            <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-base-content/50">@include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-4'])</span>
                            <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" autocomplete="off" class="input w-full !pl-10" placeholder="Plate, reference or owner">
                        </label>
                        @if ($lines->isNotEmpty())
                            <div class="bo-seg" role="group" aria-label="Show">
                                <button type="button" wire:click="$set('waiting', false)" aria-pressed="{{ $waiting ? 'false' : 'true' }}">Everything <span class="tabular-nums">{{ $lines->sum('quantity') }}</span></button>
                                <button type="button" wire:click="$set('waiting', true)" aria-pressed="{{ $waiting ? 'true' : 'false' }}">Still to load <span class="tabular-nums">{{ $toLoad->sum('quantity') }}</span></button>
                            </div>
                        @endif
                        @if (! $tracks)
                            <p class="text-sm text-base-content/70">Ticking items as loaded starts after the next database update.</p>
                        @elseif (! $open)
                            <p class="text-sm text-base-content/70">This sailing is closed, so the list can no longer change.</p>
                        @endif
                        @error('load')
                            <p role="alert" class="rounded-xl border border-error bg-error/10 px-4 py-3 text-sm font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="xl:max-h-[52rem] xl:overflow-y-auto" wire:loading.class="opacity-60" wire:target="search, choose, showDay">
                        @if ($lines->isEmpty() && $term === '')
                            <x-bo.empty title="Nothing to load yet" text="Vehicles and cargo show up here as soon as someone books them on this sailing." class="m-5" />
                        @elseif ($term === '' && $found->isEmpty())
                            <div class="p-5">
                                <p class="font-display text-xl font-bold">Everything paid for is on board</p>
                                <button type="button" wire:click="$set('waiting', false)" class="btn btn-outline mt-4">Show everything</button>
                            </div>
                        @elseif ($found->isEmpty())
                            <div class="p-5">
                                <p class="font-semibold">Not on this sailing</p>
                                @forelse ($elsewhere as $line)
                                    @php $other = $line->booking->schedule; @endphp
                                    <button type="button" wire:key="else-{{ $line->id }}" wire:click="choose('{{ $other->id }}')" class="{{ $press }} mt-3 block w-full rounded-2xl border-2 border-base-300 p-4 text-left hover:border-base-content">
                                        <span class="block font-semibold">{{ $line->name }}{{ $line->details ? ', ' . $line->details : '' }}</span>
                                        <span class="block text-sm text-base-content/70">Booked on {{ $other->departsAt()->format('D, M j, g:i A') }}, {{ $place($other->departure_port) }} to {{ $place($other->arrival_port) }}. Open that sailing</span>
                                    </button>
                                @empty
                                    <p class="mt-1 text-sm text-base-content/70">No booking that still holds a place matches “{{ $search }}”. Check the plate or the reference on the ticket.</p>
                                @endforelse
                                <button type="button" wire:click="$set('search', '')" class="btn btn-outline mt-4">Clear search</button>
                            </div>
                        @endif

                        @foreach (\App\Models\CargoRate::CATEGORIES as $category => $label)
                            @continue($found->where('category', $category)->isEmpty())
                            <h3 class="border-b border-base-300 bg-base-200 px-5 py-2 text-sm font-semibold">{{ $label }}</h3>
                            <ul class="divide-y divide-base-300 border-b border-base-300 last:border-b-0">
                                @foreach ($found->where('category', $category) as $line)
                                    @php $paid = $line->booking->status === 'Paid'; @endphp
                                    <li id="line-{{ $line->id }}" wire:key="line-{{ $line->id }}" @mouseenter="picked = {{ $line->id }}" @mouseleave="picked = null" @focusin="picked = {{ $line->id }}" @focusout="picked = null"
                                        :class="picked === {{ $line->id }} && 'bg-base-200'" class="px-5 py-3 text-sm transition-colors duration-150">
                                        <div class="flex items-center justify-between gap-3">
                                            <div class="min-w-0">
                                                <p class="break-words font-display text-lg font-bold leading-tight {{ $category === 'vehicle' ? 'uppercase' : '' }}">{{ $category === 'vehicle' ? ($line->details ?: 'No plate given') : "{$line->quantity} × {$line->name}" }}</p>
                                                <p class="mt-0.5 break-words">{{ collect([
                                                    $category === 'vehicle' ? ($line->quantity > 1 ? "{$line->quantity} × " : '') . $line->name : $line->details,
                                                    $weighs ? ($line->kg > 0 ? $amount($line->kg) . ' kg' : 'weight not known') : null,
                                                    $paid ? 'paid' : null,
                                                ])->filter()->join(', ') }}</p>
                                                <p class="flex flex-wrap gap-x-2 text-base-content/70">
                                                    <span class="truncate">{{ $line->booking->contactPerson?->name }}</span>
                                                    @can('bookings')
                                                        <a href="{{ route('admin.booking', ['search' => $line->booking->reference_number]) }}" class="underline decoration-base-content/30 underline-offset-4 hover:decoration-base-content {{ $focus }}">{{ $line->booking->reference_number }}</a>
                                                    @else
                                                        <span>{{ $line->booking->reference_number }}</span>
                                                    @endcan
                                                </p>
                                            </div>
                                            @if ($line->loaded_at)
                                                <button type="button" @disabled(! $open || ! $tracks) data-name="{{ $line->details ?: $line->name }}"
                                                    @click="undoing = {{ $line->id }}; undoName = $el.dataset.name; document.getElementById('undo-loaded').showModal()"
                                                    class="{{ $press }} flex h-11 shrink-0 items-center gap-1.5 rounded-xl border-2 border-primary bg-primary px-3 font-semibold text-primary-content">
                                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="3.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                                                    <span class="sr-only">Loaded at</span>{{ $line->loaded_at->timezone('Asia/Manila')->format('g:i A') }}@if ($open)<span class="sr-only">. Undo</span>@endif
                                                </button>
                                            @elseif (! $paid)
                                                @include('admin.components.status', ['status' => 'Not paid'])
                                            @elseif ($open && $tracks)
                                                <button type="button" wire:click="markLoaded({{ $line->id }})" wire:loading.attr="disabled" wire:target="markLoaded({{ $line->id }})"
                                                    class="{{ $press }} flex h-11 shrink-0 items-center gap-2 rounded-xl border-2 border-base-content bg-base-100 px-3 font-semibold hover:bg-base-200 disabled:opacity-50">
                                                    <span class="size-4 rounded border-2 border-base-content" aria-hidden="true"></span>
                                                    Load<span class="sr-only"> {{ $line->details ?: $line->name }}</span>
                                                </button>
                                            @elseif (! $open)
                                                <p class="shrink-0 text-base-content/70">Not loaded</p>
                                            @endif
                                        </div>
                                        @if (! $paid && $open)
                                            <p class="mt-1 text-base-content/70">Pay at the counter first. Held until {{ $line->booking->heldUntil()->format('M j, g:i A') }}.</p>
                                        @endif
                                        @if ($weighs && $open && $paid)
                                            @php
                                                $part = $category === 'vehicle' ? 'deck' : 'hold';
                                                $limit = $room[$part]['kg']['limit'];
                                                $past = $limit === null || $line->loaded_at ? 0 : $loadedKg[$part] + $line->kg - $limit;
                                                $most = $part === 'deck' ? $room['deck']['heaviest'] : null;
                                            @endphp
                                            @if ($most !== null && $line->weight_kg > $most)
                                                <p class="mt-1 font-semibold text-error">Heavier than the {{ $amount($most) }} kg this ferry takes per vehicle</p>
                                            @elseif ($past > 0)
                                                <p class="mt-1 font-semibold text-error">Loading this goes {{ $amount($past) }} kg over the limit</p>
                                            @endif
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endforeach
                    </div>
                </section>
            </div>

            <p class="sr-only" role="status">{{ $tally['vehicle']['loaded'] }} of {{ $tally['vehicle']['expected'] }} vehicles and {{ $tally['cargo']['loaded'] }} of {{ $tally['cargo']['expected'] }} pieces of cargo loaded</p>

            {{-- Printed instead of the page --}}
            <section class="hidden text-sm text-black print:block">
                <h1 class="font-display text-2xl font-bold">Loading list: {{ $place($current->departure_port) }} to {{ $place($current->arrival_port) }}</h1>
                <p class="mt-1">{{ $departs->format('l, F j, Y, g:i A') }}. {{ $current->ferries->name }}, trip {{ $current->schedule_number }}. {{ $amount($room['deck']['spaces']['used']) }} of {{ $amount($capacity) }} vehicle spaces booked.@if ($weighs) Vehicles {{ $amount($room['deck']['kg']['used']) }} kg{{ $room['deck']['kg']['limit'] === null ? '' : ' of ' . $amount($room['deck']['kg']['limit']) }}, cargo {{ $amount($room['hold']['kg']['used']) }} kg{{ $room['hold']['kg']['limit'] === null ? '' : ' of ' . $amount($room['hold']['kg']['limit']) }}.@endif</p>
                <table class="mt-4 w-full border-collapse text-left [&_td]:border [&_td]:border-black/40 [&_td]:p-1.5 [&_th]:border [&_th]:border-black/40 [&_th]:p-1.5">
                    <thead><tr><th>Loaded</th><th>Item</th><th>Plate or details</th><th>Qty</th>@if ($weighs)<th>Kg</th>@endif<th>Owner</th><th>Reference</th><th>Payment</th></tr></thead>
                    <tbody>
                        @forelse ($lines->sortByDesc('category') as $line)
                            <tr class="break-inside-avoid">
                                <td>@if ($line->loaded_at){{ $line->loaded_at->timezone('Asia/Manila')->format('g:i A') }}@else<span class="inline-block size-4 border border-black"></span>@endif</td>
                                <td>{{ $line->name }}</td>
                                <td>{{ $line->details }}</td>
                                <td>{{ $line->quantity }}</td>
                                @if ($weighs)<td>{{ $line->kg > 0 ? $amount($line->kg) : '' }}</td>@endif
                                <td>{{ $line->booking->contactPerson?->name }}</td>
                                <td>{{ $line->booking->reference_number }}</td>
                                <td>{{ $line->booking->status === 'Paid' ? 'Paid' : 'Not paid, do not load' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8">Nothing booked on this sailing.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <p class="mt-10">Checked by ______________________________ &nbsp; Printed {{ $now->format('M j, Y, g:i A') }}</p>
            </section>
        @endif

        <div wire:ignore>
            <x-bo.dialog id="undo-loaded" title="Take this off the loaded list?">
                <p class="text-base-content/70"><strong class="uppercase text-base-content" x-text="undoName"></strong> goes back to waiting to load. Do this only if it is not on the deck.</p>
                <div class="modal-action">
                    <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Keep as loaded</button>
                    <button type="button" class="btn btn-outline btn-error" @click="$wire.undoLoaded(undoing); $el.closest('dialog').close()">Mark as not loaded</button>
                </div>
            </x-bo.dialog>
        </div>
    @endif
</div>
