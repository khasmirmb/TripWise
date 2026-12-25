{{-- The page of one vessel. Expects $ferry (with fares and schedules_count), $crossings, $sailings, $seatsLeft
     (all from App\Livewire\FerriesTable). --}}
@php
    use App\Livewire\NextSailings;
    use App\Models\Ports;
    use App\Services\CargoSpace;

    $legs = $crossings[$ferry->id] ?? collect();
    $next = $sailings->first();
    $now = now('Asia/Manila');
    $day = fn ($at) => match (true) {
        $at->isSameDay($now) => 'Today',
        $at->isSameDay($now->copy()->addDay()) => 'Tomorrow',
        default => $at->format('D, M j'),
    };

    $classes = $ferry->fares->sortByDesc('price')->values();

    $heading = 'font-display text-3xl font-extrabold tracking-tight';
    $figure = 'font-display text-3xl font-extrabold leading-tight tabular-nums';
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp
<article aria-labelledby="vessel-name" class="space-y-12">
    <div class="grid gap-8 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] xl:gap-12">
        <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="{{ $ferry->name }}" class="aspect-[16/10] w-full rounded-3xl border border-base-300 object-cover">

        <div class="flex flex-col">
            <h2 id="vessel-name" class="font-display text-4xl font-extrabold leading-none tracking-tight xl:text-5xl">{{ $ferry->name }}</h2>
            @if ($ferry->description)
                <p class="mt-3 whitespace-pre-line text-base-content/70">{{ $ferry->description }}</p>
            @endif

            <dl class="mt-6 grid grid-cols-2 border-t border-base-300">
                <div class="border-b border-r border-base-300 py-4 pr-4">
                    <dt class="text-sm text-base-content/70">Carries</dt>
                    <dd class="{{ $figure }}">{{ $ferry->capacity }} <span class="text-base font-semibold">passengers</span></dd>
                </div>
                <div class="border-b border-base-300 py-4 pl-4">
                    <dt class="text-sm text-base-content/70">Fares from</dt>
                    <dd class="{{ $figure }}">{{ $ferry->fares->isNotEmpty() ? '₱ ' . number_format($ferry->fares->min('price'), 2) : 'Not set' }}</dd>
                </div>
                <div class="col-span-2 border-b border-base-300 py-4">
                    <dt class="text-sm text-base-content/70">Next sailing</dt>
                    <dd class="{{ $figure }}">{{ $next ? $day($next->departsAt()) . ' at ' . $next->departsAt()->format('g:i A') : 'None on the timetable' }}</dd>
                    @if ($next)
                        <dd class="text-sm text-base-content/70">To {{ Ports::place($next->arrival_port) }}</dd>
                    @endif
                </div>
                @foreach (CargoSpace::says($ferry) as $i => [$label, $text])
                    <div class="col-span-2 flex justify-between gap-6 border-b border-base-300 py-3">
                        <dt class="shrink-0 text-base-content/70">{{ $label }}</dt>
                        <dd class="min-w-0 text-right font-semibold">
                            {{ $text }}
                            {{-- What fits goes with the first line, the vehicle deck --}}
                            @if ($i === 0 && $fits = CargoSpace::example($ferry))
                                <span class="block text-sm font-normal text-base-content/70">{{ ucfirst($fits) }}</span>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>

            @php $missing = array_filter([$ferry->image ? null : 'a photo', $classes->isEmpty() ? 'at least one class with its fare' : null]); @endphp
            @if ($missing)
                <p class="mt-6 rounded-2xl border-2 border-base-content p-4 font-semibold">
                    Still needs {{ implode(' and ', $missing) }}.
                    <a href="{{ route('admin.ferry.edit', $ferry) }}" class="link">Add it</a>
                </p>
            @endif

            <div class="mt-auto pt-6">
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('admin.ferry.edit', $ferry) }}" class="btn btn-outline flex-1">
                        @include('livewire.fleet.icon', ['name' => 'pencil'])
                        Edit vessel and fares
                    </a>
                    @unless ($ferry->schedules_count)
                        <button type="button" class="btn btn-outline btn-error"
                            data-action="{{ route('admin.ferry.delete', $ferry) }}"
                            data-title="Delete {{ $ferry->name }}?"
                            data-body="The vessel, its classes and its fares are deleted. This cannot be undone."
                            data-confirm="Delete ferry"
                            onclick="confirmDelete(this)">
                            @include('livewire.fleet.icon', ['name' => 'trash'])
                            Delete
                        </button>
                    @endunless
                </div>
                @if ($ferry->schedules_count)
                    <p class="mt-3 text-sm text-base-content/70">{{ number_format($ferry->schedules_count) }} {{ Str::plural('schedule', $ferry->schedules_count) }}, past or coming, {{ $ferry->schedules_count === 1 ? 'uses' : 'use' }} this vessel, so it cannot be deleted.</p>
                @endif
            </div>
        </div>
    </div>

    <div class="grid gap-12 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <section aria-labelledby="vessel-sailings">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                <h3 id="vessel-sailings" class="{{ $heading }}">How full it is</h3>
                @if ($sailings->isNotEmpty())
                    <p class="text-sm text-base-content/70">{{ $sailings->count() === 1 ? 'The only sailing coming up' : "The next {$sailings->count()} sailings" }}</p>
                @endif
            </div>

            <ul class="mt-5 divide-y divide-base-300 border-y border-base-300">
                @forelse ($sailings as $sailing)
                    @php $departs = $sailing->departsAt(); @endphp
                    <li wire:key="sailing-{{ $sailing->id }}" class="grid grid-cols-[6.5rem_minmax(0,1fr)] items-center gap-x-5 gap-y-3 py-4 sm:grid-cols-[6.5rem_minmax(0,1fr)_minmax(0,1.5fr)_auto]">
                        <p>
                            <span class="block font-display text-xl font-extrabold leading-tight tabular-nums">{{ $departs->format('g:i A') }}</span>
                            <span class="block text-sm text-base-content/70">{{ $day($departs) }}</span>
                        </p>
                        <p class="min-w-0">
                            <span class="block font-semibold">{{ Ports::place($sailing->departure_port) }} to {{ Ports::place($sailing->arrival_port) }}</span>
                            <span class="block text-sm tabular-nums text-base-content/70">{{ $sailing->schedule_number }}</span>
                        </p>
                        <div class="col-span-2 grid grid-cols-2 gap-4 sm:col-span-1">
                            @foreach ($classes as $fare)
                                @php $taken = $fare->seats - $seatsLeft[$sailing->id][$fare->type]; @endphp
                                <div>
                                    <p class="flex flex-wrap justify-between gap-x-2 text-sm">
                                        <span class="font-semibold">{{ $fare->type }}</span>
                                        <span class="tabular-nums text-base-content/70">{{ $taken }} of {{ $fare->seats }}<span class="sr-only"> seats taken</span></span>
                                    </p>
                                    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-base-300" aria-hidden="true">
                                        <div class="h-full rounded-full bg-primary" style="width: {{ $fare->seats ? round($taken / $fare->seats * 100) : 0 }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @can('schedules')
                            <a href="{{ route('admin.schedule.seats', $sailing) }}" class="btn btn-outline col-span-2 sm:col-span-1">Seats<span class="sr-only"> of {{ $sailing->schedule_number }}</span></a>
                        @endcan
                    </li>
                @empty
                    <li class="py-8 text-base-content/70">
                        {{ $ferry->name }} is not on the timetable.
                        @can('sailings')
                            <a href="{{ route('admin.schedule.add') }}" class="link font-semibold text-base-content">Add a sailing</a>
                        @endcan
                    </li>
                @endforelse
            </ul>
        </section>

        <section aria-labelledby="vessel-routes">
            <h3 id="vessel-routes" class="{{ $heading }}">Where it sails</h3>
            <ul class="mt-5 divide-y divide-base-300 border-y border-base-300">
                @forelse ($legs as $leg)
                    @php $minutes = intdiv(strtotime($leg->arrival_time) - strtotime($leg->departure_time), 60); @endphp
                    <li class="group grid grid-cols-2 gap-x-6 py-5">
                        <p>
                            <span class="block font-display text-2xl font-extrabold leading-tight tabular-nums">{{ date('g:i A', strtotime($leg->departure_time)) }}</span>
                            <span class="block text-base-content/70">{{ Ports::place($leg->departure_port) }}</span>
                        </p>
                        <p class="text-right">
                            <span class="block font-display text-2xl font-extrabold leading-tight tabular-nums">{{ date('g:i A', strtotime($leg->arrival_time)) }}</span>
                            <span class="block text-base-content/70">{{ Ports::place($leg->arrival_port) }}</span>
                        </p>
                        <div class="col-span-2 mt-2">
                            {{-- Point at the row and the ferry makes the crossing, as on the public site --}}
                            <div class="relative h-6" aria-hidden="true">
                                <span class="absolute inset-x-1 top-1/2 border-t-2 border-dotted border-base-content/30"></span>
                                <span class="absolute left-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full bg-base-content"></span>
                                <span class="absolute right-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full border-2 border-base-content bg-base-200"></span>
                                <span class="absolute left-4 top-0 bg-base-200 text-primary transition-[left] duration-[1600ms] ease-in-out group-hover:left-[calc(100%-2.5rem)] motion-reduce:transition-none">
                                    @include('livewire.fleet.icon', ['name' => 'ship', 'class' => 'size-6'])
                                </span>
                            </div>
                            {{-- An arrival "before" the departure is the next morning --}}
                            <p class="mt-1 text-center text-sm text-base-content/70">{{ NextSailings::duration($minutes > 0 ? $minutes : $minutes + 1440) }}</p>
                        </div>
                    </li>
                @empty
                    <li class="py-8 text-base-content/70">No route yet. It shows here once the vessel has a sailing.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <section aria-labelledby="vessel-classes">
        <h3 id="vessel-classes" class="{{ $heading }}">Classes and fares</h3>
        <div class="mt-5 grid gap-5 lg:grid-cols-2">
            @forelse ($classes as $fare)
                @php $photos = collect([$fare->fare_image1, $fare->fare_image2, $fare->fare_image3])->filter()->map(fn ($file) => asset('ferries/' . $file))->values(); @endphp
                <div wire:key="fare-{{ $fare->id }}" class="overflow-hidden rounded-3xl border border-base-300 bg-base-100" x-data="{ photo: 0, photos: @js($photos) }">
                    @if ($photos->isNotEmpty())
                        <img src="{{ $photos[0] }}" :src="photos[photo]" alt="{{ $fare->type }} class on {{ $ferry->name }}" class="aspect-[16/9] w-full object-cover" loading="lazy">
                    @endif
                    <div class="p-6">
                        <div class="flex items-end justify-between gap-4">
                            <div>
                                <h4 class="font-display text-3xl font-extrabold tracking-tight">{{ $fare->type }}</h4>
                                <p class="text-base-content/70">{{ $fare->seats }} seats</p>
                            </div>
                            <p class="{{ $figure }}">₱ {{ number_format($fare->price, 2) }}</p>
                        </div>
                        @if ($photos->count() > 1)
                            <div class="mt-5 flex gap-3" role="group" aria-label="{{ $fare->type }} photos">
                                @foreach ($photos as $i => $photo)
                                    <button type="button" @click="photo = {{ $i }}" :aria-pressed="photo === {{ $i }}" aria-label="Photo {{ $i + 1 }} of {{ $fare->type }}"
                                        class="overflow-hidden rounded-xl border-2 transition duration-150 ease-out active:scale-95 {{ $focus }}"
                                        :class="photo === {{ $i }} ? 'border-base-content' : 'border-base-300 hover:border-base-content/50'">
                                        <img src="{{ $photo }}" alt="" class="h-14 w-20 object-cover" loading="lazy">
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <p class="border-y border-base-300 py-8 text-base-content/70 lg:col-span-2">
                    No classes yet. A vessel needs at least one before it can sail.
                    <a href="{{ route('admin.ferry.edit', $ferry) }}" class="link font-semibold text-base-content">Add a class</a>
                </p>
            @endforelse
        </div>
    </section>

    @if ($classes->isNotEmpty())
        <section aria-labelledby="vessel-decks">
            <h3 id="vessel-decks" class="{{ $heading }}">The decks</h3>
            <p class="mt-2 text-base-content/70">One deck per class. Use Deck up and Deck down, the arrow keys, or choose a deck to bring it to the front.</p>
            <div class="mt-5 rounded-3xl border border-base-300 bg-base-100 p-4 sm:p-8">
                @include('accommodation.partials.decks')
            </div>
        </section>
    @endif
</article>
