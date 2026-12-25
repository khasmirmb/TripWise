{{-- One booking (one leg of a trip) as a ticket: the sailing, a tear-off stub with where it stands and what to do next, the manifest.
     @include('manage.ticket', ['leg' => $booking, 'label' => 'Departure']); $go, $quiet and $focus are the button styles of manage.blade.php --}}
@php
    $sched = $leg->schedule;
    $ferry = $sched->ferries;
    $departs = $sched->departsAt();
    $arrives = \Carbon\Carbon::parse(($sched->arrival_date ?: $sched->departure_date) . ' ' . $sched->arrival_time, 'Asia/Manila');
    $now = now('Asia/Manila');
    $place = fn ($port) => trim(Str::replaceLast('Port', '', $port));

    $people = $leg->passengers;
    $aboard = \App\Models\Passenger::tracksBoarding() ? $people->whereNotNull('boarded_at') : collect();
    $unseated = $people->whereNull('seat_id')->count();
    $paid = $leg->status === 'Paid';
    $counter = $leg->payment?->payment_method === 'Otc';
    $held = $leg->heldUntil();
    $amount = '₱ ' . number_format((float) $leg->payment?->payment_amount, 2);

    $refund = $leg->payment?->payment_status === \App\Models\Payment::REFUND_DUE;

    $state = match (true) {
        $leg->status === 'Canceled' => 'cancelled',
        $aboard->isNotEmpty() => 'boarded',
        $departs->isPast() => $paid ? 'sailed' : 'missed',
        ! $sched->isOpen() => 'stopped',
        $paid => $unseated ? 'seats' : 'ready',
        $held->isFuture() => $counter ? 'counter' : 'online',
        default => 'lapsed',
    };

    // [stamp, its colour, headline, sentence]
    [$stamp, $tone, $headline, $text] = match ($state) {
        'cancelled' => ['Cancelled', 'text-error border-error', 'This trip is cancelled', $refund ? 'We received your payment but could not give you this trip, so we owe it back to you. Write to us with your reference number.' : ($leg->payment?->payment_date ? 'Its seats went back on sale and the ticket cannot be used. If you did not expect this, write to us.' : 'It was not paid, so its places went back on sale. Book it again if you still want to travel.')],
        'boarded' => ['On board', 'text-success border-success', $aboard->count() === $people->count() ? 'Everyone is on board' : "{$aboard->count()} of {$people->count()} on board", 'Checked in at the gate, so seats and sailing can no longer change.'],
        'sailed' => ['Departed', 'text-base-content/70 border-base-content/50', 'This ferry has left', 'It departed on ' . $departs->format('D, M j \a\t g:i A') . '. The booking can no longer be changed.'],
        'missed' => ['Not paid', 'text-error border-error', 'This ferry has left', 'The booking was not paid before departure, so it cannot be used.'],
        'stopped' => ['Not sailing', 'text-error border-error', 'This sailing will not run', $paid ? 'Your payment is on record. Move to another sailing or write to us.' : 'You have not paid for it. Book another sailing instead.'],
        'seats' => ['Paid', 'text-success border-success', $unseated === 1 ? 'Choose 1 seat' : "Choose $unseated seats", 'Your e-ticket is ready as soon as every passenger has a seat.'],
        'ready' => ['Paid', 'text-success border-success', 'Ready to sail', 'Show this barcode at the port. It is also on your e-ticket.'],
        'counter' => ['Pending', 'text-warning border-warning', 'Pay by ' . $held->format('D, M j, g:i') . "\u{A0}" . $held->format('A'), 'Show this barcode at the port ticket office and pay there. After that time your places go back on sale.'],
        'online' => ['Pending', 'text-warning border-warning', 'Payment not finished', 'We hold your places until ' . $held->format('g:i A') . '. Finish on the payment page you left open.'],
        'lapsed' => ['Hold ended', 'text-error border-error', 'Your places were released', 'This booking was not paid by ' . $held->format('D, M j, g:i A') . ', so its places went back on sale.'],
    };

    $dead = in_array($state, ['cancelled', 'missed', 'lapsed', 'stopped']);
    $blocked = $leg->rebookBlockedBecause();
    $proof = ['booking' => $leg->id, 'reference' => $leg->reference_number];
    $seatsUrl = $state === 'seats' ? route('booking.seats', $proof) : null;
    // The e-ticket exists once everyone has a seat; before paying at the counter the same PDF is the payment slip
    $pdf = match (true) {
        $state === 'counter' => 'Download booking',
        $paid && ! $unseated && in_array($state, ['ready', 'boarded', 'sailed']) => 'Download e-ticket',
        default => null,
    };

    $edge = 'absolute size-6 rounded-full border border-base-300 bg-base-200';
    $piece = 'relative min-w-0 overflow-hidden border-base-300 bg-base-100';
    $time = 'whitespace-nowrap font-display text-4xl font-extrabold leading-none tracking-tight tabular-nums sm:text-5xl';
@endphp
<article aria-labelledby="leg-{{ $leg->id }}" x-data="{ copied: false, tearing: false, all: false }"
    class="group/ticket grid lg:grid-cols-[minmax(0,1fr)_21rem] lg:grid-rows-[auto_1fr]">

    {{-- The sailing --}}
    <div class="{{ $piece }} grid rounded-t-3xl border border-b-0 [box-shadow:4px_4px_0_0_oklch(var(--b3))] md:grid-cols-[16rem_minmax(0,1fr)] lg:rounded-tr-none lg:border-r-0">
        <span class="{{ $edge }} -right-3 -top-3 hidden lg:block" aria-hidden="true"></span>
        <div class="relative h-44 md:h-auto">
            <img src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="{{ $ferry->name }}" class="absolute inset-0 size-full object-cover {{ $dead ? 'grayscale' : '' }}">
            <div class="absolute inset-x-0 bottom-0 flex h-2 md:inset-y-0 md:left-0 md:right-auto md:h-auto md:w-3 md:flex-col" aria-hidden="true">
                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                <span class="flex-1" style="background:{{ $stripe }}"></span>
                @endforeach
            </div>
        </div>

        <div class="min-w-0 p-5 sm:p-8">
            <h2 id="leg-{{ $leg->id }}" class="font-display text-2xl font-bold leading-tight tracking-tight sm:text-3xl">
                @isset($label)<span class="sr-only">{{ $label }}: </span>@endisset{{ $departs->format('l, F j, Y') }}
            </h2>
            <p class="mt-1 text-base-content/70">{{ isset($label) ? "$label on" : 'On' }} {{ $ferry->name }}, trip {{ $sched->schedule_number }}</p>

            <div class="mt-7 grid grid-cols-[auto_minmax(2rem,1fr)_auto] items-start gap-3 sm:gap-6 {{ $dead ? 'text-base-content/45' : '' }}">
                <div>
                    <p class="{{ $time }}"><span class="{{ $dead ? 'line-through decoration-2' : '' }}">{{ $departs->format('g:i') }}</span><span class="ml-1 text-sm font-bold tracking-normal sm:text-lg">{{ $departs->format('A') }}</span></p>
                    <p class="mt-2.5 font-semibold sm:text-lg">{{ $place($sched->departure_port) }}</p>
                </div>
                {{-- The ferry waits at the origin, crosses when the ticket is pointed at, and has arrived once it left --}}
                <div class="pt-2 text-center sm:pt-3" aria-hidden="true">
                    <div class="relative h-6">
                        <span class="absolute inset-x-0 top-1/2 border-t-2 border-dashed border-base-content/30"></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                            class="absolute top-0 size-6 bg-base-100 transition-[left] duration-700 ease-in-out motion-reduce:transition-none {{ $departs->isPast() ? 'left-[calc(100%-1.5rem)]' : 'left-0' }} {{ $dead ? '' : 'text-primary group-hover/ticket:left-[calc(100%-1.5rem)]' }}">
                            <path d="M3 14h18l-2.2 4.5H5.2L3 14Z" /><path d="M6.5 14V10.5h9l2 3.5" /><path d="M9.5 10.5V7.5h3.5v3" /><path d="M2 21.5c1.7 0 1.7-1 3.3-1s1.7 1 3.4 1 1.6-1 3.3-1 1.7 1 3.3 1 1.7-1 3.4-1 1.6 1 3.3 1" />
                        </svg>
                    </div>
                    @if ($arrives->gt($departs))
                    <p class="mt-1 text-xs sm:text-sm">{{ \App\Livewire\NextSailings::duration($departs->diffInMinutes($arrives)) }}</p>
                    @endif
                </div>
                <div class="text-right">
                    <p class="{{ $time }}"><span class="{{ $dead ? 'line-through decoration-2' : '' }}">{{ $arrives->format('g:i') }}</span><span class="ml-1 text-sm font-bold tracking-normal sm:text-lg">{{ $arrives->format('A') }}</span></p>
                    <p class="mt-2.5 font-semibold sm:text-lg">{{ $place($sched->arrival_port) }}</p>
                </div>
            </div>
            @if (! $arrives->isSameDay($departs))
            <p class="mt-3 text-right text-sm text-base-content/70">Arrives {{ $arrives->format('D, M j') }}</p>
            @endif
        </div>
    </div>

    {{-- The stub. It hangs off the tear line when the ticket is no longer good --}}
    <div class="{{ $piece }} flex flex-col border-x border-t-2 border-t-[transparent] p-5 [box-shadow:4px_4px_0_0_oklch(var(--b3))] transition-transform duration-300 ease-out motion-reduce:transition-none sm:p-8 lg:z-10 lg:row-span-2 lg:origin-top-left lg:rounded-r-3xl lg:border-b lg:border-l-0 lg:border-t lg:border-t-base-300 lg:p-7 lg:[box-shadow:8px_8px_0_0_oklch(var(--b3))] {{ $dead ? 'lg:translate-x-3 lg:rotate-[1.4deg]' : '' }}"
        :class="tearing && 'lg:translate-x-3 lg:rotate-[1.4deg]'">
        <span class="absolute inset-x-0 top-0 border-t-2 border-dashed border-base-300 lg:inset-y-0 lg:left-0 lg:right-auto lg:border-l-2 lg:border-t-0" aria-hidden="true"></span>
        <span class="{{ $edge }} -left-3 -top-3" aria-hidden="true"></span>
        <span class="{{ $edge }} -right-3 -top-3 lg:-bottom-3 lg:-left-3 lg:right-auto lg:top-auto" aria-hidden="true"></span>

        <p><span class="inline-block -rotate-3 rounded-md border-2 px-2.5 py-0.5 font-display text-lg font-bold {{ $tone }}">{{ $stamp }}</span></p>
        <h3 class="mt-4 font-display text-2xl font-extrabold leading-tight tracking-tight">{{ $headline }}</h3>
        <p class="mt-2 text-base-content/70">{{ $text }}</p>

        @if (in_array($state, ['counter', 'online', 'seats', 'ready']))
        {{-- Counts to the end of the hold, or to departure once the trip is paid --}}
        <p class="mt-3 font-semibold tabular-nums" x-data="{ left: {{ ($paid ? $departs : $held)->getTimestampMs() }} - Date.now() }"
            x-init="setInterval(() => left -= 1000, 1000)"
            x-text="left <= 0 ? @js($paid ? 'Departed' : 'The hold has ended') : @js($paid ? 'Sails in ' : 'Time left: ') + [[Math.floor(left / 864e5), 'd'], [Math.floor(left / 36e5) % 24, 'h'], [Math.floor(left / 6e4) % 60, 'min'], [Math.floor(left / 1e3) % 60, 's']].filter((part, i) => part[0] || i > 1).slice(0, 3).map(part => part.join(' ')).join(' ')">{{ $paid ? 'Sails in ' : 'Time left: ' }}{{ \App\Livewire\NextSailings::duration($now->diffInMinutes($paid ? $departs : $held)) }}</p>
        @endif

        {{-- For the gate, or for the counter while it is still to be paid --}}
        @if (in_array($state, ['ready', 'counter']))
        @php $code = \App\Support\Barcode::svg($leg->reference_number); @endphp
        {{-- White in both themes: scanners need dark bars on a light ground. Same content as the barcode on the e-ticket --}}
        <button type="button" @click="$refs.code.showModal()" aria-haspopup="dialog" aria-label="Show the barcode full size"
            class="group/code mt-5 block w-full rounded-xl text-left {{ $focus }}">
            <span class="block rounded-xl border-2 border-base-300 py-3 transition duration-150 ease-out group-hover/code:border-primary group-active/code:scale-[.97] motion-reduce:transition-none [&_svg]:block [&_svg]:h-16 [&_svg]:w-full" style="background:#fff" aria-hidden="true">{!! $code !!}</span>
            <span class="mt-2 block text-sm font-semibold underline decoration-2 underline-offset-4 group-hover/code:decoration-primary">Show full size</span>
        </button>
        <dialog x-ref="code" @click.self="$el.close()" aria-label="Barcode for {{ $leg->reference_number }}"
            class="m-auto w-[min(40rem,calc(100vw-1rem))] rounded-3xl border-2 border-base-content bg-base-100 p-0 text-base-content backdrop:bg-black/70">
            <div class="px-1 py-6 sm:p-7" style="background:#fff;color:#17181b">
                <div class="[&_svg]:block [&_svg]:h-32 [&_svg]:w-full">{!! $code !!}</div>
                <p class="mt-4 break-all text-center font-mono text-lg font-semibold">{{ $leg->reference_number }}</p>
            </div>
            <div class="p-5 sm:p-6">
                <p class="text-base-content/70">Turn up your screen brightness if the scanner cannot read it.</p>
                <button type="button" @click="$refs.code.close()" class="{{ $go }} mt-4">Close</button>
            </div>
        </dialog>
        @endif

        <dl class="mt-6 space-y-4">
            <div>
                <dt class="text-sm text-base-content/60">Reference number</dt>
                <dd class="flex items-center justify-between gap-2">
                    <span class="min-w-0 break-all font-mono text-lg font-semibold">{{ $leg->reference_number }}</span>
                    <button type="button" x-cloak class="-my-2 grid size-11 shrink-0 place-items-center rounded-xl text-base-content/70 transition duration-150 ease-out hover:bg-base-200 hover:text-base-content active:scale-95 {{ $focus }}"
                        :aria-label="copied ? 'Copied' : 'Copy reference number'"
                        @click="navigator.clipboard?.writeText(@js($leg->reference_number)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                        <svg x-show="! copied" class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25" /></svg>
                        <svg x-show="copied" class="size-5 text-success" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                    </button>
                </dd>
            </div>
            <div>
                <dt class="text-sm text-base-content/60">{{ $refund ? 'To be refunded' : ($paid ? 'Paid' : ($state === 'counter' ? 'To pay at the counter' : ($state === 'cancelled' ? 'Amount' : 'Amount, not paid'))) }}{{ isset($label) ? ', both trips' : '' }}</dt>
                <dd class="font-display text-3xl font-extrabold leading-tight tracking-tight tabular-nums">{{ $amount }}</dd>
            </div>
        </dl>

        <div class="mt-auto flex flex-col gap-3 pt-7">
            @if ($seatsUrl)
            <a href="{{ $seatsUrl }}" class="{{ $go }}">Choose seats</a>
            @elseif ($state === 'stopped' && ! $blocked)
            <a href="{{ route('booking.rebook', $proof + ['schedule' => $sched->schedule_number]) }}" class="{{ $go }}">Choose another sailing</a>
            @elseif (in_array($state, ['lapsed', 'missed', 'cancelled', 'stopped']) && ! $paid)
            <a href="{{ route('booking.search.show') }}" class="{{ $go }}">Book this trip again</a>
            @endif

            @if ($pdf)
            {{-- The PDF takes a few seconds to build and the browser gives no other feedback, so the stub tears off meanwhile --}}
            <a href="{{ route('generate.pdf', $proof) }}" class="{{ $go }}" @click="tearing = true; setTimeout(() => tearing = false, 6000)" :aria-busy="tearing">
                <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                <span x-text="tearing ? 'Preparing your PDF' : @js($pdf)" aria-live="polite">{{ $pdf }}</span>
            </a>
            @endif

            @if (in_array($state, ['seats', 'ready']) && ! $blocked)
            <a href="{{ route('booking.rebook', $proof + ['schedule' => $sched->schedule_number]) }}" class="{{ $quiet }}">Rebook to another sailing</a>
            @elseif (in_array($state, ['seats', 'ready', 'counter', 'online']))
            <p class="text-sm text-base-content/70">{{ $blocked }}</p>
            @elseif (in_array($state, ['cancelled', 'stopped']))
            <a href="{{ route('contact') }}" class="{{ $quiet }}">Write to us</a>
            @endif
        </div>
    </div>

    {{-- The manifest --}}
    <div class="{{ $piece }} rounded-b-3xl border border-t-0 p-5 [box-shadow:4px_4px_0_0_oklch(var(--b3))] sm:p-8 lg:rounded-br-none lg:border-r-0 lg:pr-10 lg:[box-shadow:8px_8px_0_0_oklch(var(--b3))]">
        <span class="absolute inset-x-5 top-0 border-t-2 border-dashed border-base-300 sm:inset-x-8" aria-hidden="true"></span>
        <span class="{{ $edge }} -bottom-3 -right-3 hidden lg:block" aria-hidden="true"></span>
        @unless ($dead || $state === 'sailed')
        <x-trip-timeline :sailing="$sched" class="mb-8 border-b border-base-300 pb-8" />
        @endunless
        <h3 class="font-display text-xl font-bold tracking-tight">{{ $people->count() === 1 ? '1 passenger' : $people->count() . ' passengers' }}</h3>
        <ul class="mt-4 grid grid-cols-1 gap-x-8 gap-y-1 {{ $people->count() > 3 ? 'xl:grid-cols-2' : '' }}">
            @forelse ($people as $person)
            <li class="flex items-center gap-4 rounded-xl py-2" @if ($people->count() > 8 && $loop->index >= 6) x-show="all" x-cloak @endif>
                {{-- The seat itself, backrest and all; an outline until one is chosen --}}
                @if ($person->seat)
                <span class="grid size-12 shrink-0 place-items-center rounded-lg border-2 border-b-[7px] font-display font-bold tabular-nums {{ $dead ? 'border-base-300 text-base-content/50' : 'border-primary' }}"><span class="sr-only">Seat </span>{{ $person->seat->seat_number }}</span>
                @elseif ($seatsUrl)
                <a href="{{ $seatsUrl }}" aria-label="Choose a seat for {{ $person->first_name }}"
                    class="grid size-12 shrink-0 place-items-center rounded-lg border-2 border-dashed border-base-content/40 transition duration-150 ease-out hover:-translate-y-0.5 hover:border-solid hover:border-primary hover:text-primary active:translate-y-0.5 motion-reduce:transform-none {{ $focus }}">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                </a>
                @else
                <span class="size-12 shrink-0 rounded-lg border-2 border-dashed border-base-300"></span>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="break-words font-semibold">{{ collect([ucwords($person->first_name), $person->middle_name ? strtoupper($person->middle_name[0]) . '.' : null, ucwords($person->last_name)])->filter()->implode(' ') }}</p>
                    <p class="text-sm text-base-content/70">{{ $person->accommodation }}{{ $person->seat ? '' : ', no seat yet' }}@if ($person->discount_type && $person->discount_type !== 'Regular'), {{ \App\Models\Passenger::FARE_TYPES[$person->discount_type]['label'] ?? $person->discount_type }} fare @endif</p>
                </div>
                @if ($aboard->contains($person))
                <p class="shrink-0 text-right text-sm font-semibold text-success">On board<span class="block font-normal text-base-content/60">{{ $person->boarded_at->timezone('Asia/Manila')->format('g:i A') }}</span></p>
                @endif
            </li>
            @empty
            <li class="text-base-content/70">This booking has no passengers.</li>
            @endforelse
        </ul>
        @if ($people->count() > 8)
        <button type="button" @click="all = ! all" :aria-expanded="all" class="{{ $quiet }} mt-3 w-full sm:w-auto"><span x-text="all ? 'Show fewer' : 'Show all {{ $people->count() }}'">Show all {{ $people->count() }}</span></button>
        @endif
        @if (! $dead && $people->contains(fn ($person) => $person->discount_type && $person->discount_type !== 'Regular'))
        <p class="mt-3 text-sm text-base-content/70">Bring the ID for each discounted fare. Without it, the fare difference is paid at the port.</p>
        @endif

        @if ($leg->cargoLines()->isNotEmpty())
        <h3 class="mb-3 mt-7 font-display text-xl font-bold tracking-tight">Vehicles and cargo</h3>
        @include('booking.partials.cargo-list', ['lines' => $leg->cargoLines()])
        @endif
    </div>
</article>
