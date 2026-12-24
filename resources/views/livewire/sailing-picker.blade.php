@php
    $money = fn ($amount) => '₱ ' . number_format($amount, 2);
    $roundTrip = count($legs) > 1;
    $stage = isset($legs[$stage ?? '']) ? $stage : 'depart';

    // What is chosen so far, and the first leg still to choose
    $total = 0;
    $missing = null;
    foreach ($legs as $leg => $l) {
        if ($l['chosen']) {
            $total += $l['price'] * $passengers;
        } else {
            $missing ??= $leg;
        }
    }
    $party = $passengers . ' ' . ($passengers === 1 ? 'passenger' : 'passengers');

    $ferryIcon = '<path d="M2.5 15h19l-2.3 4.3a1.5 1.5 0 0 1-1.3.7H6.1a1.5 1.5 0 0 1-1.3-.7L2.5 15Z" /><path d="M6 10h12a1 1 0 0 1 1 1v2.5H5V11a1 1 0 0 1 1-1Z" /><path d="M9 6h5.5a1 1 0 0 1 1 1v1.5H8V7a1 1 0 0 1 1-1Z" />';
    $press = 'transition duration-150 ease-out active:scale-[.98] motion-reduce:transition-none motion-reduce:active:scale-100';
@endphp

{{-- Alpine holds which leg is on screen (and tells the server on the next request); everything else is server-rendered and re-polled --}}
<div wire:poll.10s
    x-data="{
        stage: $wire.entangle('stage'),
        calm: matchMedia('(prefers-reduced-motion: reduce)').matches,
        // A jump, not a glide: the list has just been swapped for the other leg's
        show(leg) { this.stage = leg; this.$nextTick(() => this.$refs.top.scrollIntoView({ block: 'start' })) },
    }"
    x-init="$watch('stage', leg => show(leg))"
    class="grid gap-x-10 gap-y-8 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start">
    <style>
        @media (prefers-reduced-motion: no-preference) {
            .fare-tick { animation: fare-tick .35s cubic-bezier(.2, .7, .3, 1) both; }
            @keyframes fare-tick { from { transform: translateY(.5em); opacity: 0 } }
            .live-dot { animation: live-dot 2s ease-out infinite; }
            @keyframes live-dot { 0% { transform: scale(1); opacity: .6 } 70%, 100% { transform: scale(2.6); opacity: 0 } }
        }
    </style>

    <div class="min-w-0 scroll-mt-24" x-ref="top">
        {{-- Round trip: two stages, each tab says what is chosen for it --}}
        @if ($roundTrip)
            <div role="tablist" aria-label="Legs of your trip" class="mb-8 grid grid-cols-2 gap-2 sm:gap-3">
                @foreach ($legs as $leg => $l)
                    @php $other = $leg === 'depart' ? 'return' : 'depart'; @endphp
                    <button type="button" role="tab" id="tab-{{ $leg }}" aria-controls="leg-{{ $leg }}" wire:key="tab-{{ $leg }}"
                        aria-selected="{{ $stage === $leg ? 'true' : 'false' }}" :aria-selected="stage === '{{ $leg }}'" :tabindex="stage === '{{ $leg }}' ? 0 : -1"
                        @click="stage = '{{ $leg }}'"
                        @keydown.arrow-right.prevent="stage = '{{ $other }}'; $nextTick(() => document.getElementById('tab-{{ $other }}').focus())"
                        @keydown.arrow-left.prevent="stage = '{{ $other }}'; $nextTick(() => document.getElementById('tab-{{ $other }}').focus())"
                        class="{{ $press }} flex min-h-[4.5rem] min-w-0 items-center gap-3 rounded-2xl border-2 border-base-300 bg-base-100 p-3 text-left hover:border-base-content/50 aria-selected:border-base-content aria-selected:shadow-[4px_4px_0_0_oklch(var(--b3))] sm:p-4">
                        <span class="grid size-8 shrink-0 place-items-center rounded-full font-display text-sm font-bold {{ $l['chosen'] ? 'bg-primary text-primary-content' : 'border-2 border-dashed border-base-content/40' }}" aria-hidden="true">
                            @if ($l['chosen'])
                                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                            @else
                                {{ $loop->iteration }}
                            @endif
                        </span>
                        <span class="min-w-0">
                            <span class="block font-display text-base font-bold leading-tight sm:text-lg">{{ $l['label'] }}</span>
                            <span class="block text-xs leading-snug text-base-content/70 sm:text-sm">
                                @if ($l['chosen'])
                                    {{ \Carbon\Carbon::parse("{$l['chosen']->departure_date} {$l['chosen']->departure_time}")->format('D, M j, g:i A') }}, {{ $l['type'] }}
                                @else
                                    Choose a sailing
                                @endif
                            </span>
                        </span>
                    </button>
                @endforeach
            </div>
        @endif

        @foreach ($legs as $leg => $l)
            @php $sailings = $l['byDay'][$l['day']] ?? collect(); @endphp
            {{-- A class, not x-show: the server draws the right leg before Alpine starts, and the swap needs no animation frame --}}
            <section wire:key="leg-{{ $leg }}" id="leg-{{ $leg }}" aria-labelledby="{{ $leg }}-heading"
                @if ($roundTrip) role="tabpanel" class="{{ $stage === $leg ? '' : 'hidden' }}" :class="{ hidden: stage !== '{{ $leg }}' }" @endif>
                <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-base-content/60">{{ $l['label'] }}</p>
                        <h2 id="{{ $leg }}-heading" class="flex flex-wrap items-center gap-x-3 gap-y-1 font-display text-2xl font-bold tracking-tight sm:text-3xl">
                            {{ $l['from'] }}
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-6 text-base-content/40" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                            <span class="sr-only">to</span>
                            {{ $l['to'] }}
                        </h2>
                    </div>
                    <p class="flex items-center gap-2 text-sm text-base-content/70">
                        <span class="relative grid size-2 place-items-center" aria-hidden="true">
                            <span class="live-dot absolute size-2 rounded-full bg-success"></span>
                            <span class="size-2 rounded-full bg-success"></span>
                        </span>
                        Seats left update live
                    </p>
                </div>

                {{-- Date strip: swipe, use the arrows, or the arrow keys --}}
                <div class="mt-5 flex items-stretch gap-2" x-data="{ page(by) { $refs.strip.scrollBy({ left: by * $refs.strip.clientWidth * .8, behavior: calm ? 'auto' : 'smooth' }) } }">
                    <button type="button" @click="page(-1)" aria-label="Earlier dates"
                        class="{{ $press }} hidden w-11 shrink-0 place-items-center rounded-2xl border border-base-300 bg-base-100 hover:border-base-content sm:grid">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
                    </button>
                    <div x-ref="strip" role="group" aria-label="{{ $l['label'] }} date"
                        class="-mx-1 flex min-w-0 flex-1 snap-x scroll-px-1 gap-2 overflow-x-auto p-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                        @keydown.arrow-right.prevent="let to = $event.target.closest('button')?.nextElementSibling; while (to?.disabled) to = to.nextElementSibling; to?.focus()"
                        @keydown.arrow-left.prevent="let to = $event.target.closest('button')?.previousElementSibling; while (to?.disabled) to = to.previousElementSibling; to?.focus()">
                        @foreach ($l['days'] as $d)
                            @php
                                $date = \Carbon\Carbon::parse($d);
                                $sails = $l['byDay']->has($d);
                                $shown = $d === $l['day'];
                            @endphp
                            <button type="button" wire:key="{{ $leg }}-day-{{ $d }}" wire:click="showDay('{{ $leg }}', '{{ $d }}')"
                                aria-pressed="{{ $shown ? 'true' : 'false' }}" @disabled(! $sails)
                                aria-label="{{ $date->format('l, F j') }}{{ $sails ? ', from ' . $money($l['cheapest'][$d]) : ', no sailings' }}"
                                class="{{ $press }} flex w-[4.75rem] shrink-0 snap-start flex-col items-center rounded-2xl border px-1 py-2.5
                                    {{ $shown ? 'border-primary bg-primary text-primary-content' : ($sails ? 'border-base-300 bg-base-100 hover:border-base-content' : 'cursor-not-allowed border-dashed border-base-300 text-base-content/40') }}">
                                <span class="text-xs font-medium {{ $shown ? '' : 'opacity-70' }}">{{ $date->format('D') }}</span>
                                <span class="font-display text-2xl font-bold leading-tight">{{ $date->format('j') }}</span>
                                <span class="text-xs {{ $shown ? '' : 'opacity-70' }}">{{ $date->format('M') }}</span>
                                <span class="mt-1.5 whitespace-nowrap text-xs font-semibold tabular-nums {{ $shown || ! $sails ? '' : 'text-primary' }}">
                                    {{ $sails ? '₱ ' . number_format($l['cheapest'][$d]) : 'No trips' }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                    <button type="button" @click="page(1)" aria-label="Later dates"
                        class="{{ $press }} hidden w-11 shrink-0 place-items-center rounded-2xl border border-base-300 bg-base-100 hover:border-base-content sm:grid">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                    </button>
                </div>

                @error($leg)
                    <div role="alert" class="mt-5 flex items-start gap-3 rounded-2xl border border-error bg-error/10 p-4 text-sm font-medium">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5 shrink-0 text-error" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" /></svg>
                        {{ $message }}
                    </div>
                @enderror

                @if ($l['day'])
                    <div class="mt-8 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <h3 class="font-display text-lg font-bold">{{ \Carbon\Carbon::parse($l['day'])->format('l, F j') }}</h3>
                        <p class="text-sm text-base-content/70">
                            <span wire:loading.remove wire:target="showDay">{{ $sailings->count() }} {{ $sailings->count() === 1 ? 'sailing' : 'sailings' }}, fares per passenger</span>
                            <span wire:loading wire:target="showDay">Loading sailings…</span>
                        </p>
                    </div>
                @endif

                {{-- One roomy block per sailing: the crossing on top, the classes underneath --}}
                <div class="mt-4 space-y-5 transition-opacity duration-150" wire:loading.class="opacity-40" wire:target="showDay">
                    @forelse ($sailings as $s)
                        @php
                            $departs = \Carbon\Carbon::parse("{$s->departure_date} {$s->departure_time}");
                            $arrives = \Carbon\Carbon::parse("{$s->arrival_date} {$s->arrival_time}");
                            $minutes = $departs->diffInMinutes($arrives);
                            $isChosen = $l['chosen']?->id === $s->id;
                        @endphp
                        <article wire:key="sailing-{{ $s->id }}" aria-label="{{ $departs->format('g:i A') }} sailing on {{ $s->ferries->name }}"
                            class="group overflow-hidden rounded-3xl border bg-base-100 transition-shadow duration-150 ease-out motion-reduce:transition-none {{ $isChosen ? 'border-base-content shadow-[6px_6px_0_0_oklch(var(--b3))]' : 'border-base-300' }}">
                            <div class="grid md:grid-cols-[13rem_minmax(0,1fr)] lg:grid-cols-1 xl:grid-cols-[13rem_minmax(0,1fr)]">
                                {{-- The vessel --}}
                                <div class="relative h-36 overflow-hidden bg-base-200 sm:h-44 md:h-auto md:min-h-[11rem] lg:h-44 lg:min-h-0 xl:h-auto xl:min-h-[11rem]">
                                    @if ($s->ferries->image)
                                        <img src="{{ asset('ferries/' . $s->ferries->image) }}" alt="{{ $s->ferries->name }}" loading="lazy"
                                            class="absolute inset-0 size-full object-cover transition-transform duration-500 ease-out group-hover:scale-105 motion-reduce:transition-none motion-reduce:group-hover:scale-100">
                                    @else
                                        <svg class="absolute inset-0 m-auto size-12 text-base-content/30" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">{!! $ferryIcon !!}</svg>
                                    @endif
                                    <p class="absolute inset-x-0 bottom-0 bg-black/45 px-4 py-2 text-sm font-semibold text-white">{{ $s->ferries->name }}</p>
                                </div>

                                {{-- The crossing: the ferry sails over on hover and stays docked once chosen --}}
                                <div class="grid grid-cols-[auto_minmax(3rem,1fr)_auto] items-center gap-x-2 px-5 py-6 sm:gap-x-6 sm:px-8">
                                    <div class="min-w-0">
                                        <p class="whitespace-nowrap font-display text-[1.75rem] font-bold leading-none tracking-tight tabular-nums sm:text-5xl md:text-4xl lg:text-5xl">
                                            {{ $departs->format('g:i') }}<span class="ml-1 text-xs font-semibold tracking-normal text-base-content/60 sm:text-lg">{{ $departs->format('A') }}</span>
                                        </p>
                                        <p class="mt-2 text-sm text-base-content/70">{{ $s->departure_port }}</p>
                                    </div>
                                    <div class="text-center">
                                        <p class="whitespace-nowrap text-xs font-medium text-base-content/70 sm:text-sm">{{ intdiv($minutes, 60) }}h {{ str_pad($minutes % 60, 2, '0', STR_PAD_LEFT) }}m</p>
                                        <div class="relative mt-2 h-5" aria-hidden="true">
                                            <span class="absolute inset-x-0 top-1/2 border-t-2 border-dashed border-base-300"></span>
                                            <span class="absolute left-0 top-1/2 size-2 -translate-y-1/2 rounded-full bg-base-content"></span>
                                            <span class="absolute right-0 top-1/2 size-2 -translate-y-1/2 rounded-full border-2 border-base-content bg-base-100"></span>
                                            <svg viewBox="0 0 24 24" fill="currentColor"
                                                class="absolute top-0 size-5 bg-base-100 text-primary transition-[left] duration-700 ease-in-out motion-reduce:transition-none {{ $isChosen ? 'left-[calc(100%-1.75rem)]' : 'left-3 group-hover:left-[calc(100%-1.75rem)]' }}">{!! $ferryIcon !!}</svg>
                                        </div>
                                    </div>
                                    <div class="min-w-0 text-right">
                                        <p class="whitespace-nowrap font-display text-[1.75rem] font-bold leading-none tracking-tight tabular-nums sm:text-5xl md:text-4xl lg:text-5xl">
                                            {{ $arrives->format('g:i') }}<span class="ml-1 text-xs font-semibold tracking-normal text-base-content/60 sm:text-lg">{{ $arrives->format('A') }}</span>
                                        </p>
                                        <p class="mt-2 text-sm text-base-content/70">{{ $s->arrival_port }}</p>
                                        @unless ($arrives->isSameDay($departs))
                                            <p class="whitespace-nowrap text-sm font-semibold">Arrives {{ $arrives->format('D, M j') }}</p>
                                        @endunless
                                    </div>
                                </div>
                            </div>

                            {{-- The classes --}}
                            <div class="grid gap-3 border-t border-base-300 p-4 sm:p-6 md:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2" role="group" aria-label="Class on the {{ $departs->format('g:i A') }} sailing">
                                @foreach ($s->ferries->fares as $fare)
                                    @php
                                        $left = $l['left'][$s->id][$fare->type];
                                        $isPicked = $isChosen && $l['type'] === $fare->type;
                                        $fits = $left >= $passengers;
                                        $call = "select('{$leg}', {$s->id}, {$fare->id})";
                                    @endphp
                                    <button type="button" wire:key="fare-{{ $s->id }}-{{ $fare->id }}" wire:click="{{ $call }}"
                                        aria-pressed="{{ $isPicked ? 'true' : 'false' }}" @disabled(! $fits)
                                        class="flex min-h-[5.5rem] items-center gap-3 rounded-2xl border-2 p-4 text-left transition duration-150 ease-out enabled:active:scale-[.98] motion-reduce:transition-none motion-reduce:enabled:active:scale-100 sm:gap-4
                                            {{ $isPicked ? 'border-primary bg-primary/10' : ($fits ? 'border-base-300 hover:border-base-content' : 'cursor-not-allowed border-dashed border-base-300 bg-base-200') }}">
                                        {{-- The cabin, with a radio mark on its corner: empty, a spinner while the server checks, ticked when it is yours --}}
                                        <span class="relative shrink-0" aria-hidden="true">
                                            @if ($fare->fare_image1)
                                                <img src="{{ asset('ferries/' . $fare->fare_image1) }}" alt="" loading="lazy" class="size-14 rounded-xl object-cover xl:size-16 {{ $fits ? '' : 'opacity-50 grayscale' }}">
                                            @endif
                                            <span class="grid size-6 place-items-center rounded-full border-2 {{ $fare->fare_image1 ? 'absolute -left-2 -top-2' : '' }} {{ $isPicked ? 'border-primary bg-primary text-primary-content' : 'border-base-content/30 bg-base-100' }}">
                                                <span wire:loading wire:target="{{ $call }}" class="loading loading-spinner size-4 {{ $isPicked ? '' : 'text-primary' }}"></span>
                                                @if ($isPicked)
                                                    <svg wire:loading.remove wire:target="{{ $call }}" class="size-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                                                @endif
                                            </span>
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-display text-lg font-bold leading-tight {{ $fits ? '' : 'text-base-content/60' }}">
                                                {{ $fare->type }}@if ($isPicked)<span class="sr-only"> (selected)</span>@endif
                                            </span>
                                            @if (! $fits)
                                                <span class="mt-1 block text-sm font-medium text-error">{{ $left > 0 ? "Only {$left} left, not enough for {$passengers}" : 'Sold out' }}</span>
                                            @else
                                                <span class="mt-1 block whitespace-nowrap text-sm {{ $left <= 5 ? 'font-semibold text-error' : 'text-base-content/70' }}">{{ $left }} {{ $left === 1 ? 'seat' : 'seats' }} left</span>
                                                <span class="mt-1.5 block h-1 w-20 max-w-full overflow-hidden rounded-full bg-base-300">
                                                    <span class="block h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none {{ $left <= 5 ? 'bg-error' : 'bg-primary' }}" style="width: {{ $fare->seats > 0 ? max(4, min(100, round($left / $fare->seats * 100))) : 0 }}%"></span>
                                                </span>
                                            @endif
                                        </span>
                                        <span class="shrink-0 text-right">
                                            <span class="block whitespace-nowrap font-display text-xl font-bold tabular-nums xl:text-2xl {{ $fits ? '' : 'text-base-content/40 line-through' }}">{{ $money($fare->price) }}</span>
                                            <span class="block whitespace-nowrap text-xs text-base-content/60">
                                                {{ $fits && $passengers > 1 ? $money($fare->price * $passengers) . " for {$passengers}" : 'per passenger' }}
                                            </span>
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <div class="rounded-3xl border border-dashed border-base-300 px-6 py-12 text-center">
                            <svg class="mx-auto size-10 text-base-content/30" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">{!! $ferryIcon !!}</svg>
                            <p class="mt-3 font-display text-xl font-bold">No sailing can take {{ $party }}</p>
                            <p class="mx-auto mt-1 max-w-md text-sm text-base-content/70">Nothing on this route has enough seats in the {{ \App\Livewire\SailingPicker::DAYS }} days from {{ \Carbon\Carbon::parse($l['searched'])->format('M j') }}. Try another date or a smaller party.</p>
                            <a href="{{ route('booking.search.show') }}" class="{{ $press }} mt-5 inline-flex min-h-11 items-center rounded-xl border-2 border-base-content px-5 font-semibold hover:bg-base-content hover:text-base-100">Change your search</a>
                        </div>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>

    {{-- Trip summary: a boarding pass that fills in as you choose --}}
    <aside class="min-w-0 lg:sticky lg:top-24" aria-labelledby="trip-summary-heading">
        <div class="overflow-hidden rounded-3xl border border-base-300 bg-base-100">
            <div class="flex h-1.5" aria-hidden="true">
                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                    <span class="flex-1" style="background:{{ $stripe }}"></span>
                @endforeach
            </div>

            <div class="p-6">
                <h2 id="trip-summary-heading" class="text-sm font-medium text-base-content/60">Your trip</h2>
                <p class="mt-1 font-display text-xl font-bold leading-snug tracking-tight">{{ $legs['depart']['from'] }} to {{ $legs['depart']['to'] }}</p>
                <p class="mt-1 text-sm text-base-content/70">{{ $roundTrip ? 'Round trip' : 'One way' }}, {{ $party }}</p>
            </div>

            @foreach ($legs as $leg => $l)
                {{-- Perforation --}}
                <div class="relative" aria-hidden="true">
                    <span class="absolute -left-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-300 bg-base-200"></span>
                    <span class="absolute -right-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-300 bg-base-200"></span>
                    <div class="mx-6 border-t-2 border-dashed border-base-300"></div>
                </div>

                <div class="p-6" wire:key="summary-{{ $leg }}">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-medium text-base-content/60">{{ $l['label'] }}</p>
                        @if ($roundTrip && $l['chosen'])
                            <button type="button" @click="show('{{ $leg }}')" class="-my-2 min-h-11 rounded text-sm font-semibold text-primary underline-offset-4 hover:underline">Change</button>
                        @endif
                    </div>
                    @if ($l['chosen'])
                        @php
                            $departs = \Carbon\Carbon::parse("{$l['chosen']->departure_date} {$l['chosen']->departure_time}");
                            $arrives = \Carbon\Carbon::parse("{$l['chosen']->arrival_date} {$l['chosen']->arrival_time}");
                        @endphp
                        <div class="fare-tick" wire:key="summary-{{ $leg }}-{{ $l['chosen']->id }}-{{ $l['type'] }}">
                            <p class="mt-1 font-display text-lg font-bold">{{ $departs->format('D, M j') }}</p>
                            <p class="text-sm tabular-nums">{{ $departs->format('g:i A') }} to {{ $arrives->format('g:i A') }}, {{ $l['chosen']->ferries->name }}</p>
                            <div class="mt-3 flex items-baseline justify-between gap-3 text-sm">
                                <span>{{ $l['type'] }} &times; {{ $passengers }}</span>
                                <span class="whitespace-nowrap font-semibold tabular-nums">{{ $money($l['price'] * $passengers) }}</span>
                            </div>
                        </div>
                    @else
                        <p class="mt-1 font-display text-lg font-bold text-base-content/40">Not chosen yet</p>
                        <p class="text-sm text-base-content/70">
                            Pick a date from {{ \Carbon\Carbon::parse($l['searched'])->format('M j') }}, then tap a class on the sailing you want.
                        </p>
                    @endif
                </div>
            @endforeach

            <div class="border-t border-base-300 bg-base-200/60 p-6">
                <p class="text-sm font-medium">Total for {{ $party }}</p>
                <p class="fare-tick mt-1 whitespace-nowrap font-display text-4xl font-bold leading-none tracking-tight tabular-nums" wire:key="total-{{ $total }}">{{ $money($total) }}</p>

                <div class="hidden lg:block">
                    @error('proceed')
                        <p role="alert" class="mt-4 rounded-xl border border-error bg-error/10 p-3 text-sm font-medium">{{ $message }}</p>
                    @enderror

                    @if ($missing)
                        <button type="button" @click="show('{{ $missing }}')" class="{{ $press }} mt-5 flex min-h-14 w-full items-center justify-center rounded-xl border-2 border-base-content px-4 text-center font-semibold hover:bg-base-content hover:text-base-100">
                            Choose your {{ $missing === 'depart' ? 'departure' : 'return' }} sailing
                        </button>
                    @else
                        <button type="button" wire:click="proceed" wire:loading.attr="disabled" wire:target="proceed" class="{{ $press }} btn btn-primary btn-lg mt-5 w-full">
                            <span wire:loading.remove wire:target="proceed">Continue to passengers</span>
                            <span wire:loading wire:target="proceed">Checking seats…</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
        <p class="mt-3 px-1 text-sm text-base-content/60">Nothing is charged on this step. Seats are held when you pay.</p>
    </aside>

    {{-- Phones and tablets: the total and the next action stay within reach --}}
    <div class="sticky bottom-0 z-30 -mx-4 border-t border-base-300 bg-base-100 px-4 py-3 lg:hidden">
        @error('proceed')
            <p role="alert" class="mb-2 text-sm font-medium text-error">{{ $message }}</p>
        @enderror
        <div class="mx-auto flex max-w-2xl items-center gap-3">
            <div class="min-w-0 flex-1">
                <p class="truncate text-xs text-base-content/60">Total for {{ $party }}</p>
                <p class="fare-tick whitespace-nowrap font-display text-xl font-bold leading-tight tabular-nums" wire:key="bar-total-{{ $total }}">{{ $money($total) }}</p>
            </div>
            @if ($missing)
                <button type="button" @click="show('{{ $missing }}')" class="{{ $press }} min-h-12 shrink-0 rounded-xl border-2 border-base-content px-4 text-sm font-semibold">
                    Choose {{ $missing === 'depart' ? 'departure' : 'return' }}
                </button>
            @else
                <button type="button" wire:click="proceed" wire:loading.attr="disabled" wire:target="proceed" class="{{ $press }} btn btn-primary min-h-12 shrink-0 px-6">
                    <span wire:loading.remove wire:target="proceed">Continue</span>
                    <span wire:loading wire:target="proceed">Checking…</span>
                </button>
            @endif
        </div>
    </div>
</div>
