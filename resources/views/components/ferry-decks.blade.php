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
                              ("mark" is printed on a "yours" seat, e.g. the passenger's number;
                              "title" replaces the seat's tooltip and accessible name)
               layout optional drawn plan: one string per row from the bow, 'a'-'z' = a seat, a capital = a fixture,
                      '_' = aisle or floor (App\Models\Ferries describes it). Seats fill the seat cells in reading
                      order. Without it, or when its seat count differs, the plan is laid out automatically.
               With a layout also: rooms, classes (every class on the deck), and on each seat its `class` and
               `tint` (0, 1, 2...). A deck may mix classes: the class of the seat decides who may pick it.
               sample true: the seats in the list are examples, not real ones
               bays   instead of seats: the rows of a vehicle deck (Ferries::BAYS)
             Ferries::deckPlan() builds this list; pages should not build their own.
      start  index of the deck in front when the page opens (default 0)
      label  accessible name of the drawing (default "Deck plan")
      manage true in the back office: every seat of every deck can be tapped, taken ones too.
             Only `pick` is needed around it, not `allow`.

    Leaving `decks` out prints the styles alone (see bo/deck-designer.blade.php).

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
@props(['decks' => null, 'start' => 0, 'label' => 'Deck plan', 'manage' => false])

@if ($decks !== null)
@php
    $plans = collect($decks)->values()->map(function ($deck) {
        $real = ! is_numeric($deck['seats']) && ! ($deck['sample'] ?? false);
        $seats = ! is_numeric($deck['seats'])
            ? collect($deck['seats'])->values()
            : collect($deck['seats'] > 0 ? range(1, (int) $deck['seats']) : [])->map(fn ($n) => ['number' => $n, 'state' => 'available']);
        $side = $seats->count() > 60 ? 3 : 2; // seats on each side of the centre aisle
        $layout = array_values($deck['layout'] ?? []);
        $drawn = $layout && preg_match_all('/[a-z]/', implode('', $layout)) === $seats->count();
        $rooms = $fixtures = [];

        // Each row: the column of its number, and its seats by column
        if ($drawn) {
            $columns = collect(range(1, max(1, ...array_map('strlen', $layout))));
            $aisles = $columns->reject(fn ($c) => collect($layout)->contains(fn ($row) => ($row[$c - 1] ?? '_') !== '_'))->values();
            $left = $seats->all();
            $plan = collect($layout)->map(function ($row, $r) use ($aisles, &$left, &$fixtures) {
                $cells = [];

                foreach (str_split($row) as $c => $cell) {
                    if (ctype_lower($cell)) {
                        $cells[$c + 1] = array_shift($left);
                    } elseif (isset(\App\Models\Ferries::FIXTURES[$cell])) {
                        $fixtures[] = ['at' => '--r: ' . ($r + 1) . '; --c: ' . ($c + 1), 'type' => $cell];
                    }
                }

                return ['number' => $aisles->first(), 'seats' => $cells];
            });

            foreach ($deck['rooms'] ?? [] as $room) {
                // The door opens to the stern, or to the bow when the room ends at the stern, where there is floor to walk on
                $wall = $room['bottom'] === count($layout) - 1 && $room['top'] > 0 ? 'top' : 'bottom';
                $door = collect(range($room['left'], $room['right']))->first(fn ($c) => ! ctype_lower($layout[$room[$wall]][$c])) ?? $room['left'];
                $rooms[] = $room + ['at' => "--top: {$room['top']}; --bottom: {$room['bottom']}; --left: {$room['left']}; --right: {$room['right']}", 'wall' => $wall, 'door' => '--r: ' . ($room[$wall] + 1) . '; --c: ' . ($door + 1)];
            }

            // Seats shrink on a phone when more of them sit side by side than fit at full size
            $grid = '--rows: ' . count($layout) . '; --across: ' . max(1, $columns->count() - $aisles->count()) . '; --aisles: ' . $aisles->count()
                . '; --tracks: ' . $columns->map(fn ($c) => $aisles->contains($c) ? 'var(--aisle)' : 'var(--seat)')->implode(' ');
        } else {
            $aisles = [];
            $plan = $seats->chunk($side * 2)->map(fn ($row) => [
                'number' => $side + 1,
                'seats' => $row->values()->mapWithKeys(fn ($seat, $p) => [$p < $side ? $p + 1 : $p + 2 => $seat])->all(),
            ]);
            $grid = "--side: {$side}; --rows: " . max(1, $plan->count());
        }

        return ['name' => $deck['name'], 'class' => $deck['class'], 'real' => $real, 'seats' => $seats, 'drawn' => $drawn, 'aisles' => $aisles, 'rooms' => $rooms, 'fixtures' => $fixtures, 'classes' => $deck['classes'] ?? [$deck['class']], 'plan' => $plan, 'grid' => $grid, 'bays' => $deck['bays'] ?? null, 'rows' => isset($deck['bays']) ? (int) ceil(count($deck['bays']) * 1.5) : $plan->count()];
    });
    $start = max(0, min((int) $start, $plans->count() - 1));
    $real = $plans->contains('real', true);
    // Colours are explained only on a ship that mixes them
    $tints = $plans->where('drawn', true)->flatMap(fn ($deck) => $deck['seats']->whereNotNull('tint')->pluck('tint', 'class'));

    // Alpine comes with Livewire's script: ask for it on pages that have no Livewire component
    app('livewire')->forceAssetInjection();
@endphp

<div {{ $attributes->class('ferry') }} role="group" aria-label="{{ $label }}"
    @if ($plans->max('rows') <= 14) data-wide @endif
    style="--deck: {{ $start }}; --n: {{ $plans->count() }}; --rows-max: {{ max(1, $plans->max('rows')) }}"
    x-data="{
        deck: {{ $start }},
        dir: '',
        decks: @js($plans->map(fn ($d) => ['name' => $d['name'], 'class' => $d['class'], 'classes' => $d['classes']])),
        go(i) {
            i = Math.max(0, Math.min(this.decks.length - 1, i))
            if (i === this.deck) return
            this.dir = i < this.deck ? 'up' : 'down'
            this.deck = i
        },
    }"
    @if ($real && ! $manage) x-init="$watch('allow', c => { const i = decks.findIndex(d => d.classes.includes(c)); if (i > -1 && ! decks[deck].classes.includes(c)) go(i) })" @endif
    :style="{ '--deck': deck }" :data-dir="dir"
    @keydown.up.prevent="go(deck - 1)" @keydown.down.prevent="go(deck + 1)">

    <div class="ferry-bar">
        <p class="ferry-title" aria-live="polite">
            <strong class="font-display" x-text="decks[deck].name">{{ $plans[$start]['name'] ?? '' }}</strong>
            <span x-text="decks[deck].class">{{ $plans[$start]['class'] ?? '' }}</span>
            @if ($plans->count() > 1)
                <small>Deck <span x-text="deck + 1">{{ $start + 1 }}</span> of {{ $plans->count() }}</small>
            @endif
            @if ($real && ! $manage)
                <small class="ferry-note" x-show="allow && decks[deck].classes.length && ! decks[deck].classes.includes(allow)" x-cloak>View only: <span x-text="decks[deck].class"></span> passengers only</small>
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

    @if ($tints->count() > 1)
        <ul class="ferry-classes" aria-label="Classes on this ship">
            @foreach ($tints as $class => $tint)
                <li><span class="ferry-seat" data-tint="{{ $tint % 6 }}" aria-hidden="true">{{ mb_substr($class, 0, 1) }}</span> {{ $class }}</li>
            @endforeach
        </ul>
    @endif

    <div class="ferry-stage">
        @foreach ($plans as $i => $deck)
            <section class="ferry-deck" style="--i: {{ $i }}" aria-label="{{ $deck['name'] }}, {{ $deck['class'] }}{{ $deck['classes'] ? ', ' . $deck['seats']->count() . ' seats' : '' }}"
                data-pos="{{ $i < $start ? 'above' : ($i > $start ? 'below' : 'active') }}"
                :data-pos="deck > {{ $i }} ? 'above' : deck < {{ $i }} ? 'below' : 'active'"
                @click="go({{ $i }})">
                <p class="ferry-tag"><strong>{{ $deck['name'] }}</strong> {{ $deck['class'] }}@if ($deck['classes']) &middot; {{ $deck['seats']->count() }} seats @endif</p>

                {{-- inert keeps the seats of a deck that is not in front out of reach of taps and the Tab key --}}
                <div class="ferry-hull" @if ($i !== $start) inert @endif
                    @if ($deck['real'] && ! $manage && ! $deck['drawn'])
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
                        @if ($deck['bays'])
                        <div class="vd-grid" style="--rows: {{ count($deck['bays']) }}; --lanes: {{ strlen($deck['bays'][0]) }}" aria-hidden="true">
                            @foreach ($deck['bays'] as $r => $lane)
                                @foreach (str_split($lane) as $c => $bay)
                                    <span class="vd-bay" data-bay="{{ $bay }}" style="--r: {{ $r + 1 }}; --c: {{ $c + 1 }}"><svg viewBox="0 0 24 40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round"><path d="{{ \App\Models\Ferries::BAYS[$bay]['path'] }}" /></svg></span>
                                @endforeach
                            @endforeach
                        </div>
                        @else
                        <div class="ferry-seats" @if ($deck['drawn']) data-drawn @endif style="{{ $deck['grid'] }}">
                            @foreach ($deck['aisles'] as $c)
                                <span class="ferry-aisle" style="--c: {{ $c }}" aria-hidden="true"></span>
                            @endforeach
                            @foreach ($deck['rooms'] as $room)
                                <span class="ferry-room" style="{{ $room['at'] }}"><b>{{ $room['name'] }}</b></span>
                                <span class="ferry-door" data-wall="{{ $room['wall'] }}" style="{{ $room['door'] }}" aria-hidden="true"></span>
                            @endforeach
                            @foreach ($deck['fixtures'] as $fixture)
                                <span class="ferry-fixture" style="{{ $fixture['at'] }}" role="img" title="{{ \App\Models\Ferries::FIXTURES[$fixture['type']] }}" aria-label="{{ \App\Models\Ferries::FIXTURES[$fixture['type']] }}"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ \App\Models\Ferries::FIXTURE_ICONS[$fixture['type']] }}" /></svg></span>
                            @endforeach
                            @foreach ($deck['plan'] as $row)
                                @if ($row['number'])
                                    <span class="ferry-row" style="--r: {{ $loop->iteration }}; --c: {{ $row['number'] }}" aria-hidden="true">{{ $loop->iteration }}</span>
                                @endif
                                @foreach ($row['seats'] as $c => $seat)
                                    @php
                                        $at = "--r: {$loop->parent->iteration}; --c: {$c}";
                                        $title = $seat['title'] ?? null;
                                        $tint = isset($seat['tint']) ? new \Illuminate\Support\HtmlString(' data-tint="' . $seat['tint'] % 6 . '"') : '';
                                        $its = $seat['class'] ?? null;
                                    @endphp
                                    @if (! $deck['real'])
                                        <span class="ferry-seat" data-state="available"{{ $tint }} style="{{ $at }}">{{ $seat['number'] }}</span>
                                    @elseif ($seat['state'] === 'yours')
                                        <span class="ferry-seat" data-state="yours" style="{{ $at }}" role="img" title="{{ $title ?? "Seat {$seat['number']}, yours" }}" aria-label="{{ $title ?? "Seat {$seat['number']}, yours" . (isset($seat['mark']) ? ', passenger ' . $seat['mark'] : '') }}">{{ $seat['mark'] ?? $seat['number'] }}</span>
                                    @elseif ($seat['state'] === 'taken' && ! $manage)
                                        <button type="button" class="ferry-seat" data-state="taken" style="{{ $at }}" disabled title="{{ $title ?? "Seat {$seat['number']}, taken" }}" aria-label="{{ $title ?? "Seat {$seat['number']}, taken" }}">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                        </button>
                                    @else
                                        <button type="button" class="ferry-seat" data-state="{{ $seat['state'] }}"{{ $tint }} style="{{ $at }}" title="{{ $title ?? "Seat {$seat['number']}" . ($seat['state'] === 'taken' ? ', taken' : '') }}" aria-label="{{ $title ?? "Seat {$seat['number']}, " . ($its ? "{$its}, " : '') . $seat['state'] }}"
                                            @if ($deck['drawn'] && ! $manage) :disabled="allow !== @js($its ?? $deck['class'])" @if (count($deck['classes']) > 1) :data-own="allow === @js($its)" @endif @endif
                                            aria-pressed="false" :aria-pressed="pick !== null && pick.id === {{ (int) $seat['id'] }}"
                                            @click="pick = { id: {{ (int) $seat['id'] }}, number: @js((string) $seat['number']) }">{{ $seat['number'] }}</button>
                                    @endif
                                @endforeach
                            @endforeach
                        </div>
                        @endif

                        <div class="ferry-stern">
                            {{-- The five vinta-sail stripes, painted on the stern --}}
                            <span class="ferry-livery" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>
                            @if ($plans->count() > 1)
                                <span class="ferry-stairs" title="Stairs between decks">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 20h5v-5h5v-5h5V5h3" /></svg>
                                    Stairs
                                </span>
                            @endif
                            <span>{{ $deck['bays'] ? 'Ramp at the stern' : 'Stern' }}</span>
                        </div>
                    </div>
                </div>
            </section>
        @endforeach
    </div>
</div>
@endif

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
            --above: min(1.5, var(--deck));
            --below: min(1.5, calc(var(--n) - 1 - var(--deck)));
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
        .ferry-deck { position: relative; z-index: 9; width: max-content; margin-inline: auto; }
        .ferry-deck:not([data-pos=active]) { position: absolute; z-index: 1; left: 50%; opacity: .75; cursor: pointer; }
        .ferry-deck[data-pos=above] {
            --a: calc(var(--deck) - var(--i));
            bottom: calc(100% - var(--peek) - 1rem + (var(--a) - 1) * 4.5rem);
            transform-origin: 50% 100%;
            transform: translateX(-50%) perspective(60rem) rotateX(58deg) rotateZ(-24deg) scale(.5);
        }
        .ferry-deck[data-pos=below] {
            --a: calc(var(--i) - var(--deck));
            z-index: calc(8 - var(--a)); /* the next deck down hides the one under it */
            top: calc(100% - var(--peek) + (var(--a) - 1) * 4.5rem);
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
        /* A drawn plan: any number of aisles, each its own strip */
        .ferry-seats[data-drawn] { grid-template-columns: var(--tracks); grid-template-rows: repeat(var(--rows), var(--seat)); }
        .ferry-seats[data-drawn]::before { content: none; }
        .ferry-aisle { grid-column: var(--c); grid-row: 1 / span var(--rows); border-radius: 6px; background: oklch(var(--b2)); }
        /* Rooms: walls around their cells, the name set into the wall, a door swung open */
        .ferry-room { grid-row: calc(var(--top) + 1) / calc(var(--bottom) + 2); grid-column: calc(var(--left) + 1) / calc(var(--right) + 2); position: relative; margin: calc(var(--gap) / -2 - 1.5px); border: 3px solid oklch(var(--bc) / .55); border-radius: 8px; pointer-events: none; }
        .ferry-room b { position: absolute; z-index: 3; left: .5rem; top: 0; max-width: calc(100% - 1rem); overflow: hidden; padding: 1px 6px; translate: 0 calc(-50% - 1.5px); border-radius: 5px; background: oklch(var(--bc)); color: oklch(var(--b1)); font-size: .625rem; font-weight: 600; line-height: 1.3; text-overflow: ellipsis; white-space: nowrap; }
        .ferry-door { grid-row: var(--r); grid-column: var(--c); position: relative; z-index: 2; place-self: end center; width: 22px; height: 5px; margin-bottom: calc(var(--gap) / -2 - 2.5px); background: oklch(var(--b1)); pointer-events: none; }
        .ferry-door[data-wall=top] { place-self: start center; margin: calc(var(--gap) / -2 - 2.5px) 0 0; }
        .ferry-door::after { content: ""; position: absolute; left: 0; bottom: 2px; width: 22px; height: 2.5px; border-radius: 2px; background: oklch(var(--bc) / .8); transform-origin: 0 50%; rotate: 38deg; }
        .ferry-door[data-wall=top]::after { rotate: -38deg; }
        .ferry-fixture { grid-column: var(--c); grid-row: var(--r); display: grid; place-items: center; border-radius: 6px; background: oklch(var(--b2)); color: oklch(var(--bc) / .75); }
        .ferry-fixture svg { width: 60%; max-width: 1.4rem; }

        /* A quiet colour per class; the letter in the seat number says the same without colour */
        .ferry-seat[data-tint="1"] { --hue: #1769c2; }
        .ferry-seat[data-tint="2"] { --hue: #1b9e5a; }
        .ferry-seat[data-tint="3"] { --hue: #f2b705; }
        .ferry-seat[data-tint="4"] { --hue: #d7263d; }
        .ferry-seat[data-tint="5"] { --hue: #8250c4; }
        .ferry-seat[data-tint]:not([data-tint="0"], [data-state=taken], [data-state=yours]) { border-color: color-mix(in oklab, var(--hue) 60%, oklch(var(--b1))); background: color-mix(in oklab, var(--hue) 17%, oklch(var(--b1))); }
        .ferry-classes { display: flex; flex-wrap: wrap; gap: .5rem 1.25rem; margin-bottom: .75rem; font-size: .875rem; color: oklch(var(--bc) / .75); }
        .ferry-classes li { display: flex; align-items: center; gap: .5rem; }
        .ferry-classes .ferry-seat { width: 1.75rem; height: 1.75rem; border-bottom-width: 5px; }

        /* The vehicle deck: lanes from bow to stern */
        .vd-grid { --bay: clamp(30px, (100cqw - 7rem) / var(--lanes) - 6px, 46px); display: grid; gap: 6px; justify-content: center; padding: 10px 16px 14px; grid-template-columns: repeat(var(--lanes), var(--bay)); grid-template-rows: repeat(var(--rows), calc(var(--bay) * 1.55)); touch-action: pan-y; user-select: none; -webkit-user-select: none; }
        .vd-bay { grid-column: var(--c); grid-row: var(--r); display: grid; min-width: 0; min-height: 0; place-items: center; border: 1.5px solid oklch(var(--bc) / .35); border-radius: 8px; background: oklch(var(--b1)); color: oklch(var(--bc) / .8); }
        .vd-bay[data-bay=M] { border-color: #1769c2; background: color-mix(in oklab, #1769c2 15%, oklch(var(--b1))); }
        .vd-bay[data-bay=T] { border-color: #b98a00; background: color-mix(in oklab, #f2b705 20%, oklch(var(--b1))); }
        .vd-bay[data-bay=X] { border-style: dashed; background: oklch(var(--b3)); color: oklch(var(--bc) / .55); }
        .vd-bay svg { width: 62%; max-height: 86%; }

        /* A mixed deck: this passenger's own seats stand up, the other classes lie flat */
        button.ferry-seat[data-state=available]:disabled { border-color: oklch(var(--bc) / .16); background: transparent; color: oklch(var(--bc) / .45); box-shadow: none; cursor: not-allowed; translate: none; }
        .ferry-seat[data-state=available][data-own]:not(:disabled) { border-color: oklch(var(--p)); background: oklch(var(--p) / .12); font-weight: 700; }

        @container ferry (max-width: 32rem) {
            .ferry-seats[data-drawn] { --seat: min(40px, (100cqw - 4.5rem - var(--aisles) * (var(--aisle) + var(--gap))) / var(--across) - var(--gap)); }
        }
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
        /* Back office: a taken seat can be opened too */
        button.ferry-seat[data-state=taken]:not(:disabled) { color: oklch(var(--bc) / .75); cursor: pointer; }
        button.ferry-seat[data-state=taken]:not(:disabled):hover { border-color: oklch(var(--p)); }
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
            .ferry[data-wide] .ferry-deck[data-pos=above] { transform: translateY(calc(-50% - var(--peek) / 2 + 1rem - (var(--a) - 1) * 6.5rem)) translateZ(-22rem) rotateX(62deg) rotateZ(-26deg) scale(.72); }
            .ferry[data-wide] .ferry-deck[data-pos=below] { transform: translateY(calc(50% + var(--peek) / 2 + 1.5rem + (var(--a) - 1) * 6.5rem)) translateZ(-22rem) rotateX(62deg) rotateZ(-26deg) scale(.72); }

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
            .ferry[data-wide] .ferry-seats[data-drawn] { grid-template-columns: repeat(var(--rows), var(--seat)); grid-template-rows: var(--tracks); }
            .ferry[data-wide] .ferry-aisle { grid-row: var(--c); grid-column: 1 / span var(--rows); }
            .ferry[data-wide] .vd-grid { --bay: min(52px, (100cqw - 21rem) / var(--rows) / 1.55 - 4px); grid-template-columns: repeat(var(--rows), calc(var(--bay) * 1.55)); grid-template-rows: repeat(var(--lanes), var(--bay)); padding: 16px 4px 16px 16px; }
            .ferry[data-wide] .vd-bay { grid-column: calc(var(--rows) + 1 - var(--r)); grid-row: var(--c); }
            .ferry[data-wide] .vd-bay svg { width: calc(var(--bay) * .72); height: calc(var(--bay) * 1.2); max-height: none; rotate: 90deg; }
            .ferry[data-wide] .ferry-room { grid-column: calc(var(--rows) - var(--bottom)) / calc(var(--rows) + 1 - var(--top)); grid-row: calc(var(--left) + 1) / calc(var(--right) + 2); }
            .ferry[data-wide] .ferry-fixture, .ferry[data-wide] .ferry-door { grid-column: calc(var(--rows) + 1 - var(--r)); grid-row: var(--c); }
            .ferry[data-wide] .ferry-door { place-self: center start; width: 5px; height: 22px; margin: 0 0 0 calc(var(--gap) / -2 - 2.5px); }
            .ferry[data-wide] .ferry-door[data-wall=top] { place-self: center end; margin: 0 calc(var(--gap) / -2 - 2.5px) 0 0; }
            .ferry[data-wide] .ferry-door::after { left: 1px; top: 0; bottom: auto; width: 2.5px; height: 22px; transform-origin: 50% 0; rotate: -38deg; }
            .ferry[data-wide] .ferry-door[data-wall=top]::after { rotate: 38deg; }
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
