{{-- The sailing at the gate as a departures-board line, and the day's other sailings to switch to.
     Shared by the scanner and the boarding list, which both have choose(id). Needs $sailing, $sailings, $tally, $tracks.
     With $fold the other sailings open from a button, so at the gate the scanner stays in view. --}}
@php
    $place = \App\Livewire\BoardingList::place(...);
    $cancelled = fn ($trip) => in_array($trip->schedule_status, ['Canceled', 'Cancelled']);
    $now = now('Asia/Manila');
    $others = $sailings->contains(fn ($trip) => $trip->id !== $sailing->id);
    $fold ??= false;

    $departs = $sailing->departsAt();
    $total = collect($tally[$sailing->id] ?? [])->sum('total');
    $on = collect($tally[$sailing->id] ?? [])->sum('boarded');
@endphp
<section aria-label="Sailing" @if ($fold) x-data="{ choosing: false }" @endif class="overflow-hidden rounded-3xl border border-base-300 bg-base-100">
    <div class="grid md:grid-cols-[13rem_minmax(0,1fr)] xl:grid-cols-[15rem_minmax(0,1fr)_22rem]">
        <div class="relative h-32 md:h-auto md:min-h-44">
            <img src="{{ asset('ferries/' . ($sailing->ferries->image ?: 'default.png')) }}" alt="" @class(['absolute inset-0 size-full object-cover', 'grayscale' => ! $sailing->isOpen()])>
        </div>

        <div class="flex min-w-0 flex-wrap items-center gap-x-8 gap-y-3 p-5 lg:p-7">
            <p class="whitespace-nowrap font-display text-5xl font-extrabold leading-none tracking-tight tabular-nums lg:text-6xl">{{ $departs->format('g:i') }}<span class="ml-1.5 text-xl font-bold tracking-normal">{{ $departs->format('A') }}</span></p>
            <div class="min-w-0">
                <h2 class="font-display text-2xl font-bold leading-tight lg:text-3xl">{{ $place($sailing->departure_port) }} to {{ $place($sailing->arrival_port) }}</h2>
                <p class="mt-1 text-base-content/70">{{ $sailing->ferries->name }}, trip {{ $sailing->schedule_number }}, {{ $departs->isSameDay($now) ? 'today' : $departs->format('l, F j') }}</p>
                @if ($sailing->isOpen())
                    <x-trip-timeline :sailing="$sailing" compact class="mt-2" />
                @else
                    <p @class(['mt-1 font-semibold', 'text-error' => $cancelled($sailing)])>{{ $cancelled($sailing) ? 'Cancelled' : 'Departed' }}</p>
                @endif
            </div>
            @if ($fold && $others)
                <button type="button" class="btn btn-outline min-h-11 md:ml-auto" @click="choosing = ! choosing" :aria-expanded="choosing" aria-controls="sailing-choices">Change sailing</button>
            @endif
        </div>

        <div class="flex flex-col justify-center border-t border-base-300 p-5 md:col-span-2 lg:p-7 xl:col-span-1 xl:border-l xl:border-t-0">
            @if ($tracks)
                <p class="font-display text-4xl font-extrabold leading-none tabular-nums lg:text-5xl">{{ $on }} <span class="text-xl font-bold text-base-content/70">of {{ $total }} boarded</span></p>
                <div class="mt-4 h-3 overflow-hidden rounded-full bg-base-300" aria-hidden="true">
                    <div class="h-full rounded-full bg-primary transition-[width] duration-300 motion-reduce:transition-none" style="width: {{ $total ? round($on / $total * 100) : 0 }}%"></div>
                </div>
            @else
                <p class="font-display text-4xl font-extrabold leading-none tabular-nums lg:text-5xl">{{ $total }} <span class="text-xl font-bold text-base-content/70">paid {{ Str::plural('passenger', $total) }}</span></p>
            @endif
            <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-base-content/70">
                @foreach ($tally[$sailing->id] ?? [] as $class => $count)
                    <li>{{ $class }} <span class="font-semibold tabular-nums text-base-content">{{ $tracks ? "{$count['boarded']} of {$count['total']}" : $count['total'] }}</span></li>
                @endforeach
            </ul>
        </div>
    </div>

    @if ($others)
        <div id="sailing-choices" @if ($fold) x-show="choosing" x-cloak @endif class="border-t border-base-300 bg-base-200/60 px-5 pb-5 pt-4 lg:px-7">
            <p id="sailing-choice" class="text-sm font-semibold">{{ $sailings->first()->departure_date === $now->toDateString() ? "Today's sailings" : 'Sailings on ' . \Carbon\Carbon::parse($sailings->first()->departure_date)->format('l, F j') }}</p>
            <div role="group" aria-labelledby="sailing-choice" class="relative -mx-1 mt-2 flex gap-3 overflow-x-auto px-1 pb-2 pt-1 [scrollbar-width:thin]">
                @foreach ($sailings as $trip)
                    @php
                        $chosen = $trip->id === $sailing->id;
                        $count = collect($tally[$trip->id] ?? []);
                    @endphp
                    <button type="button" wire:key="sailing-{{ $trip->id }}" wire:click="choose({{ $trip->id }})" @if ($fold) @click="choosing = false" @elseif ($chosen) x-init="$el.parentElement.scrollLeft = $el.offsetLeft - 20" @endif aria-pressed="{{ $chosen ? 'true' : 'false' }}"
                        @class([
                            'min-w-[11.5rem] shrink-0 rounded-2xl border-2 bg-base-100 px-4 py-3 text-left transition duration-150 ease-out active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transition-none',
                            'border-base-content [box-shadow:4px_4px_0_0_oklch(var(--bc))]' => $chosen,
                            'border-base-300 hover:border-base-content/50' => ! $chosen,
                        ])>
                        <span class="block font-display text-xl font-extrabold leading-tight tabular-nums">{{ $trip->departsAt()->format('g:i A') }}</span>
                        <span class="block text-sm font-medium">{{ $place($trip->departure_port) }} to {{ $place($trip->arrival_port) }}</span>
                        <span class="block text-sm text-base-content/70">
                            @if ($cancelled($trip)) Cancelled
                            @elseif (! $trip->isOpen()) Departed
                            @else {{ $tracks ? $count->sum('boarded') . ' of ' . $count->sum('total') . ' boarded' : $count->sum('total') . ' paid' }}
                            @endif
                        </span>
                    </button>
                @endforeach
            </div>
        </div>
    @endif
</section>
