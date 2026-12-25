{{--
    The ship of /vessels (x-ferry-decks), but you draw on it. Any class can go on any deck: pick what to draw,
    then click or drag. Rooms are dragged as rectangles; they get walls, a door, a name and a class of their own.

    Props
      drawing  Ferries::drawing(), but with every class as chr(97 + its key in `classes`)
      classes  list of ['key', 'id' (saved fare or null), 'type', 'on', 'seats' (saved count)], one for every class
               the ferry could have (AdminFerryController::form)
      vehicles rows of the cargo deck (App\Services\CargoSpace), [] = none, null = hide it: the cargo tables are missing
      touched  false while the stored seats still stand: nothing is posted until something is drawn

    Posts `drawing` (json, read by Ferries::readDrawing) and `vehicle_deck` (json rows, read by CargoSpace), each once it is drawn on.
    The cargo deck is always the lowest one, and there is one at most.
    The default slot holds the fares. It can use this component's Alpine scope:
      classes[key].on, seatsOf(key), addClass(key), removeClass(key), vehicles (its deck or undefined), spaces
    See admin/ferries/crud/fare-row.blade.php.

    The ship lies lengthwise (bow right) when the rows fit across, else it is the flat, bow-up plan.
--}}
@props(['drawing', 'classes', 'vehicles' => null, 'touched' => false])

@php
    // Alpine comes with Livewire's script: ask for it on pages that have no Livewire component
    app('livewire')->forceAssetInjection();

    $decks = $drawing['decks'];

    if ($vehicles) {
        $decks[] = ['name' => 'Cargo Deck', 'kind' => 'vehicles', 'rows' => $vehicles, 'rooms' => []];
    }

    $seed = [
        'classes' => array_map(fn ($class) => \Illuminate\Support\Arr::only($class, ['key', 'id', 'type', 'on', 'seats']), $classes),
        'decks' => array_map(fn ($deck, $i) => $deck + ['uid' => $i, 'focus' => [0, 0]], $decks, array_keys($decks)),
        'canCarry' => $vehicles !== null,
        // No cargo deck is posted as such: the column's own default is 10 spaces
        'loaded' => old('vehicle_deck') !== null || $vehicles === [],
        'bays' => \App\Models\Ferries::BAYS,
        'touched' => $touched,
        'maxRows' => \App\Models\Ferries::MAX_ROWS,
        'maxColumns' => \App\Models\Ferries::MAX_COLUMNS,
        'maxDecks' => \App\Models\Ferries::MAX_DECKS,
        'fixtures' => \App\Models\Ferries::FIXTURES,
        'icons' => \App\Models\Ferries::FIXTURE_ICONS,
    ];
    $steppers = [
        ['label' => 'Port side', 'value' => 'blocks()[0]', 'less' => 'widen(0, -1)', 'more' => 'widen(0, 1)', 'min' => '! fits(0, -1)', 'max' => '! fits(0, 1)', 'what' => 'seat on the port side'],
        ['label' => 'Middle', 'value' => 'blocks()[1]', 'less' => 'widen(1, -1)', 'more' => 'widen(1, 1)', 'min' => '! fits(1, -1)', 'max' => '! fits(1, 1)', 'what' => 'seat in the middle'],
        ['label' => 'Starboard', 'value' => 'blocks()[2]', 'less' => 'widen(2, -1)', 'more' => 'widen(2, 1)', 'min' => '! fits(2, -1)', 'max' => '! fits(2, 1)', 'what' => 'seat on the starboard side'],
        ['label' => 'Rows', 'value' => 'current.rows.length', 'less' => 'removeRow()', 'more' => 'addRow()', 'min' => 'current.rows.length === 1', 'max' => 'current.rows.length === maxRows', 'what' => 'row at the stern'],
    ];
    $svg = fn ($path) => new \Illuminate\Support\HtmlString('<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . $path . '" /></svg>');
    $up = 'm4.5 15.75 7.5-7.5 7.5 7.5';
    $down = 'm19.5 8.25-7.5 7.5-7.5-7.5';
    $undo = 'M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3';
@endphp

{{-- The look of the ship --}}
<x-ferry-decks />

<div {{ $attributes->class('dk') }} x-data="deckDesigner(@js($seed))"
    @keydown="shortcut($event)" @keydown.escape.window="cancel()"
    @pointermove.window="drag($event)" @pointerup.window="release()" @pointercancel.window="pen = null">

    <input type="hidden" name="drawing" :value="json" :disabled="! touched" disabled>
    @if ($vehicles !== null)
        <input type="hidden" name="vehicle_deck" :value="JSON.stringify(vehicles?.rows ?? [])" :disabled="! loaded" disabled>
    @endif

    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-3">
        <div class="max-w-2xl">
            <h2 class="font-display text-3xl font-extrabold tracking-tight">Decks</h2>
            <p class="mt-1 text-base-content/70">Draw the ship the way it is, from the top deck down. Seats count for sailings you add from now on: sailings already on the timetable keep the seats they have.</p>
        </div>
        <p class="flex items-baseline gap-2" aria-live="polite">
            <span class="font-display text-5xl font-extrabold leading-none tabular-nums" x-text="total"></span>
            <span class="text-base-content/70">seats<span x-show="vehicles"> and <span class="font-semibold tabular-nums text-base-content" x-text="spaces"></span> vehicle spaces</span></span>
        </p>
    </div>

    {{-- The ship from top to bottom --}}
    <div class="dk-tabs" role="group" aria-label="Decks">
        <template x-for="(d, i) in decks" :key="d.uid">
            <button type="button" class="dk-tab" :aria-pressed="at === i" @click="go(i)">
                <span class="w-full truncate font-display text-xl font-extrabold leading-tight" x-text="d.name"></span>
                <span class="text-sm tabular-nums text-base-content/70" x-text="summary(d)"></span>
            </button>
        </template>
        <button type="button" class="dk-tab dk-tab-add" @click="addDeck()" x-show="floors < maxDecks">
            <span class="flex items-center gap-1.5 whitespace-nowrap font-display text-base font-extrabold leading-tight">
                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                Passenger deck
            </span>
            <span class="text-sm">Add seats and rooms</span>
        </button>
        <button type="button" class="dk-tab dk-tab-add" @click="addVehicles()" x-show="canCarry && ! vehicles" x-cloak>
            <span class="flex items-center gap-1.5 whitespace-nowrap font-display text-base font-extrabold leading-tight">
                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                Cargo Deck
            </span>
            <span class="text-sm">Add lanes for cars and trucks</span>
        </button>
    </div>

    <div class="space-y-4">
        <div class="dk-tools" role="toolbar" aria-label="The cargo deck" x-show="current.kind" x-cloak>
            <div class="dk-tool" role="group" aria-label="What a space is for">
                <span class="dk-label">Draw on the deck</span>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Models\Ferries::BAYS as $code => $bay)
                        <button type="button" class="dk-brush" :aria-pressed="bay === '{{ $code }}'" @click="bay = '{{ $code }}'">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 40" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linejoin="round" d="{{ $bay['path'] }}" /></svg> {{ $bay['name'] }}
                        </button>
                    @endforeach
                </div>
            </div>
            @foreach ([['Lanes', 'current.rows[0].length', 'lanes', 'current.rows[0].length', 8, 'lane'], ['Spaces in a lane', 'current.rows.length', 'berths', 'current.rows.length', 30, 'space in every lane']] as [$label, $value, $change, $now, $most, $what])
                <div class="dk-tool" role="group" aria-label="{{ $label }}">
                    <span class="dk-label">{{ $label }}</span>
                    <div class="dk-step">
                        <button type="button" @click="{{ $change }}(-1)" :disabled="{{ $now }} <= 1" aria-label="One {{ $what }} fewer">{{ $svg('M5 12h14') }}</button>
                        <output x-text="{{ $value }}"></output>
                        <button type="button" @click="{{ $change }}(1)" :disabled="{{ $now }} >= {{ $most }}" aria-label="One {{ $what }} more">{{ $svg('M12 5v14M5 12h14') }}</button>
                    </div>
                </div>
            @endforeach
            <div class="dk-tool dk-tool-end">
                <button type="button" class="btn btn-outline" @click="draw(current, current.rows.map((row) => 'V'.repeat(row.length)))">Open every space</button>
                <button type="button" class="dk-icon" @click="undo()" :disabled="! past.length" title="Undo (Ctrl+Z)" aria-label="Undo">{{ $svg($undo) }}</button>
                <button type="button" class="dk-icon -scale-x-100" @click="redo()" :disabled="! next.length" title="Redo (Ctrl+Y)" aria-label="Redo">{{ $svg($undo) }}</button>
            </div>
        </div>

        <div class="dk-tools" role="toolbar" aria-label="What to draw" x-show="! current.kind">
            <div class="dk-tool" role="group" aria-label="Seats">
                <span class="dk-label">Draw seats</span>
                <div class="flex flex-wrap gap-2">
                    <template x-for="k in onBoard" :key="k.key">
                        <button type="button" class="dk-brush" :aria-pressed="tool === letter(k.type)" @click="pickTool(letter(k.type))">
                            <span class="ferry-seat" :data-tint="tint(letter(k.type))" x-text="k.type[0]" aria-hidden="true"></span>
                            <span x-text="k.type"></span>
                            <small :class="seatsOf(k.key) ? '' : 'font-semibold text-error'" x-text="seatsOf(k.key) + (seatsOf(k.key) === 1 ? ' seat' : ' seats')"></small>
                        </button>
                    </template>
                    <template x-for="k in classes.filter(k => ! k.on)" :key="k.key">
                        <button type="button" class="dk-brush dk-brush-add" @click="addClass(k.key)">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                            <span x-text="k.type"></span>
                        </button>
                    </template>
                </div>
            </div>
            <div class="dk-tool" role="group" aria-label="Rooms and floor">
                <span class="dk-label">Rooms and floor</span>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="dk-brush" :aria-pressed="tool === 'room'" @click="pickTool('room')">{{ $svg('M4 4h16v16h-7M4 4v16h5M9 20a4 4 0 0 1 4-4') }} Room</button>
                    <button type="button" class="dk-brush" :aria-pressed="tool === '_'" @click="pickTool('_')">{{ $svg('M8 3v18M16 3v18M12 6v2m0 3v2m0 3v2') }} Aisle</button>
                    @foreach (\App\Models\Ferries::FIXTURES as $code => $fixture)
                        <button type="button" class="dk-brush" :aria-pressed="tool === '{{ $code }}'" @click="pickTool('{{ $code }}')">{{ $svg(\App\Models\Ferries::FIXTURE_ICONS[$code]) }} {{ $fixture }}</button>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Big moves for the deck in front --}}
        <div class="dk-tools" role="toolbar" aria-label="Shape of the deck" x-show="! current.kind">
            <div class="dk-tool" role="group" aria-label="Seats abreast">
                <span class="dk-label">Seats abreast</span>
                <div class="flex">
                    @foreach ([[2, 0, 2], [3, 0, 3], [2, 3, 2]] as $preset)
                        <button type="button" class="dk-preset" @click="abreast(@js($preset))" :aria-pressed="blocks().join() === '{{ implode(',', $preset) }}'" aria-label="{{ implode(' plus ', array_filter($preset)) }}">
                            <span class="dk-mini" aria-hidden="true">
                                @foreach (array_filter($preset) as $count)
                                    <span>{!! str_repeat('<i></i>', $count) !!}</span>
                                @endforeach
                            </span>
                            {{ implode(' + ', array_filter($preset)) }}
                        </button>
                    @endforeach
                </div>
            </div>

            @foreach ($steppers as $step)
                <div class="dk-tool" role="group" aria-label="{{ $step['label'] }}">
                    <span class="dk-label">{{ $step['label'] }}</span>
                    <div class="dk-step">
                        <button type="button" @click="{{ $step['less'] }}" :disabled="{{ $step['min'] }}" aria-label="One {{ $step['what'] }} fewer">{{ $svg('M5 12h14') }}</button>
                        <output x-text="{{ $step['value'] }}"></output>
                        <button type="button" @click="{{ $step['more'] }}" :disabled="{{ $step['max'] }}" aria-label="One {{ $step['what'] }} more">{{ $svg('M12 5v14M5 12h14') }}</button>
                    </div>
                </div>
            @endforeach

            <div class="dk-tool">
                <label class="dk-label" for="dk-fill">Fill to</label>
                <div class="dk-step">
                    {{-- No name: it steers the drawing and is not posted --}}
                    <input id="dk-fill" type="text" inputmode="numeric" maxlength="3" x-model="target" @keydown.enter.prevent="fill()" aria-label="Number of seats to fill this deck to">
                    <button type="button" class="dk-word" @click="fill()">seats</button>
                </div>
            </div>

            <div class="dk-tool dk-tool-end">
                <button type="button" class="btn btn-outline" @click="clear()">Clear deck</button>
                <button type="button" class="dk-icon" @click="undo()" :disabled="! past.length" title="Undo (Ctrl+Z)" aria-label="Undo">{{ $svg($undo) }}</button>
                <button type="button" class="dk-icon -scale-x-100" @click="redo()" :disabled="! next.length" title="Redo (Ctrl+Y)" aria-label="Redo">{{ $svg($undo) }}</button>
            </div>
        </div>

        <p class="dk-hint" role="status"><span x-text="said || hint"></span></p>

        <div class="ferry" role="group" aria-label="Deck drawing" :data-wide="wide" :data-dir="dir"
            :style="{ '--deck': at, '--n': decks.length, '--rows-max': longest }"
            @keydown.page-up.prevent="go(at - 1)" @keydown.page-down.prevent="go(at + 1)">
            <div class="ferry-bar">
                <div class="flex min-w-0 flex-1 basis-72 flex-wrap items-center gap-2">
                    <input type="text" class="dk-name" maxlength="40" aria-label="Name of this deck" :value="current.name" x-show="! current.kind" @keydown.enter.prevent="$event.target.blur()" @change="nameDeck($event.target)">
                    <strong class="font-display text-xl font-bold" x-show="current.kind" x-cloak>Cargo Deck</strong>
                    <button type="button" class="dk-icon" x-show="! current.kind" @click="moveDeck(-1)" :disabled="at === 0" title="Move this deck up" aria-label="Move this deck up">{{ $svg('M12 19.5v-15m0 0-6.75 6.75M12 4.5l6.75 6.75') }}</button>
                    <button type="button" class="dk-icon" x-show="! current.kind" @click="moveDeck(1)" :disabled="at >= floors - 1" title="Move this deck down" aria-label="Move this deck down">{{ $svg('M12 4.5v15m0 0 6.75-6.75M12 19.5l-6.75-6.75') }}</button>
                    <button type="button" class="dk-icon" x-show="! current.kind" @click="copyDeck()" :disabled="floors >= maxDecks" title="Copy this deck" aria-label="Copy this deck">{{ $svg('M8 8h12v12H8zM16 8V4H4v12h4') }}</button>
                    <button type="button" class="dk-icon text-error" @click="removeDeck()" :disabled="! current.kind && floors === 1" title="Remove this deck" aria-label="Remove this deck">{{ $svg('M6 7h12M9.5 7V4.5h5V7M7.5 7l.75 13h7.5L16.5 7M10.5 10.5v6M13.5 10.5v6') }}</button>
                </div>
                <div class="ferry-nav" x-show="decks.length > 1">
                    <button type="button" @click="go(at - 1)" :aria-disabled="at === 0">{{ $svg($up) }} Deck up</button>
                    <button type="button" @click="go(at + 1)" :aria-disabled="at === decks.length - 1">{{ $svg($down) }} Deck down</button>
                </div>
            </div>

            <div class="ferry-stage">
                <template x-for="(d, i) in decks" :key="d.uid">
                    <section class="ferry-deck" :style="{ '--i': i }" :data-pos="at > i ? 'above' : at < i ? 'below' : 'active'" :aria-label="d.name" @click="go(i)">
                        <p class="ferry-tag"><strong x-text="d.name"></strong> <span x-text="summary(d)"></span></p>

                        <div class="ferry-hull" :inert="at !== i">
                            <div class="ferry-bow">
                                <svg class="ferry-bow-up" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path d="M0 100C0 62 20 24 50 0c30 24 50 62 50 100" vector-effect="non-scaling-stroke" /></svg>
                                <svg class="ferry-bow-right" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0c38 0 76 20 100 50C76 80 38 100 0 100" vector-effect="non-scaling-stroke" /></svg>
                                <span>Bow</span>
                            </div>
                            <div class="ferry-body">
                                <template x-if="d.kind">
                                    <div class="vd-grid" role="group" aria-label="Spaces on the cargo deck" :style="{ '--rows': d.rows.length, '--lanes': d.rows[0].length }"
                                        @pointerdown="press($event, d)" @click="tap($event, d)" @keydown="key($event, d, $el)">
                                        <template x-for="cell in berthsOf(d)" :key="cell.key">
                                            <button type="button" class="dk-cell vd-bay" :style="{ '--r': cell.r + 1, '--c': cell.c + 1 }" :data-r="cell.r" :data-c="cell.c" :data-bay="cell.is"
                                                :tabindex="d.focus[0] === cell.r && d.focus[1] === cell.c ? 0 : -1" :aria-label="`Lane ${cell.c + 1}, space ${cell.r + 1}, ${bays[cell.is].name}`">
                                                <svg viewBox="0 0 24 40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path :d="bays[cell.is].path" /></svg>
                                            </button>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="! d.kind">
                                <div class="dk-grid" role="group" aria-describedby="dk-help" :aria-label="`Floor of the ${d.name}`" :data-tool="tool === 'room' ? 'room' : 'draw'" x-effect="paint($el, d, i)"
                                    @pointerdown="press($event, d)" @click="tap($event, d)" @keydown="key($event, d, $el)"></div>
                                </template>
                                <div class="ferry-stern">
                                    <span class="ferry-livery" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>
                                    <span></span>
                                    <span x-text="d.kind ? 'Ramp at the stern' : 'Stern'"></span>
                                </div>
                            </div>
                        </div>
                    </section>
                </template>
            </div>

            {{-- The room in hand, right at the room --}}
            <template x-if="current.rooms[room] && ! pen">
                <div class="dk-room" role="group" aria-label="Room" :style="{ left: spot.x + 'px', top: spot.y + 'px' }" @keydown.escape.stop="room = null" x-init="$nextTick(() => place())">
                    <div class="flex items-end gap-2">
                        <label class="min-w-0 flex-1">
                            <span class="dk-label">Room name</span>
                            <input type="text" class="dk-name" maxlength="40" :value="current.rooms[room]?.name" @keydown.enter.prevent="$event.target.blur()" @change="nameRoom($event.target)">
                        </label>
                        <button type="button" class="btn btn-outline btn-error h-11 min-h-0" @click="removeRoom()">Remove room</button>
                    </div>
                    <div role="group" aria-label="Class of this room">
                        <span class="dk-label">Its seats are</span>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="k in onBoard" :key="k.key">
                                <button type="button" class="dk-brush" :aria-pressed="current.rooms[room]?.class === k.type" @click="classRoom(k.type)">
                                    <span class="ferry-seat" :data-tint="tint(letter(k.type))" x-text="k.type[0]" aria-hidden="true"></span>
                                    <span x-text="k.type"></span>
                                </button>
                            </template>
                        </div>
                        <p class="mt-2 text-sm text-base-content/70" x-show="onBoard.length === 1">Add another class under "Draw seats" to give this room its own fare.</p>
                    </div>
                    <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
                        @foreach ([['Rows', 'bottom', 'top', 'grow(-1, 0)', 'grow(1, 0)'], ['Seats across', 'right', 'left', 'grow(0, -1)', 'grow(0, 1)']] as [$label, $end, $start, $less, $more])
                            <div role="group" aria-label="{{ $label }} of the room">
                                <span class="dk-label">{{ $label }}</span>
                                <div class="dk-step">
                                    <button type="button" @click="{{ $less }}" aria-label="Smaller">{{ $svg('M5 12h14') }}</button>
                                    <output x-text="(current.rooms[room]?.{{ $end }} ?? 0) - (current.rooms[room]?.{{ $start }} ?? 0) + 1"></output>
                                    <button type="button" @click="{{ $more }}" aria-label="Larger">{{ $svg('M12 5v14M5 12h14') }}</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div class="flex gap-2" role="group" aria-label="Move the room">
                            {{-- Arrows follow the way the ship lies on screen --}}
                            <button type="button" class="dk-icon" @click="wide ? moveRoom(1, 0) : moveRoom(0, -1)" aria-label="Move the room left">{{ $svg('M15.75 19.5 8.25 12l7.5-7.5') }}</button>
                            <button type="button" class="dk-icon" @click="wide ? moveRoom(0, -1) : moveRoom(-1, 0)" aria-label="Move the room up">{{ $svg($up) }}</button>
                            <button type="button" class="dk-icon" @click="wide ? moveRoom(0, 1) : moveRoom(1, 0)" aria-label="Move the room down">{{ $svg($down) }}</button>
                            <button type="button" class="dk-icon" @click="wide ? moveRoom(-1, 0) : moveRoom(0, 1)" aria-label="Move the room right">{{ $svg('m8.25 4.5 7.5 7.5-7.5 7.5') }}</button>
                        </div>
                        <button type="button" class="btn btn-primary h-11 min-h-0" @click="room = null">Done</button>
                    </div>
                </div>
            </template>
        </div>

        <p id="dk-help" class="text-sm text-base-content/70" x-show="! current.kind">
            The number of a row empties or fills it, and the arrows at the bow turn a column into an aisle.
            <span class="hidden lg:inline">On the keyboard: arrow keys move, Space draws (for a room, on two corners), Shift with an arrow paints, R does the row, C the column, Page Up and Page Down change deck, Ctrl+Z and Ctrl+Y undo and redo.</span>
        </p>
    </div>

    {{ $slot }}
</div>

@once
    <style>
        .dk { --ink: oklch(var(--bc)); display: grid; gap: 1.5rem; }
        .dk > * { min-width: 0; }

        /* Decks as cards, like the vessel picker on /vessels */
        .dk-tabs { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(10.5rem, 100%), 1fr)); gap: .875rem; }
        .dk-tab { display: flex; flex-direction: column; align-items: flex-start; gap: .125rem; padding: .75rem 1rem; border: 2px solid oklch(var(--b3)); border-radius: 1rem; background: oklch(var(--b1)); text-align: left; transition: translate .15s ease-out, border-color .15s ease-out, box-shadow .15s ease-out; }
        .dk-tab:hover { border-color: oklch(var(--bc) / .5); }
        .dk-tab:active { translate: 0 1px; }
        .dk-tab[aria-pressed=true] { border-color: var(--ink); box-shadow: 4px 4px 0 0 var(--ink); translate: 0 -2px; }
        .dk-tab-add { border-style: dashed; border-color: oklch(var(--bc) / .25); background: transparent; color: oklch(var(--bc) / .7); }
        .dk-tab-add:hover { border-color: oklch(var(--p)); color: oklch(var(--bc)); }

        .dk-tools { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem 1.25rem; padding: 1rem; border: 1px solid oklch(var(--b3)); border-radius: 1rem; background: oklch(var(--b1)); }
        .dk-tool-end { display: flex; gap: .5rem; margin-left: auto; }
        /* What a click draws */
        .dk-brush { display: inline-flex; height: 2.75rem; align-items: center; gap: .5rem; padding: 0 .8rem; border: 1px solid oklch(var(--bc) / .2); border-radius: .75rem; background: oklch(var(--b1)); font-size: .9375rem; font-weight: 600; white-space: nowrap; transition: background-color .12s ease-out, box-shadow .12s ease-out, translate .12s ease-out; }
        .dk-brush:hover { background: oklch(var(--b2)); }
        .dk-brush:active { translate: 0 1px; }
        .dk-brush[aria-pressed=true] { border-color: var(--ink); box-shadow: 0 0 0 1px var(--ink), 3px 3px 0 0 var(--ink); }
        .dk-brush > svg { width: 1.15rem; height: 1.15rem; }
        .dk-brush > svg[viewBox="0 0 24 40"] { width: 1rem; height: 1.65rem; }
        .dk-brush .ferry-seat { width: 1.6rem; height: 1.6rem; border-bottom-width: 4px; border-radius: 6px; box-shadow: none; }
        .dk-brush small { font-size: .8125rem; font-weight: 500; font-variant-numeric: tabular-nums; color: oklch(var(--bc) / .65); }
        .dk-brush-add { border-style: dashed; color: oklch(var(--bc) / .75); }
        .dk-icon { display: grid; width: 2.75rem; height: 2.75rem; place-items: center; border: 1px solid oklch(var(--bc) / .2); border-radius: .75rem; background: oklch(var(--b1)); transition: background-color .12s ease-out; }
        .dk-icon:hover:not(:disabled) { background: oklch(var(--b2)); }
        .dk-icon:disabled { color: oklch(var(--bc) / .3); cursor: not-allowed; }
        .dk-icon svg { width: 1.15rem; height: 1.15rem; }
        .dk-name { width: 100%; min-width: 0; max-width: 18rem; height: 2.75rem; padding: 0 .75rem; border: 1px solid oklch(var(--bc) / .2); border-radius: .75rem; background: oklch(var(--b1)); font-family: "Bricolage Grotesque", Inter, sans-serif; font-size: 1.25rem; font-weight: 700; }
        .dk-name:focus { border-color: oklch(var(--p)); outline: 3px solid oklch(var(--p) / .25); }
        .dk .ferry { position: relative; }
        .dk-hint { min-height: 1.5rem; font-weight: 500; }
        .dk-room { position: absolute; z-index: 40; display: grid; gap: .875rem; width: min(24rem, 100%); padding: 1rem; border: 2px solid var(--ink); border-radius: 1rem; background: oklch(var(--b1)); box-shadow: 6px 6px 0 0 var(--ink); }
        .dk-room .dk-name { max-width: none; }
        .dk-handle { position: absolute; z-index: 4; width: 18px; height: 18px; border: 3px solid oklch(var(--p)); border-radius: 50%; background: oklch(var(--b1)); pointer-events: auto; touch-action: none; cursor: grab; translate: -50% -50%; }
        .dk-handle::after { content: ""; position: absolute; inset: -13px; }
        .dk-grid[data-busy] .ferry-room b { pointer-events: none; }

        .vd-grid button { cursor: pointer; }
        .vd-grid button:hover { background: oklch(var(--p) / .16); }
        .vd-grid button:focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: 2px; }

        .dk-label { display: block; margin-bottom: .375rem; font-size: .8125rem; font-weight: 600; }
        .dk-step, .dk-preset { border: 1px solid oklch(var(--bc) / .2); background: oklch(var(--b1)); }
        .dk-step { display: inline-flex; height: 2.75rem; border-radius: .75rem; overflow: hidden; }
        .dk-step button { display: grid; width: 2.75rem; place-items: center; transition: background-color .12s ease-out; }
        .dk-step button svg { width: 1rem; height: 1rem; }
        .dk-step button.dk-word { width: auto; padding: 0 .9rem; border-left: 1px solid oklch(var(--bc) / .2); font-size: .9375rem; font-weight: 600; }
        .dk-step button:hover:not(:disabled) { background: oklch(var(--b2)); }
        .dk-step button:active:not(:disabled) { background: oklch(var(--b3)); }
        .dk-step button:disabled { color: oklch(var(--bc) / .3); cursor: not-allowed; }
        .dk-step output, .dk-step input { width: 2rem; background: transparent; text-align: center; font-family: "Bricolage Grotesque", Inter, sans-serif; font-size: 1.125rem; font-weight: 700; line-height: 2.625rem; font-variant-numeric: tabular-nums; }
        .dk-step input { width: 3.75rem; outline: none; }
        .dk-step:focus-within:has(input:focus) { border-color: oklch(var(--p)); outline: 3px solid oklch(var(--p) / .25); }
        .dk-preset { display: inline-flex; flex-direction: column; align-items: center; justify-content: center; gap: .3rem; height: 2.75rem; min-width: 4.5rem; padding: 0 .75rem; font-size: .75rem; font-weight: 600; line-height: 1; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .dk-preset:not(:first-child) { margin-left: -1px; }
        .dk-preset:first-child { border-radius: .75rem 0 0 .75rem; }
        .dk-preset:last-child { border-radius: 0 .75rem .75rem 0; }
        .dk-preset:hover { background: oklch(var(--b2)); }
        .dk-preset[aria-pressed=true] { position: relative; z-index: 1; border-color: var(--ink); background: var(--ink); color: oklch(var(--b1)); }
        .dk-mini, .dk-mini span { display: flex; gap: 2px; }
        .dk-mini { gap: 6px; }
        .dk-mini i { width: 6px; height: 7px; border-radius: 2px; background: currentColor; }
        .dk :is(.dk-tab, .dk-preset, .dk-brush, .dk-icon, .dk-step button):focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: 2px; z-index: 2; }
        .dk .dk-step button:focus-visible { outline-offset: -3px; border-radius: .625rem; }

        /* The drawing. Track 0 holds the row numbers and the column arrows, the last one the "add a row" strip */
        .dk-grid { --grip: 22px; display: grid; gap: var(--gap); justify-content: center; padding: 4px 10px 12px; grid-template-columns: var(--grip) var(--tracks) var(--grip); grid-template-rows: var(--grip) repeat(var(--rows), var(--seat)) 28px; user-select: none; -webkit-user-select: none; touch-action: pan-y; }
        .dk-grid > * { grid-column: calc(var(--c) + 1); grid-row: calc(var(--r) + 1); min-width: 0; padding: 0; }
        .dk-grid > .dk-add { grid-column: 2 / -2; }
        .dk-grid[data-tool=room] { touch-action: none; cursor: crosshair; }
        .dk-grid[data-tool=room] .dk-cell { cursor: crosshair; }
        .dk-grid > .ferry-room { grid-row: calc(var(--top) + 2) / calc(var(--bottom) + 3); grid-column: calc(var(--left) + 2) / calc(var(--right) + 3); }
        .dk-grid > .ferry-room b { pointer-events: auto; cursor: pointer; }
        .dk-grid > .ferry-room[data-on] { border-color: oklch(var(--p)); }
        .dk-grid > .ferry-room[data-on] b { background: oklch(var(--p)); color: oklch(var(--pc)); }
        .dk-grid > .ferry-room[data-new] { border: 2px dashed oklch(var(--p)); background: oklch(var(--p) / .1); }
        .dk-grid > .ferry-door { padding: 0; }
        .dk-cell[data-state=fixture] { border: 1.5px solid oklch(var(--bc) / .2); border-radius: 9px; background: oklch(var(--b2)); box-shadow: none; color: oklch(var(--bc) / .8); }
        .dk-cell[data-state=fixture] svg { width: 60%; height: 60%; }
        .dk-cell[data-state=floor] { border: 1.5px dashed oklch(var(--bc) / .2); border-radius: 9px; background: oklch(var(--b2) / .6); box-shadow: none; cursor: pointer; }
        .dk-cell[data-state=floor]:hover { border: 1.5px solid oklch(var(--p)); background: oklch(var(--p) / .14); }
        .dk-grip, .dk-add { display: grid; place-items: center; border-radius: 6px; color: oklch(var(--bc) / .6); font-size: .6875rem; font-weight: 600; font-variant-numeric: tabular-nums; cursor: pointer; }
        .dk-grip svg { width: .75rem; height: .75rem; }
        .dk-grip:hover { background: oklch(var(--bc) / .1); color: var(--ink); }
        .dk-add { border: 1.5px dashed oklch(var(--bc) / .3); font-size: .75rem; white-space: nowrap; }
        .dk-add:hover { border-color: oklch(var(--p)); background: oklch(var(--p) / .14); color: var(--ink); }
        .dk-add:disabled { visibility: hidden; }
        .dk-add span { display: flex; align-items: center; gap: .25rem; }
        :is(.dk-grip, .dk-add):focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: 1px; }

        @container ferry (max-width: 32rem) {
            .dk-grid { --grip: 18px; --seat: min(40px, (100cqw - 7.5rem - var(--aisles) * (var(--aisle) + var(--gap))) / var(--across) - var(--gap)); }
        }
        @container ferry (min-width: 50rem) {
            .dk .ferry[data-wide] .ferry-stage { --seat: clamp(28px, (100cqw - 21rem) / var(--rows-max) - var(--gap), 46px); }
            .ferry[data-wide] .dk-grid { grid-template-columns: 30px repeat(var(--rows), var(--seat)) var(--grip); grid-template-rows: var(--grip) var(--tracks) var(--grip); padding: 10px 2px 10px 12px; }
            .ferry[data-wide] .dk-grid > * { grid-column: calc(var(--rows) + 2 - var(--r)); grid-row: calc(var(--c) + 1); }
            .ferry[data-wide] .dk-grid > .dk-add { grid-row: 2 / -2; }
            .ferry[data-wide] .dk-grid > .ferry-room { grid-column: calc(var(--rows) + 1 - var(--bottom)) / calc(var(--rows) + 2 - var(--top)); grid-row: calc(var(--left) + 2) / calc(var(--right) + 3); }
            .ferry[data-wide] .dk-cell[data-state=fixture] { border-width: 1.5px; border-radius: 9px; }
            .ferry[data-wide] .dk-add span { writing-mode: vertical-rl; rotate: 180deg; }
            .ferry[data-wide] .dk-cell[data-state=floor] { border-width: 1.5px; border-radius: 9px; }
            .ferry[data-wide] .dk-grip[data-col] svg { rotate: 90deg; }
        }
        @media (max-width: 639px) {
            .dk-tabs { grid-template-columns: 1fr 1fr; }
            .dk-tools { display: grid; grid-template-columns: 1fr 1fr; }
            .dk-tool:first-child, .dk-tool:has(.dk-brush), .dk-tool-end { grid-column: 1 / -1; }
            .dk-tool :is(.dk-step, .dk-preset), .dk-tool-end .btn { flex: 1; }
            .dk-tool .dk-step { display: flex; justify-content: space-between; }
            .dk-tool-end { margin-left: 0; }
        }
    </style>

    <script>
        window.deckDesigner = (seed) => ({
            ...seed,
            at: 0,        // the deck in front
            dir: '',
            tool: '',     // a seat letter, '_' for floor, a fixture, or 'room'
            ink: 'a',     // the class drawn last
            room: null,   // the room in hand, on the deck in front
            corner: null, // first corner of a room drawn from the keyboard
            pen: null,    // the stroke being drawn
            past: [],     // snapshots for Undo
            next: [],     // and for Redo
            width: 0,
            target: '',
            said: '',
            bay: 'V',     // what a click marks on the cargo deck
            spot: { x: 0, y: 0 }, // where the room's popover opens

            init() {
                this.uid = this.decks.length;
                this.ink = this.tool = this.onBoard[0] ? this.letter(this.onBoard[0].type) : '_';
                this.count();

                const ship = this.$root.querySelector('.ferry');
                new ResizeObserver(([entry]) => { if (entry.contentRect.width) this.width = entry.contentRect.width; }).observe(ship);

                // A drawing is a lot to lose to a stray click on the sidebar
                let saving = false;
                window.addEventListener('beforeunload', (event) => { if (this.past.length && ! saving) event.preventDefault(); });

                this.$root.closest('form')?.addEventListener('submit', (event) => {
                    const empty = this.onBoard.find((k) => ! this.seatsOf(k.key));
                    if (! empty && this.onBoard.length) { saving = true; return; }
                    event.preventDefault();
                    this.said = empty ? `${empty.type} has no seats yet. Draw at least one, or take ${empty.type} off this ferry.` : 'Add a class first, then draw its seats.';
                    if (empty) this.pickTool(this.letter(empty.type), false);
                    this.$nextTick(() => ship.scrollIntoView({ block: 'center' }));
                });
            },

            // Classes. In the rows a class is one letter, by its key
            get onBoard() { return this.classes.filter((k) => k.on); },
            letter(type) { return String.fromCharCode(97 + this.classes.find((k) => k.type === type).key); },
            type(letter) { return this.classes[letter.charCodeAt(0) - 97].type; },
            isSeat(cell) { return /^[a-z]$/.test(cell); },
            tint(letter) { return Math.max(0, this.onBoard.findIndex((k) => k.key === letter.charCodeAt(0) - 97)) % 6; },
            get tally() {
                const tally = {};
                this.decks.forEach((d) => { for (const cell of d.rows.join('')) tally[cell] = (tally[cell] ?? 0) + 1; });
                return tally;
            },
            // Until something is drawn the saved seat count stands, even one longer than the drawing can show
            seatsOf(key) { return this.touched ? this.tally[String.fromCharCode(97 + key)] ?? 0 : this.classes[key].seats ?? 0; },
            get total() { return this.onBoard.reduce((sum, k) => sum + this.seatsOf(k.key), 0); },
            addClass(key) {
                this.keep();
                this.classes[key].on = true;
                this.touched = true;
                this.pickTool(this.letter(this.classes[key].type));
                this.said = `${this.classes[key].type} is on this ferry. Draw its seats on any deck, or put them in a room, and set its fare below.`;
            },
            removeClass(key) {
                const { type } = this.classes[key], cell = this.letter(type);
                this.keep();
                this.classes[key].on = false;
                this.decks.forEach((d) => {
                    d.rows = d.rows.map((row) => row.replaceAll(cell, '_'));
                    d.rooms = d.rooms.filter((room) => room.class !== type);
                });
                this.touched = true;
                this.room = null;
                if (this.ink === cell) this.ink = this.onBoard[0] ? this.letter(this.onBoard[0].type) : 'a';
                if (this.tool === cell) this.tool = this.onBoard[0] ? this.ink : '_';
                this.said = `${type} and its seats are off the ship. Undo brings them back.`;
                this.count();
            },
            pickTool(tool, quiet = true) {
                this.tool = tool;
                if (this.isSeat(tool)) this.ink = tool;
                this.corner = null;
                if (quiet) this.said = '';
            },

            // Decks
            get current() { return this.decks[this.at]; },
            get longest() { return Math.max(1, ...this.decks.map((d) => Math.ceil(d.rows.length * (d.kind ? 1.5 : 1)))); },
            get wide() { return this.width >= 800 && this.longest * 33 + 340 <= this.width; },
            get vehicles() { return this.decks.find((d) => d.kind); },
            get floors() { return this.decks.filter((d) => ! d.kind).length; },
            get spaces() { return this.vehicles ? this.vehicles.rows.join('').replaceAll('X', '').length : 0; },
            get hint() {
                if (this.current.kind) return this.bay === 'X' ? 'Click or drag to block spaces for a pillar or stairs. Again opens them.' : `Click or drag to draw a ${this.bays[this.bay].name.toLowerCase()}; again blocks the space. The drawing is a guide: every open space counts as one.`;
                if (this.tool === 'room') return 'Drag across the deck, seats included, to put walls around them. One click makes a small room. Click a room to change it.';
                return 'Click or drag to draw. Doing it over the same thing takes it out again.';
            },
            seatsOn(d) { return [...d.rows.join('')].filter(this.isSeat).length; },
            summary(d) {
                if (d.kind) return this.spaces === 1 ? '1 vehicle space' : `${this.spaces} vehicle spaces`;
                const parts = this.onBoard.map((k) => [d.rows.join('').split(this.letter(k.type)).length - 1, k.type]).filter(([n]) => n);
                return parts.length ? parts.map(([n, type]) => `${n} ${type}`).join(', ') : 'No seats';
            },
            go(i) {
                i = Math.max(0, Math.min(this.decks.length - 1, i));
                if (i === this.at) return;
                this.dir = i < this.at ? 'up' : 'down';
                this.at = i;
                this.room = this.corner = null;
                this.said = '';
                this.count();
            },
            insert(deck) {
                const to = Math.min(this.at + 1, this.floors);
                this.decks.splice(to, 0, { ...deck, uid: ++this.uid, focus: [0, 0] });
                this.touched = true;
                if (to === this.at) this.count(); else this.go(to);
            },
            addDeck() {
                let n = this.decks.length + 1;
                while (this.decks.some((d) => d.name === `Deck ${n}`)) n++;
                this.keep();
                this.insert({ name: `Deck ${n}`, rows: Array(6).fill(this.onBoard.length ? `${this.ink.repeat(2)}_${this.ink.repeat(2)}` : '_____'), rooms: [] });
            },
            addVehicles() {
                this.keep();
                this.decks.push({ name: 'Cargo Deck', kind: 'vehicles', rows: Array(4).fill('VVV'), rooms: [], uid: ++this.uid, focus: [0, 0] });
                this.loaded = true;
                this.go(this.decks.length - 1);
            },
            berthsOf(d) { return d.rows.flatMap((row, r) => [...row].map((is, c) => ({ r, c, is, key: `${r}.${c}` }))); },
            lanes(by) { const d = this.current; d.focus = [0, 0]; this.draw(d, d.rows.map((row) => (by > 0 ? `${row}V` : row.slice(0, -1)))); },
            berths(by) { const d = this.current; d.focus = [0, 0]; this.draw(d, by > 0 ? [...d.rows, 'V'.repeat(d.rows[0].length)] : d.rows.slice(0, -1)); },
            copyDeck() {
                const { name, rows, rooms } = this.current;
                this.keep();
                this.insert({ name: `${name.slice(0, 35)} copy`, rows: [...rows], rooms: rooms.map((room) => ({ ...room })) });
            },
            removeDeck() {
                const { name, kind } = this.current;
                this.keep();
                this.decks.splice(this.at, 1);
                this.at = Math.min(this.at, this.decks.length - 1);
                this.room = null;
                if (kind) this.loaded = true; else this.touched = true;
                this.said = `${name} is gone. Undo brings it back.`;
                this.count();
            },
            moveDeck(by) {
                this.keep();
                const [deck] = this.decks.splice(this.at, 1);
                this.decks.splice(this.at + by, 0, deck);
                this.at += by;
                this.touched = true;
            },
            nameDeck(input) {
                const name = input.value.trim();
                if (! name || name === this.current.name) { input.value = this.current.name; return; }
                this.keep();
                this.current.name = name;
                this.touched = true;
            },

            // Undo and redo
            snapshot() { return JSON.stringify([this.classes.map((k) => k.on), this.decks, this.touched, this.at, this.loaded]); },
            keep() {
                this.past.push(this.snapshot());
                if (this.past.length > 100) this.past.shift();
                this.next = [];
            },
            undo() { this.travel(this.past, this.next); },
            redo() { this.travel(this.next, this.past); },
            travel(from, to) {
                if (! from.length) return;
                to.push(this.snapshot());
                const [on, decks, touched, at, loaded] = JSON.parse(from.pop());
                on.forEach((is, key) => { this.classes[key].on = is; });
                this.decks = decks;
                this.touched = touched;
                this.loaded = loaded;
                this.at = at;
                this.room = this.corner = null;
                if (this.isSeat(this.tool) && ! this.classes[this.tool.charCodeAt(0) - 97].on) this.tool = this.ink = this.onBoard[0] ? this.letter(this.onBoard[0].type) : '_';
                this.said = '';
                this.count();
            },
            shortcut(event) {
                const key = event.key.toLowerCase();
                if (! (event.ctrlKey || event.metaKey) || ! ['z', 'y'].includes(key) || event.target.matches('input, textarea')) return;
                event.preventDefault();
                key === 'y' || event.shiftKey ? this.redo() : this.undo();
            },
            cancel() {
                const drew = this.pen && ! this.pen.waiting && ! this.pen.room;
                this.pen = this.corner = null;
                if (drew) this.undo();
            },

            // Every change of a floor ends here
            draw(d, rows, rooms = d.rooms) {
                if (rows.join() === d.rows.join() && rooms === d.rooms) return;
                if (! this.pen) this.keep();
                d.rows = rows;
                d.rooms = rooms;
                if (d.kind) this.loaded = true; else this.touched = true;
                this.said = '';
                this.count();
            },
            count() { this.target = String(this.seatsOn(this.current)); },
            roomAt(d, r, c) { return d.rooms.findIndex((room) => r >= room.top && r <= room.bottom && c >= room.left && c <= room.right); },
            // A seat inside a room takes the class of the room
            cell(d, r, c, to) {
                const room = this.isSeat(to) ? d.rooms[this.roomAt(d, r, c)] : null;
                return room ? this.letter(room.class) : to;
            },

            // Which columns hold seats: those with a seat in at least half of the rows in use
            pattern(d) {
                const used = d.rows.filter((row) => [...row].some(this.isSeat));
                if (! used.length) return d.rows[0].length === 5 ? 'SS_SS' : 'S'.repeat(d.rows[0].length);
                return [...d.rows[0]].map((_, c) => (used.filter((row) => this.isSeat(row[c])).length * 2 >= used.length ? 'S' : '_')).join('');
            },
            // Seats on the port side, in the middle, on the starboard side
            blocks() {
                const parts = this.pattern(this.current).split('_').map((part) => part.length);
                return parts.length < 3 ? [parts[0], 0, parts[1] ?? 0] : [parts[0], parts.slice(1, -1).reduce((a, b) => a + b, 0), parts.at(-1)];
            },
            row([port, middle, starboard]) { return (middle ? [port, middle, starboard] : [port, starboard]).map((n) => 'S'.repeat(n)).join('_'); },
            fits(side, by) {
                const blocks = this.blocks();
                blocks[side] += by;
                return blocks[side] >= 0 && blocks[0] + blocks[1] + blocks[2] > 0 && this.row(blocks).length <= this.maxColumns;
            },
            widen(side, by) {
                const blocks = this.blocks();
                blocks[side] += by;
                this.abreast(blocks);
            },
            // Lays the deck out again with the same seats, in the same order from the bow
            abreast(blocks) {
                const d = this.current, row = this.row(blocks), across = row.split('S').length - 1;
                let seats = [...d.rows.join('')].filter(this.isSeat);
                if (! seats.length) seats = Array(across * 6).fill(this.ink);
                const wanted = seats.length, rows = Math.min(this.maxRows, Math.ceil(wanted / across));
                const lost = d.rooms.length || /[A-Z]/.test(d.rows.join(''));
                this.draw(d, Array.from({ length: rows }, () => row.replace(/S/g, () => seats.shift() ?? '_')), []);
                this.room = null;
                if (seats.length) this.said = `${blocks.filter(Boolean).join(' + ')} holds ${rows * across} seats at most, in ${this.maxRows} rows.`;
                else if (lost) this.said = 'The deck is laid out again without its rooms and fixtures. Undo brings them back.';
            },

            addRow() {
                const d = this.current;
                if (d.rows.length < this.maxRows) this.draw(d, [...d.rows, this.pattern(d).replaceAll('S', this.ink)]);
            },
            removeRow() {
                const d = this.current, last = d.rows.length - 2;
                if (last < 0) return;
                this.room = null;
                this.draw(d, d.rows.slice(0, -1), d.rooms.filter((room) => room.top <= last).map((room) => ({ ...room, bottom: Math.min(room.bottom, last) })));
            },
            // Keeps what is drawn: takes seats from the stern, or adds them there and only then fills gaps
            fill() {
                const d = this.current, wanted = parseInt(this.target, 10);
                if (! (wanted > 0)) { this.said = 'Type how many seats this deck should have.'; return; }
                const pattern = this.pattern(d), rows = d.rows.map((row) => [...row]);
                let have = this.seatsOn(d);
                for (let r = rows.length - 1; r >= 0 && have > wanted; r--) {
                    for (let c = pattern.length - 1; c >= 0 && have > wanted; c--) if (this.isSeat(rows[r][c])) { rows[r][c] = '_'; have--; }
                }
                const deepest = Math.max(0, ...d.rooms.map((room) => room.bottom));
                while (rows.length - 1 > deepest && rows.at(-1).every((cell) => cell === '_')) rows.pop();
                const place = (row, r) => { for (let c = 0; c < pattern.length && have < wanted; c++) if (pattern[c] === 'S' && row[c] === '_') { row[c] = this.cell(d, r, c, this.ink); have++; } };
                place(rows.at(-1), rows.length - 1);
                while (have < wanted && rows.length < this.maxRows) { rows.push([...'_'.repeat(pattern.length)]); place(rows.at(-1), rows.length - 1); }
                rows.forEach(place);
                this.draw(d, rows.map((row) => row.join('')));
                this.said = have < wanted ? `This deck is full at ${have} seats. Put more seats abreast to fit ${wanted}.` : '';
                this.count();
            },
            clear() {
                this.room = null;
                this.draw(this.current, this.current.rows.map((row) => '_'.repeat(row.length)), []);
                this.said = 'The deck is empty. Undo brings everything back.';
            },
            wholeRow(d, r) {
                const pattern = this.pattern(d), full = [...d.rows[r]].some(this.isSeat);
                this.draw(d, d.rows.map((row, i) => (i !== r ? row : [...row].map((cell, c) => (full ? (this.isSeat(cell) ? '_' : cell) : cell === '_' && pattern[c] === 'S' ? this.cell(d, r, c, this.ink) : cell)).join(''))));
            },
            wholeColumn(d, c) {
                const full = d.rows.some((row) => this.isSeat(row[c]));
                this.draw(d, d.rows.map((row, r) => row.slice(0, c) + (full ? (this.isSeat(row[c]) ? '_' : row[c]) : row[c] === '_' ? this.cell(d, r, c, this.ink) : row[c]) + row.slice(c + 1)));
            },

            // Rooms
            putRoom(d, [r0, c0], [r1, c1]) {
                const single = r0 === r1 && c0 === c1;
                const wall = single ? this.small(d, r0, c0) : { top: Math.min(r0, r1), bottom: Math.max(r0, r1), left: Math.min(c0, c1), right: Math.max(c0, c1) };
                const here = this.roomAt(d, r0, c0);
                if (single && here > -1) { this.room = here; return; }
                if (! this.onBoard.length) { this.said = 'Add a class first: a room holds the seats of one class.'; return; }
                if (this.meets(d, wall)) {
                    this.said = 'Rooms cannot overlap. Start and end outside the other room.';
                    return;
                }
                // Most rooms hold another class than the deck around them
                const cells = d.rows.slice(wall.top, wall.bottom + 1).map((row) => row.slice(wall.left, wall.right + 1)).join('');
                const around = this.isSeat(this.ink) && cells.includes(this.ink) ? this.onBoard.find((k) => this.letter(k.type) !== this.ink) : null;
                const type = around?.type ?? this.type(this.ink);
                this.draw(d, this.recolour(d, wall, type), [...d.rooms, { name: `${type} room`, class: type, ...wall }]);
                this.room = d.rooms.length - 1;
                this.said = `${type} room is up. Its seats are ${type} now.`;
            },
            meets(d, wall, but = -1) { return d.rooms.some((room, i) => i !== but && room.top <= wall.bottom && room.bottom >= wall.top && room.left <= wall.right && room.right >= wall.left); },
            // One click: two by two around the spot, where most seats are and no other room is
            small(d, r, c) {
                const choices = [];
                for (const top of [r, r - 1]) {
                    for (const left of [c, c - 1]) {
                        const wall = { top, left, bottom: top + 1, right: left + 1 };
                        if (top < 0 || left < 0 || wall.bottom >= d.rows.length || wall.right >= d.rows[0].length || this.meets(d, wall)) continue;
                        choices.push([[...d.rows.slice(top, top + 2).map((row) => row.slice(left, left + 2)).join('')].filter(this.isSeat).length, wall]);
                    }
                }
                return choices.sort((a, b) => b[0] - a[0])[0]?.[1] ?? { top: r, left: c, bottom: r, right: c };
            },
            // Seats that come in take the class of the room, seats left outside the class drawn last
            resizeRoom(d, at, wall) {
                const room = d.rooms[at];
                if (wall.top < 0 || wall.left < 0 || wall.bottom >= d.rows.length || wall.right >= d.rows[0].length || wall.top > wall.bottom || wall.left > wall.right) { this.said = 'The room is as far as it goes.'; return; }
                if (this.meets(d, wall, at)) { this.said = 'Another room is in the way.'; return; }
                const inside = (w, r, c) => r >= w.top && r <= w.bottom && c >= w.left && c <= w.right;
                this.draw(d, d.rows.map((row, r) => [...row].map((cell, c) => (! this.isSeat(cell) ? cell : inside(wall, r, c) ? this.letter(room.class) : inside(room, r, c) ? this.ink : cell)).join('')),
                    d.rooms.map((other, i) => (i === at ? { ...room, ...wall } : other)));
            },
            grow(down, across) {
                const d = this.current, { top, left, bottom, right } = d.rooms[this.room];
                const wall = { top, left, bottom: bottom + down, right: right + across };
                // At the edge it grows the other way
                if (wall.bottom >= d.rows.length) { wall.bottom--; wall.top--; }
                if (wall.right >= d.rows[0].length) { wall.right--; wall.left--; }
                this.resizeRoom(d, this.room, wall);
            },
            // The popover sits under its room, inside the drawing's width
            place() {
                requestAnimationFrame(() => {
                    const ship = this.$root.querySelector('.ferry'), room = ship.querySelector('[data-pos=active] .ferry-room[data-on]'), pop = ship.querySelector('.dk-room');
                    if (! room || ! pop) return;
                    const at = room.getBoundingClientRect(), box = ship.getBoundingClientRect();
                    this.spot = { x: Math.round(Math.max(0, Math.min(box.width - pop.offsetWidth - 8, at.left + at.width / 2 - box.left - pop.offsetWidth / 2))), y: Math.round(at.bottom - box.top + 14) };
                });
            },
            recolour(d, wall, type) {
                const to = this.letter(type);
                return d.rows.map((row, r) => [...row].map((cell, c) => (this.isSeat(cell) && r >= wall.top && r <= wall.bottom && c >= wall.left && c <= wall.right ? to : cell)).join(''));
            },
            classRoom(type) {
                const d = this.current, room = d.rooms[this.room];
                if (room.class === type) return;
                const name = room.name === `${room.class} room` ? `${type} room` : room.name;
                this.draw(d, this.recolour(d, room, type), d.rooms.map((other, i) => (i === this.room ? { ...room, class: type, name } : other)));
            },
            nameRoom(input) {
                const d = this.current, name = input.value.trim(), at = this.room;
                if (! name || name === d.rooms[at].name) { input.value = d.rooms[at].name; return; }
                this.draw(d, d.rows, d.rooms.map((room, i) => (i === at ? { ...room, name } : room)));
            },
            removeRoom() {
                const d = this.current, at = this.room;
                this.room = null;
                this.draw(d, d.rows, d.rooms.filter((_, i) => i !== at));
            },
            // One step, with everything in it; what stood in the way moves to the other side
            moveRoom(down, across) {
                const d = this.current, room = d.rooms[this.room];
                const to = { ...room, top: room.top + down, bottom: room.bottom + down, left: room.left + across, right: room.right + across };
                const blocked = d.rooms.some((other, i) => i !== this.room && other.top <= to.bottom && other.bottom >= to.top && other.left <= to.right && other.right >= to.left);
                if (to.top < 0 || to.left < 0 || to.bottom >= d.rows.length || to.right >= d.rows[0].length || blocked) {
                    this.said = blocked ? 'Another room is in the way.' : 'The room is at the edge of the deck.';
                    return;
                }
                const rows = d.rows.map((row) => [...row]);
                for (let r = to.top; r <= to.bottom; r++) for (let c = to.left; c <= to.right; c++) rows[r][c] = d.rows[r - down][c - across];
                const height = room.bottom - room.top + 1, breadth = room.right - room.left + 1;
                for (let r = room.top; r <= room.bottom; r++) {
                    for (let c = room.left; c <= room.right; c++) {
                        if (r < to.top || r > to.bottom || c < to.left || c > to.right) rows[r][c] = d.rows[r + down * height][c + across * breadth];
                    }
                }
                this.draw(d, rows.map((row) => row.join('')), d.rooms.map((other, i) => (i === this.room ? to : other)));
            },

            put(d, cells, to) {
                const rows = d.rows.map((row) => [...row]);
                cells.forEach(([r, c]) => { if (rows[r]?.[c]) rows[r][c] = this.cell(d, r, c, to); });
                this.draw(d, rows.map((row) => row.join('')));
            },
            // Drawing the same thing again takes it out
            turn(d, r, c) {
                if (d.kind) return d.rows[r][c] !== this.bay ? this.bay : this.bay === 'X' ? 'V' : 'X';
                return d.rows[r][c] === this.cell(d, r, c, this.tool) ? '_' : this.tool;
            },

            // Mouse and pen draw at once. A finger may be starting to scroll, so it draws when it lifts or crosses to another cell
            press(event, d) {
                const name = event.target.closest('.ferry-room b');
                if (name) { this.room = Number(name.dataset.room); return; }
                const handle = event.target.closest('.dk-handle');
                if (handle) {
                    const room = d.rooms[this.room], [v, h] = handle.dataset.corner.split(' ');
                    this.pen = { d, room: true, resize: this.room, from: [room[v === 'top' ? 'bottom' : 'top'], room[h === 'left' ? 'right' : 'left']], last: [room[v], room[h]] };
                    event.preventDefault();
                    return;
                }
                const cell = event.target.closest('.dk-cell');
                if (! cell || event.button) return;
                this.room = null;
                const spot = [Number(cell.dataset.r), Number(cell.dataset.c)];
                d.focus = spot;
                this.corner = null;
                if (this.tool === 'room' && ! d.kind) { this.pen = { d, room: true, from: spot, last: spot }; return; }
                const pen = { d, to: this.turn(d, ...spot), last: spot, waiting: event.pointerType === 'touch' };
                if (! pen.waiting) this.keep();
                this.pen = pen;
                if (! pen.waiting) this.put(d, [spot], pen.to);
            },
            drag(event) {
                const pen = this.pen;
                if (! pen) return;
                const cell = document.elementFromPoint(event.clientX, event.clientY)?.closest('.dk-cell');
                if (! cell || ! cell.closest('[data-pos=active]')) return;
                const [r0, c0] = pen.last, r1 = Number(cell.dataset.r), c1 = Number(cell.dataset.c);
                const steps = Math.max(Math.abs(r1 - r0), Math.abs(c1 - c0));
                if (! steps) return;
                pen.d.focus = [r1, c1];
                pen.last = [r1, c1];
                if (pen.room) return;
                if (pen.waiting) this.keep();
                pen.waiting = false;
                // Every cell on the way, so a quick stroke leaves no gaps
                this.put(pen.d, Array.from({ length: steps + 1 }, (_, i) => [Math.round(r0 + (r1 - r0) * i / steps), Math.round(c0 + (c1 - c0) * i / steps)]), pen.to);
            },
            release() {
                const pen = this.pen;
                if (! pen) return;
                this.pen = null;
                if (pen.room && pen.resize !== undefined) {
                    const [[r0, c0], [r1, c1]] = [pen.from, pen.last];
                    this.resizeRoom(pen.d, pen.resize, { top: Math.min(r0, r1), bottom: Math.max(r0, r1), left: Math.min(c0, c1), right: Math.max(c0, c1) });
                } else if (pen.room) this.putRoom(pen.d, pen.from, pen.last);
                else if (pen.waiting) this.put(pen.d, [pen.last], pen.to);
            },
            // Keyboard and assistive technology click without a pointer (detail 0); the pointer has drawn already
            tap(event, d) {
                const { r, c, row, col, add } = event.target.closest('button')?.dataset ?? {};
                if (row !== undefined) this.wholeRow(d, Number(row));
                else if (col !== undefined) this.wholeColumn(d, Number(col));
                else if (add !== undefined) this.addRow();
                else if (r !== undefined && ! event.detail) {
                    const spot = d.focus = [Number(r), Number(c)];
                    if (this.tool !== 'room' || d.kind) this.put(d, [spot], this.turn(d, ...spot));
                    else if (this.corner || this.roomAt(d, ...spot) > -1) { this.putRoom(d, this.corner ?? spot, spot); this.corner = null; }
                    else { this.corner = spot; this.said = 'First corner set. Move to the opposite corner and press Space. Escape cancels.'; }
                }
            },
            key(event, d, grid) {
                const cell = event.target.closest('.dk-cell');
                if (! cell || event.ctrlKey || event.metaKey || event.altKey) return;
                let r = Number(cell.dataset.r), c = Number(cell.dataset.c);
                // Lengthwise, the bow is on the right
                const step = (this.wide
                    ? { ArrowLeft: [1, 0], ArrowRight: [-1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }
                    : { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] })[event.key];
                if (step) {
                    const same = d.kind || this.isSeat(d.rows[r][c]) ? d.rows[r][c] : '_';
                    r = Math.max(0, Math.min(d.rows.length - 1, r + step[0]));
                    c = Math.max(0, Math.min(d.rows[0].length - 1, c + step[1]));
                    if (event.shiftKey) this.put(d, [[r, c]], same);
                } else if (event.key === 'Home') r = 0;
                else if (event.key === 'End') r = d.rows.length - 1;
                else if (! d.kind && event.key.toLowerCase() === 'r') this.wholeRow(d, r);
                else if (! d.kind && event.key.toLowerCase() === 'c') this.wholeColumn(d, c);
                else return;
                event.preventDefault();
                d.focus = [r, c];
                this.$nextTick(() => grid.querySelector(`[data-r="${r}"][data-c="${c}"]`)?.focus());
            },

            // What is posted: only the classes on board, lettered in order
            get json() {
                const letters = Object.fromEntries(this.onBoard.map((k, i) => [this.letter(k.type), String.fromCharCode(97 + i)]));
                return JSON.stringify({
                    classes: this.onBoard.map((k) => k.type),
                    decks: this.decks.filter((d) => ! d.kind).map(({ name, rows, rooms }) => ({ name, rows: rows.map((row) => row.replace(/[a-z]/g, (cell) => letters[cell] ?? '_')), rooms })),
                });
            },

            // Draws a deck. By hand rather than with x-for: up to 400 cells, and only what changed is touched
            paint(grid, d, i) {
                const rows = d.rows.length, columns = d.rows[0].length, before = grid.plan ?? null;
                const [fr, fc] = [Math.min(d.focus[0], rows - 1), Math.min(d.focus[1], columns - 1)];
                const svg = (path) => `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="${path}"/></svg>`;
                const button = (className, data, r, c, label) => {
                    const el = document.createElement('button');
                    el.type = 'button';
                    el.className = className;
                    el.tabIndex = -1;
                    el.style.cssText = `--r: ${r}; --c: ${c}`;
                    Object.assign(el.dataset, data);
                    if (label) { el.title = label; el.setAttribute('aria-label', label); }
                    return el;
                };

                if (! before || before.length !== rows || before[0].length !== columns) {
                    const focused = grid.contains(document.activeElement);
                    const parts = [];
                    for (let c = 0; c < columns; c++) {
                        const grip = button('dk-grip', { col: c }, 0, c + 1, `Column ${c + 1}: aisle or seats`);
                        grip.innerHTML = svg('m19.5 8.25-7.5 7.5-7.5-7.5');
                        parts.push(grip);
                    }
                    for (let r = 0; r < rows; r++) {
                        const grip = button('dk-grip', { row: r }, r + 1, 0, `Row ${r + 1}: empty or fill`);
                        grip.textContent = r + 1;
                        parts.push(grip);
                        for (let c = 0; c < columns; c++) parts.push(button('ferry-seat dk-cell', { r, c }, r + 1, c + 1));
                    }
                    const add = button('dk-add', { add: '' }, rows + 1, 1, 'Add a row at the stern');
                    add.innerHTML = '<span>Add row</span>';
                    add.tabIndex = 0;
                    parts.push(add);
                    grid.replaceChildren(...parts);
                    if (focused) this.$nextTick(() => grid.querySelector('.dk-cell[tabindex="0"]')?.focus());
                }

                // Seats are numbered per class from the top deck down, the way a sailing numbers them: E1, E2...
                const numbers = {};
                this.decks.slice(0, i).forEach((above) => { for (const cell of above.rows.join('')) numbers[cell] = (numbers[cell] ?? 0) + 1; });
                const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

                grid.querySelectorAll('.dk-cell').forEach((el) => {
                    const r = Number(el.dataset.r), c = Number(el.dataset.c), cell = d.rows[r][c], seat = this.isSeat(cell);
                    if (seat) numbers[cell] = (numbers[cell] ?? 0) + 1;
                    const type = seat ? this.type(cell) : '';
                    const look = seat ? `${type}|${type[0]}${numbers[cell]}|${this.tint(cell)}` : cell;
                    if (el.look !== look) {
                        const place = `Row ${r + 1}, place ${c + 1}`;
                        el.look = look;
                        if (seat) {
                            el.textContent = type[0] + numbers[cell];
                            el.dataset.state = 'available';
                            el.dataset.tint = this.tint(cell);
                            el.setAttribute('aria-label', `${place}, ${type} seat ${el.textContent}`);
                        } else {
                            el.innerHTML = this.icons[cell] ? svg(this.icons[cell]) : '';
                            el.dataset.state = cell === '_' ? 'floor' : 'fixture';
                            delete el.dataset.tint;
                            el.setAttribute('aria-label', `${place}, ${this.fixtures[cell] ?? 'floor'}`);
                        }
                    }
                    if (cell !== '_' && before && before[r]?.[c] !== cell && ! calm) {
                        el.animate([{ transform: 'scale(.4)', opacity: 0 }, { transform: 'scale(1.12)', opacity: 1, offset: .7 }, { transform: 'none' }], { duration: 190, delay: this.pen ? 0 : Math.min(r * 14, 260), easing: 'ease-out', fill: 'backwards' });
                    }
                    el.tabIndex = r === fr && c === fc ? 0 : -1;
                });
                grid.querySelector('.dk-add').disabled = rows >= this.maxRows;
                grid.plan = [...d.rows];

                // Rooms, and the one being dragged
                grid.querySelectorAll('.ferry-room, .ferry-door').forEach((el) => el.remove());
                const walls = (wall) => {
                    const el = document.createElement('span');
                    el.className = 'ferry-room';
                    el.style.cssText = `--top: ${wall.top}; --bottom: ${wall.bottom}; --left: ${wall.left}; --right: ${wall.right}`;
                    grid.append(el);
                    return el;
                };
                grid.toggleAttribute('data-busy', !! this.pen);
                d.rooms.forEach((room, n) => {
                    if (this.pen?.resize === n && this.pen.d.uid === d.uid) return;
                    const el = walls(room), name = document.createElement('b'), door = document.createElement('span');
                    name.textContent = room.name;
                    name.dataset.room = n;
                    el.append(name);
                    if (this.at === i && this.room === n && ! this.pen) {
                        el.dataset.on = '';
                        // Lengthwise the bow is right: a room's top is its right edge, its left the upper one
                        for (const [v, y] of [['top', 0], ['bottom', 100]]) {
                            for (const [h, x] of [['left', 0], ['right', 100]]) {
                                const handle = document.createElement('i');
                                handle.className = 'dk-handle';
                                handle.dataset.corner = `${v} ${h}`;
                                handle.style.cssText = this.wide ? `left: ${100 - y}%; top: ${x}%` : `left: ${x}%; top: ${y}%`;
                                el.append(handle);
                            }
                        }
                        this.place();
                    }
                    // Same rule as x-ferry-decks: to the stern, or to the bow when the room ends at the stern
                    const side = room.bottom === rows - 1 && room.top > 0 ? 'top' : 'bottom';
                    let c = room.left;
                    while (c <= room.right && this.isSeat(d.rows[room[side]][c])) c++;
                    door.className = 'ferry-door';
                    door.dataset.wall = side;
                    door.style.cssText = `--r: ${room[side] + 1}; --c: ${(c > room.right ? room.left : c) + 1}`;
                    grid.append(door);
                });
                const from = this.pen?.room && this.pen.d.uid === d.uid ? this.pen.from : this.at === i ? this.corner : null;
                if (from) {
                    const to = this.pen?.room ? this.pen.last : d.focus;
                    walls({ top: Math.min(from[0], to[0]), bottom: Math.max(from[0], to[0]), left: Math.min(from[1], to[1]), right: Math.max(from[1], to[1]) }).dataset.new = '';
                }

                // Columns with nothing in them narrow to an aisle, but not under a moving pointer
                if (! this.pen || ! before) {
                    const aisle = [...d.rows[0]].map((_, c) => d.rows.every((row) => row[c] === '_'));
                    const empty = aisle.every(Boolean);
                    grid.style.setProperty('--rows', rows);
                    grid.style.setProperty('--aisles', empty ? 0 : aisle.filter(Boolean).length);
                    grid.style.setProperty('--across', empty ? columns : columns - aisle.filter(Boolean).length);
                    grid.style.setProperty('--tracks', aisle.map((is) => (is && ! empty ? 'var(--aisle)' : 'var(--seat)')).join(' '));
                }
            },
        });
    </script>
@endonce
