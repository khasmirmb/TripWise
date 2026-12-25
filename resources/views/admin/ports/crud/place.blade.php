{{-- "Place on the map" of the port form: tap the map, drag the point, type the numbers, or let the city set it.
     Expects $port, $others and $focus from add-port, whose Alpine state it reads (where, name).
     The coastline is public/maps/philippines.json: thousandths of a degree from 116 east and 21.5 north. --}}
@php
    // A degree of longitude is this much narrower than one of latitude at the middle of the country
    $squeeze = 0.976;
    $at = fn ($latitude, $longitude) => [($longitude - 116) * 1000 * $squeeze, (21.5 - $latitude) * 1000];
@endphp
<div x-data="{
        lat: @js((string) old('latitude', $port?->latitude)),
        lng: @js((string) old('longitude', $port?->longitude)),
        towns: @js(App\Support\PortTowns::lookup()),
        // Set by hand, or saved before: choosing another city then leaves it alone
        mine: {{ filled(old('latitude', $port?->latitude)) ? 'true' : 'false' }},
        zoom: 1, cx: 5600, cy: 8750, dragging: false,
        get placed() { return this.lat !== '' && this.lat !== null && this.lng !== '' && this.lng !== null },
        get x() { return (this.lng - 116) * 1000 * {{ $squeeze }} },
        get y() { return (21.5 - this.lat) * 1000 },
        get tall() { return 17800 / this.zoom },
        get town() {
            // As App\Support\PortTowns::find() does it
            for (const words of [this.where, this.name]) {
                const text = words.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
                const known = this.towns[text] ? text : Object.keys(this.towns)
                    .filter((town) => this.towns[town][3] && (' ' + text + ' ').includes(' ' + town + ' ')).sort((a, b) => b.length - a.length)[0];
                if (known) return { name: this.towns[known][2], at: this.towns[known] };
            }
            return null;
        },
        put(lat, lng) {
            this.lat = Math.min(21.5, Math.max(4, lat)).toFixed(6);
            this.lng = Math.min(127.5, Math.max(116, lng)).toFixed(6);
        },
        useTown() { this.put(...this.town.at); this.mine = false; this.look(12) },
        look(zoom) {
            this.zoom = zoom;
            [this.cx, this.cy] = zoom > 1 && this.placed ? [this.x, this.y] : [5600, 8750];
        },
        // Where on the map a pointer is, whatever part of it is shown
        read(event) {
            const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(this.$refs.land.getScreenCTM().inverse());
            this.mine = true;
            this.put(21.5 - point.y / 1000, 116 + point.x / 1000);
        },
        async draw() {
            const map = await (await fetch(@js(asset('maps/philippines.json')))).json();
            this.$refs.land.setAttribute('d', map.rings.map(([x, y, ...steps]) => 'M' + x + ' ' + y + 'l' + steps.join(' ') + 'z').join(''));
        },
    }"
    x-init="draw(); if (placed) look(12); $watch('where', () => { if (mine) return; if (town) useTown(); else { lat = lng = ''; look(1) } })">
<x-bo.panel title="Place on the map" hint="The home page draws every port on a map of the Philippines. A port without a place is left out of it.">
    <div class="relative overflow-hidden rounded-2xl border border-base-300 bg-base-200">
        <svg class="block h-96 w-full cursor-crosshair sm:h-[28rem]" x-effect="$el.setAttribute('viewBox', [cx - tall / 2, cy - tall / 2, tall, tall].join(' '))" viewBox="-3300 -150 17800 17800"
            role="img" aria-label="Map of the Philippines. Tap to place the port, or type the two numbers below." @click="read($event)">
            <path x-ref="land" transform="scale({{ $squeeze }} 1)" fill-rule="evenodd" vector-effect="non-scaling-stroke" stroke-width="1" class="fill-base-100 stroke-base-content/40" />
            @foreach ($others->whereNotNull('latitude') as $other)
                @php [$x, $y] = $at($other['latitude'], $other['longitude']); @endphp
                <circle cx="{{ $x }}" cy="{{ $y }}" :r="tall / 110" r="160" class="fill-base-content/50"><title>{{ $other['place'] }}</title></circle>
            @endforeach
            {{-- The point: a wide clear ring takes the finger, and only it stops the page from scrolling --}}
            <g x-show="placed" style="display: none" class="cursor-grab touch-none active:cursor-grabbing" @click.stop
                @pointerdown.prevent="dragging = true; $el.setPointerCapture($event.pointerId)" @pointermove="if (dragging) read($event)" @pointerup="dragging = false" @pointercancel="dragging = false">
                <circle :cx="x" :cy="y" :r="tall / 18" fill="transparent" />
                <circle :cx="x" :cy="y" :r="tall / 45" stroke-width="3" vector-effect="non-scaling-stroke" class="fill-primary stroke-base-content" />
            </g>
        </svg>
        <div class="absolute right-3 top-3 flex flex-col overflow-hidden rounded-xl border-2 border-base-content bg-base-100">
            <button type="button" class="grid size-11 place-items-center hover:bg-base-200 disabled:opacity-30 {{ $focus }}" @click="look(Math.min(48, zoom * 2))" :disabled="zoom >= 48" aria-label="Closer">
                @include('livewire.fleet.icon', ['name' => 'plus'])
            </button>
            <button type="button" class="grid size-11 place-items-center border-t border-base-300 hover:bg-base-200 disabled:opacity-30 {{ $focus }}" @click="look(Math.max(1, zoom / 2))" :disabled="zoom <= 1" aria-label="Farther">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" d="M4.5 12h15" /></svg>
            </button>
        </div>
    </div>

    <p class="mt-3 font-semibold" role="status" x-text="placed ? (mine ? 'Shown on the home map at this point.' : 'Shown on the home map at the middle of town. Drag the point to the pier.') : 'Not on the home map yet. Tap where the pier is.'">
        {{ filled($port?->latitude) ? 'Shown on the home map at this point.' : 'Not on the home map yet. Tap where the pier is.' }}
    </p>

    <div class="mt-4 grid gap-5 sm:grid-cols-2">
        @foreach (['latitude' => ['lat', 'Latitude (north)', 4, 21.5, '6.902000'], 'longitude' => ['lng', 'Longitude (east)', 116, 127.5, '122.075000']] as $name => [$model, $text, $min, $max, $example])
            <div>
                <label for="port-{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $text }}</label>
                <input id="port-{{ $name }}" type="number" name="{{ $name }}" x-model="{{ $model }}" @input="mine = true" @change="if (placed) look(zoom)" value="{{ old($name, $port?->$name) }}"
                    min="{{ $min }}" max="{{ $max }}" step="0.000001" inputmode="decimal" placeholder="{{ $example }}"
                    @class(['input w-full tabular-nums', 'input-error' => $errors->has($name)]) @error($name) aria-invalid="true" aria-describedby="port-{{ $name }}-error" @enderror>
                @error($name)
                    <p id="port-{{ $name }}-error" class="mt-1.5 text-sm font-medium text-error">{{ $message }}</p>
                @enderror
            </div>
        @endforeach
    </div>

    <div class="mt-4 flex flex-wrap gap-3">
        <button type="button" class="btn btn-outline" x-show="town" style="display: none" @click="useTown()" x-text="'Use the place of ' + town?.name"></button>
        <button type="button" class="btn btn-outline" x-show="placed" style="display: none" @click="lat = ''; lng = ''; mine = true; look(1)">Take it off the map</button>
    </div>
</x-bo.panel>
</div>
