{{-- What happens before a sailing leaves, as in an airport: check-in, be at the port, boarding, the wait on board.
     <x-trip-timeline :sailing="$schedule" />  steps on a line, stacked on phones; :notes="false" leaves the advice out
     <x-trip-timeline :sailing="$schedule" compact />  one line for lists: the stage now and what comes next
     Needs Alpine (any page with Livewire on it). Every time is the server's, so a wrong phone clock changes nothing. --}}
@props(['sailing', 'compact' => false, 'notes' => true])
@php
    $now = now('Asia/Manila');
    $times = $sailing->timeline();
    $departs = $times['departs'];
    $stage = $sailing->stage($now);

    // How many steps have begun: 0 is before check-in, 5 is gone
    $step = $stage === 'Departed' ? 5 : count(array_filter($times, fn ($time) => $time->lte($now)));

    $coming = ['Check-in opens', 'Be at the port', 'Boarding starts', 'Boarding closes', 'Leaves'];
    // Schedules::stage() for each number of steps, so the browser can go on without asking
    $stages = ['Scheduled', 'Check-in open', 'Check-in open', 'Boarding', 'Boarding closed', 'Departed'];
    $minutes = $step < 5 ? $now->diffInMinutes(array_values($times)[$step]) : 0;
    $next = $step < 5 ? $coming[$step] . ' in ' . ($minutes ? \App\Livewire\NextSailings::duration($minutes) : 'less than a minute') : '';

    [$boards, $closes] = [$times['boarding'], $times['closes']];
    $waits = $closes->lt($departs);
    $boarding = $boards->format($boards->format('A') === $closes->format('A') ? 'g:i' : 'g:i A') . ' to ' . $closes->format('g:i A');
    $overnight = collect($times)->contains(fn ($time) => ! $time->isSameDay($departs));

    // [title, time, day, advice]. Without a wait on board there is no fourth step
    $steps = array_filter([
        ['Check-in opens', $times['checkin']->format('g:i A'), $times['checkin'], 'Have your ticket and ID ready.'],
        ['Be at the port by', $times['arrive']->format('g:i A'), $times['arrive'], 'Leaves time for the queue.'],
        ['Boarding', $boarding, $boards, 'Show your ticket barcode at the gate.'],
        $waits ? ['Wait on board', $closes->format('g:i A'), $closes, 'The gate is closed. Find your seat.'] : null,
        ['Leaves', $departs->format('g:i A'), $departs, 'From ' . $sailing->departure_port . '.'],
    ]);
    $state = fn ($i) => $i < $step - 1 || $step === 5 ? 'done' : ($i === $step - 1 ? 'now' : 'next');
@endphp

@if ($stage === 'Canceled')
<p {{ $attributes->class(['font-semibold', 'text-sm' => $compact]) }}>Cancelled. This sailing will not run.</p>
@else
<div {{ $attributes->class(['flex min-w-0 flex-wrap items-center gap-x-2.5 gap-y-1 text-sm' => $compact]) }}
    wire:key="timeline-{{ $sailing->id }}-{{ collect($times)->map->getTimestamp()->implode('-') }}"
    x-data="{
        clock: {}, times: @js(array_values(array_map(fn ($time) => $time->getTimestampMs(), $times))), coming: @js($coming), stages: @js($stages), gone: @js($stage === 'Departed'),
        init() {
            // One clock for every timeline on the page. Its offset is kept per page load: the back button shows an old page again
            if (! window.tripClock) {
                const sent = {{ $now->getTimestampMs() }}, key = 'clock-' + sent;
                const offset = Number(sessionStorage[key] ??= sent - Date.now());
                window.tripClock = Alpine.reactive({ now: Date.now() + offset });
                setInterval(() => window.tripClock.now = Date.now() + offset, 5000);
            }
            this.clock = window.tripClock;
        },
        get step() { return this.gone ? 5 : this.times.filter((time) => time <= this.clock.now).length },
        state(i) { return i < this.step - 1 || this.step === 5 ? 'done' : (i === this.step - 1 ? 'now' : 'next') },
        next() {
            if (this.step === 5) return '';
            const left = Math.floor((this.times[this.step] - this.clock.now) / 60000), d = Math.floor(left / 1440), h = Math.floor(left % 1440 / 60), m = left % 60;
            return this.coming[this.step] + ' in ' + (left < 1 ? 'less than a minute' : d ? `${d} d ${h} h` : h ? (m ? `${h} h ${m} min` : `${h} h`) : `${m} min`);
        },
    }">
    @if ($compact)
    <span class="flex shrink-0 items-center gap-1" aria-hidden="true">
        @foreach (array_keys($steps) as $i)
        <span data-state="{{ $state($i) }}" :data-state="state({{ $i }})" class="h-1.5 w-1.5 rounded-full bg-base-content/25 data-[state=done]:bg-base-content data-[state=now]:h-2 data-[state=now]:w-5 data-[state=now]:bg-primary"></span>
        @endforeach
    </span>
    <span class="font-semibold" x-text="stages[step]">{{ $stages[$step] }}</span>
    <span class="tabular-nums text-base-content/70" x-text="next()">{{ $next }}</span>
    @else
    <p class="font-display text-2xl font-bold leading-tight tracking-tight tabular-nums" role="timer" aria-live="off"
        x-text="next() || @js('Left at ' . $departs->format('g:i A'))">{{ $next ?: 'Left at ' . $departs->format('g:i A') }}</p>

    <ol class="mt-5 grid {{ $waits ? 'md:grid-cols-5' : 'md:grid-cols-4' }}">
        @foreach ($steps as $i => [$title, $time, $day, $advice])
        <li data-state="{{ $state($i) }}" :data-state="state({{ $i }})" :aria-current="state({{ $i }}) === 'now' ? 'step' : null" @if ($state($i) === 'now') aria-current="step" @endif
            class="group/step relative flex min-w-0 gap-4 pb-6 last:pb-0 md:block md:pb-0 md:pr-4">
            @unless ($loop->last)
            <span class="absolute bottom-0 left-[0.8125rem] top-7 w-0.5 bg-base-content/20 group-data-[state=done]/step:bg-base-content md:bottom-auto md:left-7 md:right-0 md:top-[0.8125rem] md:h-0.5 md:w-auto" aria-hidden="true"></span>
            @endunless
            {{-- Done is a tick, now is a filled disc in a ring, still to come is an empty circle --}}
            <span class="relative flex size-7 shrink-0 items-center justify-center rounded-full border-2 border-base-content/40 bg-base-100 group-data-[state=done]/step:border-base-content group-data-[state=now]/step:border-base-content group-data-[state=done]/step:bg-base-content" aria-hidden="true">
                <svg class="hidden size-4 text-base-100 group-data-[state=done]/step:block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                <span class="hidden size-3.5 rounded-full bg-primary group-data-[state=now]/step:block"></span>
            </span>
            <div class="min-w-0 group-data-[state=done]/step:text-base-content/60 md:mt-3">
                <p class="flex flex-wrap items-center gap-x-2 text-sm font-semibold">{{ $title }}<span class="hidden rounded-md bg-primary px-1.5 text-xs font-bold leading-5 text-primary-content group-data-[state=now]/step:inline">Now</span></p>
                <p class="font-display text-xl font-bold leading-snug tabular-nums">{{ $time }}</p>
                @if ($overnight)
                <p class="text-sm font-semibold">{{ $day->format('D, M j') }}</p>
                @endif
                @if ($notes)
                <p class="mt-0.5 text-sm text-base-content/70">{{ $advice }}</p>
                @endif
            </div>
        </li>
        @endforeach
    </ol>
    @endif
</div>
@endif
