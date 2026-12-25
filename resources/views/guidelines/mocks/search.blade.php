{{-- Search: trip type, ports, date and passengers, as on the Book a trip page --}}
<div class="{{ $panel }}">
    <div class="grid grid-cols-2 gap-1 rounded-xl border-2 border-base-300 p-1" role="group" aria-label="Trip type">
        @foreach (['false' => 'One way', 'true' => 'Round trip'] as $value => $label)
        <button type="button" @click="round = {{ $value }}" :aria-pressed="round === {{ $value }}"
            class="rounded-lg py-2 font-semibold transition duration-150 ease-out active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            :class="round === {{ $value }} ? 'bg-base-content text-base-100' : 'text-base-content/60 hover:text-base-content'">{{ $label }}</button>
        @endforeach
    </div>

    <div class="relative mt-3 grid gap-2">
        {{-- From and To open as lists, like the real ones. Two ports, so choosing one end settles the other --}}
        @foreach ([['From', 'origin', $from, 1], ['To', 'dest', $to, 0]] as [$label, $end, $port, $swaps])
        <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
            <button type="button" @click="open = ! open" :aria-expanded="open"
                class="flex w-full items-center justify-between gap-3 rounded-xl border-2 border-base-300 py-2.5 pl-4 pr-4 text-left transition duration-150 ease-out hover:border-base-content/50 active:scale-[.99] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                <span class="min-w-0 pr-14">
                    <span class="block text-sm text-base-content/60">{{ $label }}</span>
                    <span class="block truncate font-display text-xl font-bold leading-tight" x-text="{{ $end }}">{{ $port }}</span>
                </span>
                <svg class="size-5 shrink-0 transition-transform duration-200" :class="open && 'rotate-180'" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
            </button>
            <ul x-show="open" x-cloak class="absolute inset-x-0 top-full z-20 mt-1 rounded-xl border-2 border-base-content bg-base-100 p-1">
                @foreach ([$from, $to] as $i => $choice)
                <li><button type="button" @click="swapped = {{ $i === $swaps ? 'true' : 'false' }}; open = false" :class="{{ $end }} === ports[{{ $i }}] && 'bg-primary text-primary-content'"
                    class="w-full rounded-lg px-3 py-2.5 text-left font-semibold transition duration-150 ease-out hover:ring-2 hover:ring-inset hover:ring-base-content active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">{{ $choice }}</button></li>
                @endforeach
            </ul>
        </div>
        @endforeach
        <button type="button" @click="swapped = ! swapped" aria-label="Swap the two ports"
            class="absolute right-12 top-1/2 z-10 flex size-11 -translate-y-1/2 items-center justify-center rounded-full border-2 border-base-300 bg-base-100 transition duration-300 ease-out hover:border-base-content active:scale-90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            :class="swapped && 'rotate-180'">
            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" /></svg>
        </button>
    </div>

    <div class="mt-3 flex items-stretch gap-3">
        @if ($at)
        @foreach ([['Depart', $at, null], ['Return', $at->copy()->addDay(), 'round']] as [$label, $day, $show])
        <div class="w-[4.5rem] shrink-0 overflow-hidden rounded-xl border border-base-300 text-center" @if ($show) x-show="{{ $show }}" x-transition.scale.origin.left @endif>
            <p class="bg-base-content py-0.5 text-sm font-semibold text-base-100">{{ $label }}</p>
            <p class="font-display text-3xl font-extrabold leading-tight tabular-nums">{{ $day->format('j') }}</p>
            <p class="pb-1 text-sm text-base-content/60">{{ $day->format('D, M') }}</p>
        </div>
        @endforeach
        @endif
        <div class="flex flex-1 flex-wrap items-center justify-between gap-2 rounded-xl border border-base-300 px-4 py-3">
            <p class="text-sm text-base-content/60">Passengers</p>
            <div class="flex items-center gap-1">
                <button type="button" @click="pax = Math.max(1, pax - 1)" :disabled="pax === 1" aria-label="One passenger fewer" class="{{ $round }}">&minus;</button>
                <span class="w-8 text-center font-display text-2xl font-bold tabular-nums" x-text="pax" aria-live="polite">1</span>
                <button type="button" @click="pax = Math.min({{ $most }}, pax + 1)" :disabled="pax === {{ $most }}" aria-label="One passenger more" class="{{ $round }}">+</button>
            </div>
        </div>
    </div>

    <button type="button" @click="go(step + 1)" class="{{ $advance }}">Search trips</button>
</div>
