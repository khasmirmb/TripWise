{{-- The add and edit form of a port, a page of its own. Expects $port (null adds one), $cities and $others (every other
     port with its route from here), from App\Livewire\PortsTable. The preview and the drawing follow what is typed. --}}
@php
    use App\Models\Ports;

    $ready = Ports::ready();
    $picture = $port?->picture();
    $field = 'input w-full';
    $label = 'mb-1.5 block text-sm font-semibold';
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $closed = (string) old('is_active', $port?->isClosed() ? '0' : '1') === '0';
@endphp
<div wire:key="port-form-{{ $port?->id ?? 0 }}" class="space-y-6" x-init="window.scrollTo(0, 0)"
    x-data="{
        busy: false,
        name: @js((string) old('name', $port?->name)),
        city: @js((string) old('location', $port?->location)),
        open: @js($closed ? '0' : '1'),
        address: @js((string) old('address', $port?->address)),
        phone: @js((string) old('phone', $port?->phone)),
        hours: @js((string) old('opening_hours', $port?->opening_hours)),
        checkin: @js((string) old('checkin_minutes', $port?->checkin_minutes)),
        notes: @js((string) old('notes', $port?->notes)),
        map: @js((string) old('map_url', $port?->map_url)),
        saved: @js($picture[0] ?? ''),
        photo: @js($picture[0] ?? ''),
        ports: @js($others),
        total(p) { return Number(p.hours || 0) * 60 + Number(p.minutes || 0) },
        time(p) { const m = this.total(p); return m ? [Math.floor(m / 60) ? Math.floor(m / 60) + ' h' : '', m % 60 ? m % 60 + ' min' : ''].filter(Boolean).join(' ') : 'Set the crossing time' },
        find: '',
        matches(p) { return (p.place + ' ' + p.city).toLowerCase().includes(this.find.trim().toLowerCase()) },
        get on() { return this.ports.filter((p) => p.on) },
        y(p) { return p.on ? (this.on.indexOf(p) + .5) / this.on.length * 100 : 50 },
        get place() { return this.name.replace(/\s*Port\s*$/, '').trim() || this.name || 'This port' },
        get where() { return this.city },
    }">

    <button type="button" wire:click="close" class="inline-flex min-h-11 items-center gap-2 rounded-lg font-semibold hover:underline {{ $focus }}">
        @include('livewire.fleet.icon', ['name' => 'back'])
        All ports
    </button>

    <x-bo.page :title="$port ? 'Edit ' . $port->name : 'Add a port'" lede="Say where it is, where ferries go from here, and what passengers need to know." />

    @if ($errors->any())
        <p role="alert" class="rounded-2xl border-2 border-error p-4 font-semibold">
            Nothing was saved yet. {{ $errors->first() }}
        </p>
    @endif

    <form action="{{ $port ? route('admin.port.editport') : route('admin.port.addport') }}" method="POST" enctype="multipart/form-data"
        class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)] xl:gap-8" @submit="busy = true">
        @csrf
        @if ($port)
            <input type="hidden" name="id" value="{{ $port->id }}">
        @endif

        <div class="min-w-0 space-y-6">
            <x-bo.panel title="The port">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="port-name" class="{{ $label }}">Name</label>
                        <input id="port-name" type="text" name="name" x-model="name" value="{{ old('name', $port?->name) }}" required maxlength="255" placeholder="Bongao Port"
                            @class([$field, 'input-error' => $errors->has('name')]) @error('name') aria-invalid="true" @enderror aria-describedby="port-name-hint">
                        <p id="port-name-hint" class="mt-1.5 text-sm {{ $errors->has('name') ? 'text-error' : 'text-base-content/70' }}">
                            {{ $errors->first('name') ?: ($port ? 'A new name is also changed on every schedule of this port.' : 'As passengers should see it when they search for a trip.') }}
                        </p>
                    </div>

                    <x-bo.select name="location" label="City or town" :options="$cities" :value="$port?->location" placeholder="Choose a city or town" add required x-model="city"
                        hint="Type a city or a province. A place that is not in the list can be added." />

                    @if ($ready)
                        <div class="sm:col-span-2">
                            <x-bo.segmented name="is_active" label="New sailings" :value="$closed ? '0' : '1'" x-model="open"
                                :options="['1' => ['label' => 'Open', 'hint' => 'Can be put on the timetable'], '0' => ['label' => 'Closed', 'hint' => 'Sailings already planned stay']]" />
                        </div>
                    @endif
                </div>
            </x-bo.panel>

            @if ($ready)
                <x-bo.panel title="Routes from here" hint="Choose a port to draw a route to it. Then say how long the crossing takes.">
                    {{-- Keeps "routes" in the form when every one of them has been removed --}}
                    <input type="hidden" name="routes" value="">

                    @error('routes')
                        <p role="alert" class="mb-4 rounded-2xl border-2 border-error p-4 font-semibold">{{ $message }}</p>
                    @enderror

                    @if ($others->isEmpty())
                        <p class="text-base-content/70">This is the first port. Add another one, then connect the two.</p>
                    @else
                        <div class="flex" x-show="on.length" @unless ($others->contains('on', true)) style="display: none" @endunless>
                            <div class="relative w-32 shrink-0 sm:w-56">
                                <svg class="absolute inset-0 size-full" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                                    @foreach ($others as $i => $other)
                                        <line x1="0" y1="50" x2="100" y2="50" :y2="y(ports[{{ $i }}])" vector-effect="non-scaling-stroke" stroke="currentColor" stroke-width="3" stroke-linecap="round"
                                            class="text-primary" :opacity="ports[{{ $i }}].on ? 1 : 0" :stroke-dasharray="ports[{{ $i }}].open ? 'none' : '1 8'" />
                                    @endforeach
                                </svg>
                                <span class="absolute left-0 top-1/2 max-w-[6.75rem] -translate-y-1/2 break-words rounded-xl bg-base-content px-2.5 py-2 font-display text-sm font-extrabold leading-tight text-base-100 sm:max-w-40 sm:px-3 sm:text-lg" x-text="place">{{ $port ? Ports::place($port->name) : 'This port' }}</span>
                            </div>

                            <ul class="min-w-0 flex-1">
                                @foreach ($others as $i => $other)
                                    <li class="flex h-16 items-center" x-show="ports[{{ $i }}].on" @unless ($other['on']) style="display: none" @endunless>
                                        <a href="#route-{{ $other['id'] }}" class="flex min-h-12 w-full items-center gap-3 rounded-xl border-2 border-base-content bg-base-100 px-3 hover:bg-base-200 {{ $focus }}">
                                            <span class="size-3.5 shrink-0 rounded-full border-2 border-base-content" :class="ports[{{ $i }}].open && 'bg-base-content'"></span>
                                            <span class="min-w-0">
                                                <span class="block truncate font-semibold leading-tight">{{ $other['place'] }}</span>
                                                <span class="block truncate text-sm text-base-content/70" x-text="ports[{{ $i }}].open ? time(ports[{{ $i }}]) + (ports[{{ $i }}].both ? ', both ways' : '') : 'Switched off'"></span>
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <p class="text-base-content/70" x-show="! on.length" @if ($others->contains('on', true)) style="display: none" @endif>
                            No routes yet, so no new sailing can leave from here.
                        </p>

                        <div class="mt-6" x-show="on.length < ports.length" role="group" aria-label="Add a destination">
                            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
                                <h3 class="font-semibold">Add a destination</h3>
                                @if ($others->count() > 10)
                                    <label class="input flex w-full items-center gap-2 sm:w-64">
                                        @include('livewire.fleet.icon', ['name' => 'search', 'class' => 'size-5 text-base-content/50'])
                                        <span class="sr-only">Find a port or city</span>
                                        <input type="search" class="min-w-0 grow" placeholder="Find a port or city" x-model="find" @keydown.enter.prevent>
                                    </label>
                                @endif
                            </div>
                            {{-- The inner margin leaves room for the focus ring where the list scrolls --}}
                            <div class="-mx-1 mt-2 flex max-h-56 flex-wrap gap-2 overflow-y-auto p-1">
                                @foreach ($others as $i => $other)
                                    <button type="button" x-show="! ports[{{ $i }}].on && matches(ports[{{ $i }}])" @if ($other['on']) style="display: none" @endif
                                        @click="ports[{{ $i }}].on = true; $nextTick(() => document.getElementById('route-{{ $other['id'] }}').querySelector('input[type=number]').focus())"
                                        class="inline-flex min-h-11 items-center gap-2 rounded-xl border-2 border-base-300 bg-base-100 px-3 font-semibold transition duration-150 ease-out hover:border-base-content active:scale-95 {{ $focus }}">
                                        @include('livewire.fleet.icon', ['name' => 'plus', 'class' => 'size-4'])
                                        {{ $other['place'] }}
                                        @if ($other['closed'])<span class="text-sm font-normal text-base-content/70">Closed</span>@endif
                                    </button>
                                @endforeach
                            </div>
                            <p class="mt-2 text-base-content/70" x-show="! ports.some((p) => ! p.on && matches(p))" style="display: none">No other port matches.</p>
                        </div>

                        <ul class="mt-6">
                            @foreach ($others as $i => $other)
                                @php $row = "ports[$i]"; $post = "routes[{$other['id']}]"; $key = "routes.{$other['id']}"; @endphp
                                <li id="route-{{ $other['id'] }}" class="scroll-mt-20 border-t border-base-300 py-5" x-show="{{ $row }}.on" @unless ($other['on']) style="display: none" @endunless>
                                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                        <h3 class="font-display text-xl font-extrabold tracking-tight">To {{ $other['place'] }}</h3>
                                        @if ($other['upcoming'])
                                            <p class="text-sm text-base-content/70">{{ $other['upcoming'] }} {{ Str::plural('sailing', $other['upcoming']) }} coming up. Switch it off instead of removing it.</p>
                                        @else
                                            <button type="button" class="btn btn-outline btn-error" @click="{{ $row }}.on = false">Remove<span class="sr-only"> the route to {{ $other['place'] }}</span></button>
                                        @endif
                                    </div>
                                    <div class="mt-3 grid grid-cols-2 gap-x-4 gap-y-4 max-sm:[&>label]:col-span-2 sm:gap-x-6 2xl:grid-cols-4">
                                        <x-bo.number :name="$post . '[hours]'" label="Hours" :value="$other['hours']" :min="0" :max="99" required
                                            x-model="{{ $row }}.hours" x-bind:disabled="! {{ $row }}.on" />
                                        <x-bo.number :name="$post . '[minutes]'" label="Minutes" :value="$other['minutes']" :min="0" :max="59" required
                                            x-model="{{ $row }}.minutes" x-bind:disabled="! {{ $row }}.on" />
                                        <label class="flex min-h-11 cursor-pointer items-center gap-3">
                                            <input type="checkbox" name="{{ $post }}[both]" value="1" class="toggle toggle-primary" x-model="{{ $row }}.both" :disabled="! {{ $row }}.on" @checked($other['both'])>
                                            <span class="leading-tight"><span class="block font-semibold">Both ways</span><span class="block text-sm text-base-content/70">Saves the way back too</span></span>
                                        </label>
                                        <label class="flex min-h-11 cursor-pointer items-center gap-3">
                                            <input type="checkbox" name="{{ $post }}[open]" value="1" class="toggle toggle-primary" x-model="{{ $row }}.open" :disabled="! {{ $row }}.on" @checked($other['open'])>
                                            <span class="leading-tight"><span class="block font-semibold">Takes new sailings</span><span class="block text-sm text-base-content/70">Off keeps the planned ones</span></span>
                                        </label>
                                    </div>
                                    @error($key)
                                        <p class="mt-2 text-sm font-medium text-error">{{ $message }}</p>
                                    @enderror
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-bo.panel>

                @includeWhen(Ports::hasPositions(), 'admin.ports.crud.place')

                <x-bo.panel title="For passengers" hint="All optional. What you leave empty is not shown.">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <x-bo.photo name="photo" label="Photo" hint="JPG or PNG, up to 5 MB" accept=".jpg,.jpeg,.png" :current="$port?->photo ? $picture[0] : null"
                                @change="photo = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : saved" />
                        </div>
                        @foreach ([
                            ['address', 'address', 'Address', 'R.T. Lim Boulevard, Zamboanga City', 255, 'text'],
                            ['phone', 'phone', 'Phone', '(062) 991 0000', 40, 'tel'],
                            ['opening_hours', 'hours', 'Opening hours', 'Every day, 5 AM to 9 PM', 120, 'text'],
                            ['map_url', 'map', 'Link to a map', 'https://maps.app.goo.gl/...', 500, 'url'],
                        ] as [$name, $model, $text, $example, $max, $type])
                            <div>
                                <label for="port-{{ $name }}" class="{{ $label }}">{{ $text }}</label>
                                <input id="port-{{ $name }}" type="{{ $type }}" name="{{ $name }}" x-model="{{ $model }}" value="{{ old($name, $port?->$name) }}" maxlength="{{ $max }}" placeholder="{{ $example }}"
                                    @class([$field, 'input-error' => $errors->has($name)]) @error($name) aria-invalid="true" aria-describedby="port-{{ $name }}-error" @enderror>
                                @error($name)
                                    <p id="port-{{ $name }}-error" class="mt-1.5 text-sm font-medium text-error">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                        <div class="sm:col-span-2">
                            <x-bo.number name="checkin_minutes" label="Check-in opens (minutes before departure)" hint="Leave empty to use the time from Settings." :value="$port?->checkin_minutes" :min="0" :max="600" step="5" x-model="checkin" class="sm:max-w-xs" />
                        </div>
                        <div class="sm:col-span-2">
                            <label for="port-notes" class="{{ $label }}">Notes</label>
                            <textarea id="port-notes" name="notes" x-model="notes" rows="3" maxlength="1000" placeholder="Gate 2, next to the fish market. Terminal fee is paid at the entrance." class="textarea w-full">{{ old('notes', $port?->notes) }}</textarea>
                            @error('notes')
                                <p class="mt-1.5 text-sm font-medium text-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </x-bo.panel>
            @else
                <p class="rounded-2xl border-2 border-base-content p-4 font-semibold">Routes, photo, address and the other details can be filled in as soon as the database update has been run (php artisan migrate).</p>
            @endif
        </div>

        <aside class="min-w-0 space-y-5 xl:sticky xl:top-24" aria-label="Preview">
            <div class="overflow-hidden rounded-3xl border border-base-300 bg-base-100">
                <img :src="photo" x-show="photo" @unless ($picture) style="display: none" @endunless @if ($picture) src="{{ $picture[0] }}" @endif alt="" class="aspect-[16/9] w-full object-cover">
                <div class="p-6">
                    <p class="text-sm text-base-content/70">As passengers see it</p>
                    <p class="mt-1 break-words font-display text-3xl font-extrabold leading-tight tracking-tight" x-text="name || 'Name of the port'">{{ $port?->name ?? 'Name of the port' }}</p>
                    <p class="text-base-content/70" x-text="where || 'City'">{{ $port?->location ?? 'City' }}</p>

                    @if ($ready)
                        <p class="mt-3 font-semibold" x-show="open === '0'" style="display: none">Closed for new sailings</p>

                        <dl class="mt-4 divide-y divide-base-300 border-y border-base-300">
                            @foreach (['address' => 'Address', 'hours' => 'Open', 'phone' => 'Phone'] as $model => $text)
                                <div class="flex justify-between gap-6 py-3" x-show="{{ $model }}" style="display: none">
                                    <dt class="shrink-0 text-base-content/70">{{ $text }}</dt>
                                    <dd class="min-w-0 break-words text-right font-semibold" x-text="{{ $model }}"></dd>
                                </div>
                            @endforeach
                            <div class="flex justify-between gap-6 py-3" x-show="checkin !== '' && checkin !== null" style="display: none">
                                <dt class="shrink-0 text-base-content/70">Check-in opens</dt>
                                <dd class="text-right font-semibold"><span x-text="checkin"></span> minutes before</dd>
                            </div>
                            <div class="py-3">
                                <dt class="text-base-content/70">Ferries to</dt>
                                <dd>
                                    <template x-for="p in ports.filter((p) => p.on && p.open)" :key="p.id">
                                        <span class="flex justify-between gap-6 font-semibold"><span x-text="p.place"></span><span class="tabular-nums" x-text="time(p)"></span></span>
                                    </template>
                                    <span class="font-semibold" x-show="! ports.some((p) => p.on && p.open)">Nowhere yet</span>
                                </dd>
                            </div>
                        </dl>
                        <p class="mt-4 whitespace-pre-line break-words" x-show="notes" x-text="notes" style="display: none"></p>
                        <p class="mt-4 font-semibold underline underline-offset-4" x-show="map" style="display: none">Open the map</p>
                    @endif
                </div>
            </div>

            <div class="flex gap-3">
                <button type="submit" class="btn btn-primary flex-1" :disabled="busy">
                    <span class="loading loading-spinner loading-xs" x-show="busy" style="display: none" aria-hidden="true"></span>
                    {{ $port ? 'Save port' : 'Add port' }}
                </button>
                <button type="button" class="btn btn-outline" wire:click="close">Cancel</button>
            </div>
        </aside>
    </form>
</div>
