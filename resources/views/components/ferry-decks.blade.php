{{--
    The vessel drawn as stacked decks in CSS 3D. One deck is in front at a time; "Deck up" /
    "Deck down", the arrow keys or a click on another deck walks through the ship.

    Props
      decks  list, top deck first. Each deck is an array:
               name   "Upper deck"
               class  accommodation class on that deck, e.g. "Aircon"
               seats  int  -> read-only: that many numbered placeholder seats
                      list -> real seats: ['id' => 7, 'number' => 'A7',
                              'state' => 'available' | 'taken' | 'yours', 'mark' => '1']
                              ("mark" is printed on a "yours" seat, e.g. the passenger's number)
      start  index of the deck in front when the page opens (default 0)
      label  accessible name of the drawing (default "Deck plan")

    Read-only, nothing else needed (Alpine is loaded through Livewire's script):
      <x-ferry-decks :decks="[
          ['name' => 'Upper deck', 'class' => 'Aircon', 'seats' => 24],
          ['name' => 'Main deck', 'class' => 'Economy', 'seats' => 40],
      ]" />

    With real seats, put it inside an Alpine scope that has
      allow  the class whose free seats may be tapped (other decks are view-only), or null
      pick   null; tapping a free seat sets it to { id, number }
    See resources/views/livewire/seat-picker.blade.php.

    Decks of 14 rows or less lie lengthwise (bow to the right) when there is room; longer
    decks and narrow screens get the flat, bow-up plan that scrolls with the page.
    All styling is in the <style> block below (theme tokens only), so it needs no CSS build.
--}}
@props(['decks', 'start' => 0, 'label' => 'Deck plan'])

@php
    $plans = collect($decks)->values()->map(function ($deck) {
        $real = ! is_numeric($deck['seats']);
        $seats = $real
            ? collect($deck['seats'])->values()
            : collect($deck['seats'] > 0 ? range(1, (int) $deck['seats']) : [])->map(fn ($n) => ['number' => $n, 'state' => 'available']);
        $side = $seats->count() > 60 ? 3 : 2; // seats on each side of the centre aisle

        return ['name' => $deck['name'], 'class' => $deck['class'], 'real' => $real, 'seats' => $seats, 'side' => $side, 'rows' => (int) ceil($seats->count() / ($side * 2))];
    });
    $start = max(0, min((int) $start, $plans->count() - 1));
    $real = $plans->contains('real', true);

    // Alpine comes with Livewire's script: ask for it on pages that have no Livewire component
    app('livewire')->forceAssetInjection();
@endphp

<div {{ $attributes->class('ferry') }} role="group" aria-label="{{ $label }}"
    @if ($plans->max('rows') <= 14) data-wide @endif
    style="--deck: {{ $start }}; --n: {{ $plans->count() }}; --rows-max: {{ max(1, $plans->max('rows')) }}"
    x-data="{
        deck: {{ $start }},
        dir: '',
        decks: @js($plans->map(fn ($d) => ['name' => $d['name'], 'class' => $d['class']])),
        go(i) {
            i = Math.max(0, Math.min(this.decks.length - 1, i))
            if (i === this.deck) return
            this.dir = i < this.deck ? 'up' : 'down'
            this.deck = i
        },
    }"
    @if ($real) x-init="$watch('allow', c => { const i = decks.findIndex(d => d.class === c); if (i > -1) go(i) })" @endif
    :style="{ '--deck': deck }" :data-dir="dir"
    @keydown.up.prevent="go(deck - 1)" @keydown.down.prevent="go(deck + 1)">

    <div class="ferry-bar">
        <p class="ferry-title" aria-live="polite">
            <strong class="font-display" x-text="decks[deck].name">{{ $plans[$start]['name'] ?? '' }}</strong>
            <span x-text="decks[deck].class">{{ $plans[$start]['class'] ?? '' }}</span>
            @if ($plans->count() > 1)
                <small>Deck <span x-text="deck + 1">{{ $start + 1 }}</span> of {{ $plans->count() }}</small>
            @endif
            @if ($real)
                <small class="ferry-note" x-show="allow && allow !== decks[deck].class" x-cloak>View only: <span x-text="decks[deck].class"></span> passengers only</small>
            @endif
        </p>

        @if ($plans->count() > 1)
            <div class="ferry-nav">
                {{-- aria-disabled, not disabled: a disabled button would drop the focus and with it the arrow keys --}}
                <button type="button" @click="go(deck - 1)" :aria-disabled="deck === 0" aria-disabled="{{ $start === 0 ? 'true' : 'false' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 15.75 7.5-7.5 7.5 7.5" /></svg>
                    Deck up
                </button>
                <button type="button" @click="go(deck + 1)" :aria-disabled="deck === decks.length - 1" aria-disabled="{{ $start === $plans->count() - 1 ? 'true' : 'false' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                    Deck down
                </button>
            </div>
        @endif
    </div>

    <div class="ferry-stage">
        @foreach ($plans as $i => $deck)
            <section class="ferry-deck" style="--i: {{ $i }}" aria-label="{{ $deck['name'] }}, {{ $deck['class'] }}, {{ $deck['seats']->count() }} seats"
                data-pos="{{ $i < $start ? 'above' : ($i > $start ? 'below' : 'active') }}"
                :data-pos="deck > {{ $i }} ? 'above' : deck < {{ $i }} ? 'below' : 'active'"
                @click="go({{ $i }})">
                <p class="ferry-tag"><strong>{{ $deck['name'] }}</strong> {{ $deck['class'] }} &middot; {{ $deck['seats']->count() }} seats</p>

                {{-- inert keeps the seats of a deck that is not in front out of reach of taps and the Tab key --}}
                <div class="ferry-hull" @if ($i !== $start) inert @endif
                    @if ($deck['real'])
                        :inert="deck !== {{ $i }} || allow !== @js($deck['class'])" :data-locked="allow !== @js($deck['class'])"
                    @else
                        :inert="deck !== {{ $i }}"
                    @endif>
                    <div class="ferry-bow">
                        <svg class="ferry-bow-up" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path d="M0 100C0 62 20 24 50 0c30 24 50 62 50 100" vector-effect="non-scaling-stroke" /></svg>
                        <svg class="ferry-bow-right" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0c38 0 76 20 100 50C76 80 38 100 0 100" vector-effect="non-scaling-stroke" /></svg>
                        <span>Bow</span>
                    </div>

                    <div class="ferry-body">
                        <div class="ferry-seats" style="--side: {{ $deck['side'] }}; --rows: {{ max(1, $deck['rows']) }}">
                            @foreach ($deck['seats']->chunk($deck['side'] * 2) as $row)
                                <span class="ferry-row" style="--r: {{ $loop->iteration }}; --c: {{ $deck['side'] + 1 }}" aria-hidden="true">{{ $loop->iteration }}</span>
                                @foreach ($row->values() as $p => $seat)
                                    @php $at = "--r: {$loop->parent->iteration}; --c: " . ($p < $deck['side'] ? $p + 1 : $p + 2); @endphp
                                    @if (! $deck['real'])
                                        <span class="ferry-seat" data-state="available" style="{{ $at }}">{{ $seat['number'] }}</span>
                                    @elseif ($seat['state'] === 'yours')
                                        <span class="ferry-seat" data-state="yours" style="{{ $at }}" role="img" title="Seat {{ $seat['number'] }}, yours" aria-label="Seat {{ $seat['number'] }}, yours{{ isset($seat['mark']) ? ', passenger ' . $seat['mark'] : '' }}">{{ $seat['mark'] ?? $seat['number'] }}</span>
                                    @elseif ($seat['state'] === 'taken')
                                        <button type="button" class="ferry-seat" data-state="taken" style="{{ $at }}" disabled title="Seat {{ $seat['number'] }}, taken" aria-label="Seat {{ $seat['number'] }}, taken">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                        </button>
                                    @else
                                        <button type="button" class="ferry-seat" data-state="available" style="{{ $at }}" title="Seat {{ $seat['number'] }}" aria-label="Seat {{ $seat['number'] }}, available"
                                            aria-pressed="false" :aria-pressed="pick !== null && pick.id === {{ (int) $seat['id'] }}"
                                            @click="pick = { id: {{ (int) $seat['id'] }}, number: @js((string) $seat['number']) }">{{ $seat['number'] }}</button>
                                    @endif
                                @endforeach
                            @endforeach
                        </div>

                        <div class="ferry-stern">
                            {{-- The five vinta-sail stripes, painted on the stern --}}
                            <span class="ferry-livery" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>
                            @if ($plans->count() > 1)
                                <span class="ferry-stairs" title="Stairs between decks">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 20h5v-5h5v-5h5V5h3" /></svg>
                                    Stairs
                                </span>
                            @endif
                            <span>Stern</span>
                        </div>
                    </div>
                </div>
            </section>
        @endforeach
    </div>
</div>

@once
    <style>
        [x-cloak] { display: none !important; }

        /* .ferry-key: a seat legend outside the drawing can reuse the seat styles */
        .ferry, .ferry-key { --line: oklch(var(--bc) / .32); --edge: oklch(var(--bc) / .18); }
        .ferry {
            container: ferry / inline-size;
            --seat: 40px;
            --gap: 5px;
            --aisle: 28px;
            --peek: 104px;
            --above: min(1, var(--deck));
            --below: min(1, calc(var(--n) - 1 - var(--deck)));
        }
        .ferry-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: .75rem; }
        .ferry-title { display: flex; flex-wrap: wrap; align-items: baseline; gap: .25rem .6rem; }
        .ferry-title strong { font-size: 1.25rem; font-weight: 700; }
        .ferry-title small { font-size: .8125rem; color: oklch(var(--bc) / .65); }
        .ferry-title .ferry-note { flex-basis: 100%; color: oklch(var(--bc)); font-weight: 500; }

        .ferry-nav { display: flex; }
        .ferry-nav button {
            display: inline-flex; align-items: center; gap: .4rem; min-height: 2.5rem; padding: 0 .9rem;
            border: 1.25px solid oklch(var(--bc) / .8); background: oklch(var(--b1)); font-size: .875rem; font-weight: 600;
            box-shadow: 0 3px 0 oklch(var(--bc) / .8);
            transition: translate .15s ease-out, box-shadow .15s ease-out;
        }
        .ferry-nav button:first-child { border-radius: 10px 0 0 10px; }
        .ferry-nav button:last-child { border-radius: 0 10px 10px 0; margin-left: -1.25px; }
        .ferry-nav button:active:not([aria-disabled=true]) { translate: 0 3px; box-shadow: 0 0 0 oklch(var(--bc) / .8); }
        .ferry-nav button:focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: 2px; z-index: 1; }
        .ferry-nav button[aria-disabled=true] { color: oklch(var(--bc) / .35); cursor: not-allowed; }
        .ferry-nav svg { width: 1.1rem; height: 1.1rem; }

        /* The stage: only the deck in front takes up room, the others peek in above and below it */
        .ferry-stage {
            position: relative;
            overflow: hidden;
            padding: calc(var(--above) * var(--peek) + 1.5rem) .75rem calc(var(--below) * var(--peek) + 1.5rem);
            border: 1px solid oklch(var(--b3));
            border-radius: var(--rounded-box, 1rem);
            background: oklch(var(--b2));
        }
        .ferry-deck { position: relative; z-index: 2; width: max-content; margin-inline: auto; }
        .ferry-deck:not([data-pos=active]) { position: absolute; z-index: 1; left: 50%; opacity: .75; cursor: pointer; }
        .ferry-deck[data-pos=above] {
            --a: calc(var(--deck) - var(--i));
            bottom: calc(100% - var(--peek) - 1rem + (var(--a) - 1) * 2.5rem);
            transform-origin: 50% 100%;
            transform: translateX(-50%) perspective(60rem) rotateX(58deg) rotateZ(-24deg) scale(.5);
        }
        .ferry-deck[data-pos=below] {
            --a: calc(var(--i) - var(--deck));
            top: calc(100% - var(--peek) + (var(--a) - 1) * 2.5rem);
            transform-origin: 50% 0;
            transform: translateX(-50%) perspective(60rem) rotateX(58deg) rotateZ(-24deg) scale(.5);
        }
        .ferry[data-dir=up] .ferry-deck[data-pos=active] { animation: ferry-from-above .36s cubic-bezier(.2, .7, .2, 1) both; }
        .ferry[data-dir=down] .ferry-deck[data-pos=active] { animation: ferry-from-below .36s cubic-bezier(.2, .7, .2, 1) both; }
        @keyframes ferry-from-above { from { opacity: 0; transform: perspective(60rem) translateY(-3rem) rotateX(40deg) scale(.9); } }
        @keyframes ferry-from-below { from { opacity: 0; transform: perspective(60rem) translateY(3rem) rotateX(40deg) scale(.9); } }

        /* Names a deck that is not in front; the bar above names the one that is */
        .ferry-tag { position: absolute; bottom: 100%; left: 0; padding-bottom: .5rem; font-size: 1.5rem; white-space: nowrap; color: oklch(var(--bc) / .8); }
        .ferry-deck[data-pos=active] .ferry-tag { visibility: hidden; }
        .ferry-tag strong { color: oklch(var(--bc)); font-weight: 600; }

        /* The hull: pointed bow, squared stern. A hard offset shadow gives the plate its thickness */
        .ferry-hull { display: flex; flex-direction: column; filter: drop-shadow(0 7px 0 var(--edge)); }
        .ferry-bow { position: relative; flex: none; height: 5.5rem; display: grid; place-items: end center; padding-bottom: .5rem; }
        .ferry-bow svg { position: absolute; inset: 0 0 -1px; width: 100%; height: calc(100% + 1px); overflow: visible; }
        .ferry-bow path { fill: oklch(var(--b1)); stroke: var(--line); stroke-width: 1.25; }
        .ferry-bow-right { display: none; }
        .ferry-bow span, .ferry-stern { position: relative; font-size: .6875rem; letter-spacing: .06em; color: oklch(var(--bc) / .6); }
        .ferry-body {
            display: flex; flex-direction: column;
            border: 1.25px solid var(--line); border-top: 0; border-radius: 0 0 14px 14px;
            background: oklch(var(--b1));
        }
        .ferry-stern { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin: 0 14px 1.1rem; padding: .6rem 0; border-top: 1px dashed var(--line); }
        .ferry-livery { position: absolute; inset: auto 0 -.85rem; display: flex; flex-direction: column; height: 10px; }
        .ferry-livery i { flex: 1; }
        .ferry-livery i:nth-child(1) { background: #d7263d; }
        .ferry-livery i:nth-child(2) { background: #f2b705; }
        .ferry-livery i:nth-child(3) { background: #1b9e5a; }
        .ferry-livery i:nth-child(4) { background: #1769c2; }
        .ferry-livery i:nth-child(5) { background: #e8590c; }
        .ferry-stairs { display: inline-flex; align-items: center; gap: .25rem; }
        .ferry-stairs svg { width: 1rem; height: 1rem; }
        .ferry-stern > :last-child { margin-inline-start: auto; }

        .ferry-seats {
            position: relative;
            display: grid; gap: var(--gap); justify-content: center;
            grid-template-columns: repeat(var(--side), var(--seat)) var(--aisle) repeat(var(--side), var(--seat));
            grid-auto-rows: var(--seat);
            padding: 4px 14px 16px;
        }
        .ferry-seats::before { content: ""; grid-column: calc(var(--side) + 1); grid-row: 1 / span var(--rows); border-radius: 6px; background: oklch(var(--b2)); }
        .ferry-row, .ferry-seat { grid-column: var(--c); grid-row: var(--r); }
        .ferry-row { display: grid; place-items: center; font-size: .625rem; font-variant-numeric: tabular-nums; color: oklch(var(--bc) / .55); }

        /* A seat: rounded pan, thick backrest on the stern side, a few hard shadows for height */
        .ferry-seat {
            display: grid; place-items: center;
            border: 1.5px solid var(--line); border-bottom-width: 7px; border-radius: 9px 9px 10px 10px;
            background: oklch(var(--b1)); color: oklch(var(--bc));
            font-size: .6875rem; font-weight: 600; line-height: 1; font-variant-numeric: tabular-nums;
            box-shadow: 0 1px 0 var(--edge), 0 2px 0 var(--edge), 0 3px 0 var(--edge);
            transition: translate .12s ease-out, border-color .12s, background-color .12s;
        }
        .ferry-seat svg { width: 1rem; height: 1rem; }
        button.ferry-seat[data-state=available] { cursor: pointer; }
        button.ferry-seat[data-state=available]:hover { border-color: oklch(var(--p)); translate: 0 -2px; }
        button.ferry-seat[data-state=available]:active { translate: 0 2px; box-shadow: none; }
        .ferry-seat:focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: 2px; }
        .ferry-seat[aria-pressed=true] { border-color: oklch(var(--p)); background: oklch(var(--p) / .18); outline: 2px solid oklch(var(--p)); outline-offset: 2px; translate: 0 -2px; }
        .ferry-seat[data-state=taken] { border-color: oklch(var(--b3)); background: oklch(var(--b3)); color: oklch(var(--bc) / .5); box-shadow: none; cursor: not-allowed; }
        .ferry-seat[data-state=yours] { border-color: oklch(var(--p)); background: oklch(var(--p)); color: oklch(var(--pc)); font-size: .9375rem; font-weight: 700; }
        /* Not this passenger's deck: free seats lie flat and pale */
        .ferry-hull[data-locked] .ferry-seat[data-state=available] { border-color: oklch(var(--bc) / .16); color: oklch(var(--bc) / .5); box-shadow: none; }

        /* Room to lay the ship lengthwise: decks become tilted planes that travel between the positions */
        @container ferry (min-width: 50rem) {
            /* (a container cannot restyle itself from its own query, so the sizes are set on the stage) */
            .ferry[data-wide] .ferry-stage { --seat: clamp(40px, (100cqw - 17rem) / var(--rows-max) - var(--gap), 46px); --peek: 150px; display: grid; place-items: center; perspective: 1700px; perspective-origin: 50% 35%; transition: padding .4s cubic-bezier(.2, .7, .2, 1); }
            .ferry[data-wide] .ferry-deck {
                position: relative; inset: auto; grid-area: 1 / 1; margin: 0;
                transform-origin: 50% 50%; animation: none;
                transition: transform .4s cubic-bezier(.2, .7, .2, 1), opacity .4s;
            }
            .ferry[data-wide] .ferry-deck[data-pos=active] { transform: rotateX(18deg) rotateZ(-2deg); }
            /* translateZ: decks under one perspective are painted by depth, so the others are pushed behind the one in front */
            .ferry[data-wide] .ferry-deck[data-pos=above] { transform: translateY(calc(-50% - var(--peek) / 2 + 1rem - (var(--a) - 1) * 3rem)) translateZ(-22rem) rotateX(62deg) rotateZ(-26deg) scale(.72); }
            .ferry[data-wide] .ferry-deck[data-pos=below] { transform: translateY(calc(50% + var(--peek) / 2 + 1.5rem + (var(--a) - 1) * 3rem)) translateZ(-22rem) rotateX(62deg) rotateZ(-26deg) scale(.72); }

            .ferry[data-wide] .ferry-hull { flex-direction: row-reverse; }
            .ferry[data-wide] .ferry-bow { width: 7.5rem; height: auto; place-items: center start; padding: 0 0 0 .25rem; }
            .ferry[data-wide] .ferry-bow svg { inset: 0 0 0 -1px; width: calc(100% + 1px); height: 100%; }
            .ferry[data-wide] .ferry-bow-up { display: none; }
            .ferry[data-wide] .ferry-bow-right { display: block; }
            .ferry[data-wide] .ferry-body { flex-direction: row-reverse; border: 1.25px solid var(--line); border-right: 0; border-radius: 14px 0 0 14px; }
            .ferry[data-wide] .ferry-stern { flex-direction: column-reverse; margin: 14px 0 14px 1.1rem; padding: 0 .6rem; border-top: 0; border-right: 1px dashed var(--line); }
            .ferry[data-wide] .ferry-livery { inset: 0 auto 0 -.65rem; flex-direction: row; width: 10px; height: auto; }
            .ferry[data-wide] .ferry-stern > span:not(.ferry-livery) { writing-mode: vertical-rl; rotate: 180deg; }
            .ferry[data-wide] .ferry-stern > :last-child { margin: auto 0 0; }
            .ferry[data-wide] .ferry-stairs { margin-bottom: auto; }
            .ferry[data-wide] .ferry-seats {
                grid-template-columns: repeat(var(--rows), var(--seat));
                grid-template-rows: repeat(var(--side), var(--seat)) var(--aisle) repeat(var(--side), var(--seat));
                padding: 14px 4px 18px 16px;
            }
            .ferry[data-wide] .ferry-seats::before { grid-row: calc(var(--side) + 1); grid-column: 1 / span var(--rows); }
            /* Row 1 is at the bow, which is now on the right */
            .ferry[data-wide] .ferry-row, .ferry[data-wide] .ferry-seat { grid-column: calc(var(--rows) + 1 - var(--r)); grid-row: var(--c); }
            .ferry[data-wide] .ferry-seat { border-bottom-width: 1.5px; border-left-width: 7px; border-radius: 10px 9px 9px 10px; }
        }

        @media (prefers-reduced-motion: reduce) {
            .ferry .ferry-stage, .ferry .ferry-deck, .ferry .ferry-seat, .ferry-nav button { transition: none !important; animation: none !important; }
            .ferry[data-wide] .ferry-deck[data-pos=active] { transform: none; }
        }
    </style>
@endonce
