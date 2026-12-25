@php
    // "Zamboanga Port" reads better as "Zamboanga" in a timetable
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));
    $line = 'border-primary-content/40 dark:border-base-300';
    $number = 'font-display font-extrabold leading-none tracking-tight tabular-nums [font-stretch:75%]';
    $pad = 'px-5 sm:px-8 xl:px-12';
@endphp

{{-- Light: one sheet of sea teal with white figures. Dark: a lamp-lit board, teal figures on ink. A row turns to the opposite when pointed at --}}
<section wire:poll.30s x-data="portBoard" data-now="{{ $now->getTimestampMs() }}" aria-label="Today at the port"
    class="relative flex h-full flex-col bg-primary text-primary-content dark:bg-base-100 dark:text-base-content">
    <div class="{{ $pad }} flex flex-wrap items-end justify-between gap-x-8 gap-y-3 pb-7 pt-8 lg:pb-9 lg:pt-12">
        <p class="flex items-end gap-3 dark:text-primary" wire:ignore>
            <time class="{{ $number }} text-[6.5rem] sm:text-[8.5rem] xl:text-[11rem]" aria-label="Manila time">
                <span class="flex">
                    @foreach (str_split($now->format('h:i')) as $character)
                    <span class="{{ $character === ':' ? '' : 'inline-block min-w-[.43em] text-center' }}" @if ($character !== ':') data-digit @endif>{{ $character }}</span>
                    @endforeach
                </span>
            </time>
            <span class="pb-3 font-display text-2xl font-bold sm:text-3xl xl:pb-5" data-half>{{ $now->format('A') }}</span>
        </p>
        <p class="pb-3 text-lg font-semibold leading-snug xl:pb-5 xl:text-xl">
            {{ $now->format('l') }}<br>{{ $now->format('F j, Y') }}
        </p>
    </div>

    <h2 class="{{ $pad }} pb-3 font-display text-2xl font-bold">Today at the port</h2>

    <ul class="flex flex-1 flex-col">
        @foreach ($sailings as $sailing)
        @php
            $departs = $sailing->departsAt();
            $stage = $sailing->stage($now);
            $off = $stage === 'Canceled';
            $label = $off ? 'Cancelled' : $stage;
            $steps = $sailing->timeline();
            // From when each status holds, so a row turns over between two refreshes
            $states = $off || $stage === 'Departed' ? [] : [[$steps['checkin'], 'Check-in open'], [$steps['boarding'], 'Boarding'], [$steps['closes'], 'Boarding closed'], [$departs, 'Departed']];
        @endphp
        <li wire:key="port-{{ $sailing->id }}" data-states="{{ json_encode(array_map(fn ($state) => [$state[0]->getTimestampMs(), $state[1]], $states)) }}"
            @class([
                "group grid flex-1 grid-cols-[6.75rem_minmax(0,1fr)] items-center gap-x-4 border-t-2 py-4 transition-colors duration-150 ease-out hover:bg-base-100 hover:text-base-content dark:hover:bg-primary dark:hover:text-primary-content sm:grid-cols-[9rem_minmax(0,1fr)_auto] sm:gap-x-6 $line $pad",
                'max-lg:hidden' => $loop->index > 2,
            ])>
            <p class="{{ $number }} whitespace-nowrap text-4xl dark:text-primary dark:group-hover:text-primary-content sm:text-[3.25rem] {{ $off ? 'line-through decoration-4' : '' }}">
                {{ $departs->format('g:i') }}<span class="ml-1 text-lg tracking-normal [font-stretch:100%]">{{ $departs->format('A') }}</span>
            </p>
            <div class="min-w-0">
                <p class="flex flex-wrap items-center gap-x-2.5 font-display text-xl font-bold leading-tight xl:text-2xl">
                    {{ $place($sailing->departure_port) }}
                    <span class="sr-only">to</span>
                    <svg class="size-5 shrink-0 transition-transform duration-300 ease-out group-hover:translate-x-1 motion-reduce:transition-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 12h16m-6-6 6 6-6 6" /></svg>
                    {{ $place($sailing->arrival_port) }}
                </p>
                <p class="mt-1">{{ $sailing->ferries?->name }}</p>
            </div>
            <p class="col-start-2 mt-1 text-lg font-bold sm:col-start-auto sm:mt-0 sm:text-right"><span data-status class="inline-block">{{ $label }}</span></p>
        </li>
        @endforeach

        @if ($next)
        @php $departs = $next->departsAt(); @endphp
        <li class="{{ $line }} {{ $pad }} flex flex-1 flex-col justify-center gap-4 border-t-2 py-8">
            <p class="text-lg font-semibold">{{ $sailings->isEmpty() ? 'No ferry leaves today.' : 'That was the last one today.' }} The next sailing is {{ $departs->isSameDay($now->copy()->addDay()) ? 'tomorrow' : 'on ' . $departs->format('l, F j') }}.</p>
            <p class="{{ $number }} text-6xl dark:text-primary xl:text-8xl">{{ $departs->format('g:i') }}<span class="ml-2 text-2xl tracking-normal [font-stretch:100%]">{{ $departs->format('A') }}</span></p>
            <p class="font-display text-2xl font-bold leading-tight">{{ $place($next->departure_port) }} to {{ $place($next->arrival_port) }}<span class="block pt-1 font-sans text-base font-normal">{{ $next->ferries?->name }}</span></p>
        </li>
        @elseif ($sailings->isEmpty())
        <li class="{{ $line }} {{ $pad }} flex flex-1 items-center border-t-2 py-8 font-display text-2xl font-bold">No sailings are on the timetable yet.</li>
        @endif
    </ul>

    <p class="{{ $line }} {{ $pad }} flex flex-wrap items-center gap-x-4 border-t-2 py-3">
        Travelling with us?
        @foreach (['Book a trip' => 'booking.search.show', 'My booking' => 'booking.manage.show'] as $text => $route)
        <a href="{{ route($route) }}" class="flex min-h-11 items-center rounded font-semibold underline decoration-2 underline-offset-4 transition-opacity duration-150 hover:opacity-75 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current">{{ $text }}</a>
        @endforeach
    </p>
</section>

@script
<script>
    Alpine.data('portBoard', () => ({
        timer: null,
        init() {
            // Corrected to the server's time, so a wrong clock on the desk computer cannot change what the board says
            const skew = Number(this.$el.dataset.now) - Date.now();
            this.timer = setInterval(() => this.tick(Date.now() + skew), 1000);
        },
        destroy() {
            clearInterval(this.timer);
        },
        tick(now) {
            const [time, half] = new Date(now).toLocaleTimeString('en-US', { timeZone: 'Asia/Manila', hour: '2-digit', minute: '2-digit' }).split(/\s/);
            const digits = time.replace(':', '');
            this.$root.querySelectorAll('[data-digit]').forEach((el, i) => this.turn(el, digits[i]));
            this.turn(this.$root.querySelector('[data-half]'), half);
            this.$root.querySelectorAll('[data-states]').forEach((row) => {
                const state = JSON.parse(row.dataset.states).filter(([from]) => from <= now).pop();
                if (state) this.turn(row.querySelector('[data-status]'), state[1]);
            });
        },
        // Turns over like a flap, and only when what it says has changed
        turn(el, text) {
            if (el.textContent === text) return;
            el.textContent = text;
            if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            el.animate([{ transform: 'perspective(20rem) rotateX(-90deg)' }, { transform: 'none' }], { duration: 450, easing: 'cubic-bezier(.2, .7, .3, 1)' });
        },
    }));
</script>
@endscript
