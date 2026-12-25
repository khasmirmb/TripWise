@include('partials.header')

@include('components.navigation')

@livewireStyles

@php
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));
    $departs = $schedule->departsAt();
    $party = $booking->passengers->countBy('accommodation');
    $monthName = fn ($key) => \Carbon\Carbon::createFromFormat('!Y-m', $key)->format('F Y');
    $nothing = $blocked || ($sched_list->isEmpty() && $months->count() < 2);
    $fee = (float) \App\Models\Fee::first()?->rebooking_fee;
    $options = $sched_list->mapWithKeys(fn ($s) => [$s->id => ['day' => $s->departsAt()->format('D, M j, Y'), 'time' => $s->departsAt()->format('g:i A')]]);
    $chosen = $options->has((int) old('schedule')) ? (string) (int) old('schedule') : '';

    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content';
    $go = 'flex items-center justify-center gap-3 rounded-2xl bg-base-content px-5 text-center font-display font-bold text-base-100 shadow-[4px_4px_0_0_oklch(var(--p))] transition-[transform,box-shadow,opacity] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--p))] active:translate-x-1 active:translate-y-1 active:shadow-none disabled:pointer-events-none disabled:opacity-40 disabled:shadow-none motion-reduce:transition-none ' . $focus;
    $link = 'inline-flex min-h-11 items-center rounded font-semibold underline decoration-2 underline-offset-4 hover:decoration-primary ' . $focus;
@endphp

<main class="flex-1 bg-base-200" x-data="{ shown: 12, pick: @js($chosen), sailings: @js($options), get to() { return this.sailings[this.pick] ?? null } }">
    <div class="mx-auto max-w-screen-xl px-4 pb-12 pt-12 lg:py-20">
        <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
            <h1 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">Rebook your trip</h1>
            <a href="{{ route('booking.manage.show') }}" class="{{ $link }}">Back to My booking</a>
        </div>

        @if ($nothing)
        {{-- Nothing to choose: the trip as it stands, and why --}}
        <div class="mt-10 grid gap-10 lg:mt-14 lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-center">
            @include('booking.partials.sailing-ticket', ['sched' => $schedule, 'label' => 'Your sailing', 'id' => 'current-sailing', 'stub' => ['Trip' => $schedule->schedule_number, 'Passengers' => $booking->passengers->count()]])
            <div>
                <h2 class="font-display text-3xl font-extrabold leading-tight tracking-tight">{{ $blocked ? 'This trip cannot be moved' : 'No other sailing to move to' }}</h2>
                <p class="mt-3 text-lg text-base-content/70">{{ $blocked ?: "No other sailing of {$schedule->ferries->name} on this route has room for everyone on your booking right now. New sailings are added regularly, so check again later." }}</p>
                <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-3">
                    <a href="{{ route('booking.manage.show') }}" class="{{ $go }} min-h-14 text-lg">Back to My booking</a>
                    <a href="{{ route('guide.rebooking') }}" class="{{ $link }}">How rebooking works</a>
                </div>
            </div>
        </div>
        @else
        <p class="mt-5 max-w-2xl text-lg text-base-content/70">You can move to any sailing of {{ $schedule->ferries->name }} from {{ $place($schedule->departure_port) }} to {{ $place($schedule->arrival_port) }} with room for {{ $party->map(fn ($count, $class) => "$count $class")->join(', ', ' and ') }}. Your passengers, class{{ $booking->cargoLines()->isNotEmpty() ? ', cargo' : '' }} and fare stay the same.</p>

        {{-- A GET form: the choice travels as ?schedule=, so no CSRF token belongs in it --}}
        <form id="rebook-form" method="GET" action="{{ route('booking.rebook.payment', ['booking' => $booking->id, 'reference' => $booking->reference_number, 'schedule' => $schedule->schedule_number]) }}"
            class="mt-10 grid gap-10 lg:mt-12 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start xl:gap-14">
            <fieldset id="sailings" class="min-w-0 scroll-mt-24">
                <legend class="sr-only">Choose a new sailing</legend>
                @error('schedule') <p role="alert" class="mb-6 rounded-xl border-2 border-error px-4 py-3 font-medium text-error">Choose a sailing to continue.</p> @enderror

                @if ($months->count() > 1)
                <nav x-init="$el.scrollLeft = $el.querySelector('[aria-current]')?.offsetLeft - 16" class="relative -mx-1 mb-6 flex gap-2.5 overflow-x-auto px-1 pb-1.5 pt-1" aria-label="Month">
                    @foreach ($months->keys() as $key)
                    <a href="{{ route('booking.rebook', [$booking->id, $booking->reference_number, $schedule->schedule_number]) }}?month={{ $key }}#sailings" @if ($key === $month) aria-current="true" @endif
                        class="flex min-h-12 shrink-0 items-center rounded-xl border-2 px-4 font-semibold transition duration-150 ease-out active:scale-[.98] motion-reduce:transition-none {{ $key === $month ? 'border-base-content bg-base-content text-base-100' : 'border-base-300 bg-base-100 hover:border-base-content/50' }} {{ $focus }}">{{ $monthName($key) }}</a>
                    @endforeach
                </nav>
                @endif

                <h2 class="font-display text-2xl font-bold tracking-tight">{{ $monthName($month) }}</h2>
                @if ($sched_list->isEmpty())
                <p class="mt-4 rounded-2xl border-2 border-dashed border-base-content/25 p-6 text-lg text-base-content/70">No sailing in {{ $monthName($month) }} has room for everyone on your booking. Try another month.</p>
                @else
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 xl:grid-cols-4">
                    @foreach ($sched_list as $sailing)
                    @php
                        $leaves = $sailing->departsAt();
                        $shift = (int) $departs->copy()->startOfDay()->diffInDays($leaves->copy()->startOfDay(), false);
                    @endphp
                    <label class="block" @if ($loop->index >= 12) x-show="shown > {{ $loop->index }}" x-cloak @endif>
                        <input type="radio" name="schedule" value="{{ $sailing->id }}" x-model="pick" class="peer sr-only" required @checked($chosen === (string) $sailing->id)>
                        {{-- Same raised card with a hard ink edge as the vessel picker --}}
                        <span class="flex h-full cursor-pointer select-none flex-col rounded-2xl border-2 border-base-300 bg-base-100 p-4 transition-[transform,box-shadow,border-color] duration-150 ease-out hover:-translate-y-0.5 hover:border-base-content/50 active:translate-y-0.5 peer-checked:-translate-x-0.5 peer-checked:-translate-y-0.5 peer-checked:border-base-content peer-checked:[box-shadow:5px_5px_0_0_oklch(var(--p))] peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-4 peer-focus-visible:outline-base-content motion-reduce:transform-none motion-reduce:transition-none sm:p-5">
                            <span class="flex items-end justify-between gap-2">
                                <span class="font-display text-5xl font-extrabold leading-[.85] tracking-tight tabular-nums">{{ $leaves->format('j') }}<span class="sr-only"> {{ $leaves->format('F Y') }}</span></span>
                                <span class="font-semibold">{{ $leaves->format('D') }}</span>
                            </span>
                            <span class="mt-4 font-display text-lg font-bold leading-tight tabular-nums">{{ $leaves->format('g:i A') }}</span>
                            <span class="text-sm text-base-content/60">{{ $shift === 0 ? 'Same day' : abs($shift) . ' ' . Str::plural('day', abs($shift)) . ($shift < 0 ? ' earlier' : ' later') }}</span>
                            <span class="mt-3 border-t border-dashed border-base-content/25 pt-3 text-sm">
                                @foreach ($party as $class => $count)
                                @php $free = $seatsLeft[$sailing->id][$class] ?? 0; @endphp
                                <span class="flex justify-between gap-2"><span class="text-base-content/70">{{ $class }}</span> <span class="font-semibold tabular-nums {{ $free <= $count + 4 ? 'text-warning' : '' }}">{{ $free }} left</span></span>
                                @endforeach
                            </span>
                        </span>
                    </label>
                    @endforeach
                </div>
                @if ($sched_list->count() > 12)
                <button type="button" @click="shown += 12" x-show="shown < {{ $sched_list->count() }}"
                    class="mt-6 min-h-12 w-full rounded-2xl border-2 border-base-content/25 px-5 font-semibold transition duration-150 ease-out hover:border-base-content active:scale-[.98] motion-reduce:transition-none {{ $focus }}">Show <span x-text="Math.min(12, {{ $sched_list->count() }} - shown)">{{ min(12, $sched_list->count() - 12) }}</span> more</button>
                @endif
                @endif
            </fieldset>

            {{-- The change slip: the old sailing is struck out as soon as a new one is picked --}}
            <aside class="hidden overflow-hidden rounded-3xl border border-base-300 bg-base-100 [box-shadow:8px_8px_0_0_oklch(var(--b3))] lg:sticky lg:top-24 lg:block" aria-label="Your change">
                <div class="flex h-1.5" aria-hidden="true">
                    @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                    <span class="flex-1" style="background:{{ $stripe }}"></span>
                    @endforeach
                </div>
                <div class="p-7">
                    <p class="text-sm text-base-content/60">Your sailing now</p>
                    <p class="font-display text-xl font-bold leading-tight decoration-2 transition-colors duration-150" :class="to && 'text-base-content/45 line-through'">{{ $departs->format('D, M j, Y') }}<br>{{ $departs->format('g:i A') }}</p>
                    <svg class="my-4 size-6 text-primary transition-transform duration-300 ease-out motion-reduce:transition-none" :class="to && 'translate-y-1'" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 13.5 12 21m0 0-7.5-7.5M12 21V3" /></svg>
                    <p class="text-sm text-base-content/60">New sailing</p>
                    <p class="min-h-14 font-display text-xl font-bold leading-tight" aria-live="polite">
                        <span x-show="! to" class="text-base-content/45">Choose a date</span>
                        <template x-if="to"><span><span x-text="to.day"></span><br><span x-text="to.time"></span></span></template>
                    </p>
                </div>
                <div class="relative border-t-2 border-dashed border-base-300 p-7">
                    <span class="absolute -left-3 -top-3 size-6 rounded-full border border-base-300 bg-base-200" aria-hidden="true"></span>
                    <span class="absolute -right-3 -top-3 size-6 rounded-full border border-base-300 bg-base-200" aria-hidden="true"></span>
                    <p class="flex items-baseline justify-between gap-4"><span class="font-semibold">Rebooking fee</span> <span class="font-display text-3xl font-extrabold tracking-tight tabular-nums">₱ {{ number_format($fee, 2) }}</span></p>
                    <p class="mt-1 text-sm text-base-content/70">Plus the service charge of the method you pay with.</p>
                    <button type="submit" x-bind:disabled="! to" class="{{ $go }} mt-6 min-h-14 w-[calc(100%-4px)] text-lg">Continue to payment</button>
                    <p class="mt-5 text-sm text-base-content/70">After payment you choose seats again and get a new reference number. Until then nothing changes.</p>
                </div>
            </aside>
        </form>
        @endif
    </div>

    @if (! $nothing)
    {{-- Phones and tablets: the choice, the fee and the action stay within reach --}}
    <div class="sticky bottom-0 z-30 border-t border-base-300 bg-base-100 px-4 py-3 lg:hidden">
        <div class="mx-auto flex max-w-2xl items-center gap-4">
            <p class="min-w-0 flex-1">
                <span class="block truncate font-display text-lg font-bold leading-tight" x-text="to ? to.day.replace(/, \d+$/, '') + ', ' + to.time : 'Choose a date'">Choose a date</span>
                <span class="block text-sm text-base-content/70">₱ {{ number_format($fee, 2) }} rebooking fee</span>
            </p>
            <button type="submit" form="rebook-form" x-bind:disabled="! to" class="{{ $go }} mb-1 mr-1 min-h-12 shrink-0">Continue</button>
        </div>
    </div>
    @endif
</main>

@livewireScripts
@include('partials.footer')
