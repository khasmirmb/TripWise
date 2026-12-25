{{-- The opened booking on the bookings desk (livewire.bookings-table). Expects $booking (passengers.seat, schedule.ferries,
     contactPerson, payment.bookings.schedule loaded), $place and $focus. --}}
@php
    $sailing = $booking->schedule;
    $payment = $booking->payment;
    $contact = $booking->contactPerson;
    $departs = $sailing->departsAt();
    $arrives = \Carbon\Carbon::parse(($sailing->arrival_date ?: $sailing->departure_date) . ' ' . $sailing->arrival_time, 'Asia/Manila');
    $cargo = $booking->cargoLines();
    $readOnly = \App\Livewire\BookingsTable::readOnly($booking);
    $boards = \App\Models\Passenger::tracksBoarding();
    $money = fn ($amount) => '₱ ' . number_format((float) $amount, 2);
    $held = $booking->status === 'Pending' ? $booking->heldUntil() : null;

    // A round trip is two bookings on one payment, the departure first
    $legs = $payment->bookings->sortBy('id')->values();
    $other = $legs->first(fn ($leg) => ! $leg->is($booking));
    $isReturn = $other && ! $legs->first()->is($booking);

    $lines = array_filter([
        ($other ? 'Departure fares' : 'Fares') => (float) $payment->depart_total,
        'Return fares' => (float) $payment->return_total,
        'Vehicles and cargo' => (float) $legs->sum(fn ($leg) => $leg->cargoLines()->sum('total')),
        'Fees' => (float) $payment->service_total,
        'Discount' => -1 * (float) $payment->discount_total,
    ]);

    $canTake = $booking->status === 'Pending' && $sailing->isOpen() &&$payment->payment_status === 'Pending' && ! $readOnly && auth()->user()->can('collect');
    $canSeat = $booking->status === 'Paid' && ! $readOnly;
    $edit = route('admin.booking.edit', ['booking' => $booking->id]);
    $notch = 'absolute -top-[11px] z-[1] size-5 rounded-full border-2 border-base-300 bg-base-200 xl:border-base-content';
    $heading = 'font-display text-xl font-bold tracking-tight';
    $time = 'whitespace-nowrap font-display text-3xl font-extrabold leading-none tracking-tight tabular-nums 2xl:text-4xl';
@endphp
<article wire:key="panel-{{ $booking->id }}"
    class="flex w-full min-w-0 flex-col bg-base-100 max-xl:h-dvh max-xl:sm:max-w-xl xl:rounded-3xl xl:border-2 xl:border-base-content xl:[box-shadow:4px_4px_0_0_oklch(var(--bc))]">

    <div class="min-h-0 flex-1 max-xl:overflow-y-auto max-xl:overscroll-contain">
        <div class="relative h-32 xl:hidden">
            <img src="{{ asset('ferries/' . ($sailing->ferries->image ?: 'default.png')) }}" alt="{{ $sailing->ferries->name }}" class="absolute inset-0 size-full object-cover {{ $booking->status === 'Canceled' ? 'grayscale' : '' }}">
            <div class="absolute inset-x-0 bottom-0 flex h-1.5" aria-hidden="true">
                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                    <span class="flex-1" style="background:{{ $stripe }}"></span>
                @endforeach
            </div>
            <button type="button" wire:click="close" class="absolute right-3 top-3 grid size-11 place-items-center rounded-xl border-2 border-base-content bg-base-100 transition duration-150 ease-out active:scale-95 xl:hidden {{ $focus }}" aria-label="Close booking">
                @include('livewire.fleet.icon', ['name' => 'x'])
            </button>
        </div>

        <div class="p-5 2xl:px-7">
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <h2 class="min-w-0 break-all font-mono text-lg font-semibold">{{ $booking->reference_number }}</h2>
                <span class="flex flex-wrap gap-2">
                    @include('admin.components.status', ['status' => $booking->status])
                    @if ($payment->payment_status !== $booking->status)
                        @include('admin.components.status', ['status' => $payment->payment_status])
                    @endif
                </span>
            </div>

            @if ($held)
                <p class="mt-2 font-display text-2xl font-extrabold leading-tight tracking-tight {{ $held->isFuture() ? '' : 'text-error' }}">
                    {{ $held->isFuture() ? 'Pay by ' . $held->format('D, M j, g:i A') : 'The hold ended ' . $held->format('M j, g:i A') }}
                </p>
                <p class="mt-1 text-sm text-base-content/70">{{ match (true) {
                    $held->isFuture() => 'After that its places go back on sale.',
                    $sailing->isOpen() => 'Its places are back on sale. Take the payment now if the sailing still has room, or make a new booking.',
                    default => 'Make a new booking on another sailing.',
                } }}</p>
            @endif

            {{-- The sailing, laid out like the passenger's ticket --}}
            <div class="mt-5 grid grid-cols-[auto_minmax(1.5rem,1fr)_auto] items-start gap-3 {{ $booking->status === 'Canceled' ? 'text-base-content/50' : '' }}">
                <div>
                    <p class="{{ $time }}">{{ $departs->format('g:i') }}<span class="ml-1 text-sm font-bold tracking-normal">{{ $departs->format('A') }}</span></p>
                    <p class="mt-2 font-semibold">{{ $place($sailing->departure_port) }}</p>
                </div>
                <div class="relative mt-3 h-4" aria-hidden="true">
                    <span class="absolute inset-x-0 top-1/2 border-t-2 border-dashed border-base-content/30"></span>
                    <span class="absolute left-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full bg-current"></span>
                    <span class="absolute right-0 top-1/2 size-2.5 -translate-y-1/2 rounded-full border-2 border-current bg-base-100"></span>
                </div>
                <div class="text-right">
                    <p class="{{ $time }}">{{ $arrives->format('g:i') }}<span class="ml-1 text-sm font-bold tracking-normal">{{ $arrives->format('A') }}</span></p>
                    <p class="mt-2 font-semibold">{{ $place($sailing->arrival_port) }}</p>
                </div>
            </div>
            <p class="mt-3 text-base-content/70">{{ $departs->format('l, F j, Y') }} on {{ $sailing->ferries->name }}, trip {{ $sailing->schedule_number }}</p>
            @if (! $sailing->isOpen())
                <p class="mt-2 font-semibold">{{ $sailing->schedule_status === 'Canceled' ? 'This sailing was cancelled. Move the booking to another one.' : 'This ferry has left.' }}</p>
            @endif

            @if ($other)
                <button type="button" wire:click="show({{ $other->id }})" class="mt-4 flex min-h-12 w-full items-center justify-between gap-3 rounded-xl border-2 border-base-300 px-4 py-2 text-left transition duration-150 ease-out hover:border-base-content active:scale-[.98] {{ $focus }}">
                    <span class="min-w-0"><span class="font-semibold">{{ $isReturn ? 'Departure trip' : 'Return trip' }}</span> <span class="text-base-content/70">{{ $other->schedule->departsAt()->format('D, M j, g:i A') }}</span></span>
                    @include('livewire.fleet.icon', ['name' => 'arrow', 'class' => 'size-5 shrink-0'])
                </button>
            @endif

            {{-- What can be done now, in view without scrolling --}}
            <div class="mt-4 flex flex-wrap gap-2 pr-1">
                @if ($canTake)
                    <a href="{{ route('admin.record.payment', ['collect' => $booking->reference_number]) }}" class="btn btn-primary mb-1 flex-1 basis-full">Take payment</a>
                @elseif ($canSeat)
                    <a href="{{ $edit }}#seats" class="btn btn-primary mb-1 flex-1 basis-full">{{ $booking->passengers->contains('seat_id', null) ? 'Choose seats' : 'Change seats' }}</a>
                @endif
                @unless ($readOnly)
                    <a href="{{ $edit }}" class="btn btn-outline flex-1 basis-full">Edit</a>
                @endunless
                @if ($booking->status !== 'Canceled')
                    <x-bo.print-ticket :booking="$booking->id" class="flex-1" />
                @endif
            </div>
            @if ($readOnly)
                <p class="mt-3 text-sm text-base-content/70">This trip has departed or boarding has started. Only an administrator can change it.</p>
            @endif
        </div>

        <section class="relative border-t-2 border-dashed border-base-300 p-5 2xl:px-7" aria-label="Passengers" x-data="{ all: false }">
            <span class="{{ $notch }} -left-[11px] [clip-path:inset(0_0_0_50%)]" aria-hidden="true"></span>
            <span class="{{ $notch }} -right-[11px] [clip-path:inset(0_50%_0_0)]" aria-hidden="true"></span>
            <h3 class="{{ $heading }}">{{ $booking->passengers->count() }} {{ Str::plural('passenger', $booking->passengers->count()) }}</h3>
            <ul class="mt-2">
                @forelse ($booking->passengers as $passenger)
                    <li class="flex items-center gap-3 py-1" @if ($loop->index >= 4) x-show="all" x-cloak @endif>
                        @if ($passenger->seat)
                            <span class="grid size-10 shrink-0 place-items-center rounded-lg border-2 border-b-[5px] border-primary font-display text-sm font-bold tabular-nums"><span class="sr-only">Seat </span>{{ $passenger->seat->seat_number }}</span>
                        @else
                            <span class="size-10 shrink-0 rounded-lg border-2 border-b-[5px] border-dashed border-base-content/30" aria-hidden="true"></span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold">{{ ucfirst($passenger->first_name) }} {{ ucfirst($passenger->last_name) }}</p>
                            <p class="text-sm text-base-content/70">{{ $passenger->accommodation }}{{ $passenger->seat ? '' : ', no seat yet' }}</p>
                        </div>
                        @if ($boards && $passenger->boarded_at)
                            <span class="shrink-0 text-sm font-semibold text-success">On board</span>
                        @endif
                    </li>
                @empty
                    <li class="text-base-content/70">This booking has no passengers.</li>
                @endforelse
            </ul>
            @if ($booking->passengers->count() > 4)
                <button type="button" class="btn btn-ghost mt-1 w-full" @click="all = ! all" :aria-expanded="all" x-text="all ? 'Show fewer' : 'Show all {{ $booking->passengers->count() }}'">Show all {{ $booking->passengers->count() }}</button>
            @endif

            @includeIf('admin.discounts.desk', ['booking' => $booking])

            @if ($cargo->isNotEmpty())
                <h3 class="{{ $heading }} mb-3 mt-6">Vehicles and cargo</h3>
                @include('booking.partials.cargo-list', ['lines' => $cargo])
            @endif
        </section>

        <section class="border-t border-base-300 px-5 py-4 2xl:px-7" aria-label="Contact person">
            <h3 class="{{ $heading }}">{{ $contact->name }}</h3>
            <p class="flex flex-wrap gap-x-5">
                <a href="tel:{{ $contact->phone }}" class="inline-flex min-h-11 items-center rounded font-semibold tabular-nums underline decoration-2 underline-offset-4 hover:decoration-primary {{ $focus }}">{{ $contact->phone }}</a>
                <a href="mailto:{{ $contact->email }}" class="inline-flex min-h-11 items-center break-all rounded font-semibold underline decoration-2 underline-offset-4 hover:decoration-primary {{ $focus }}">{{ $contact->email }}</a>
            </p>
            @if ($contact->address)
                <p class="text-base-content/70">{{ $contact->address }}</p>
            @endif
        </section>

        <section class="border-t border-base-300 px-5 py-4 2xl:px-7" aria-label="Payment">
            <h3 class="{{ $heading }}">Payment</h3>
            <dl class="mt-2 space-y-1">
                @foreach ($lines as $label => $amount)
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-base-content/70">{{ $label }}</dt>
                        <dd class="whitespace-nowrap tabular-nums">{{ $amount < 0 ? '− ' . $money(-$amount) : $money($amount) }}</dd>
                    </div>
                @endforeach
                <div class="flex items-baseline justify-between gap-3 border-t-2 border-base-content pt-3">
                    <dt class="font-semibold">Total{{ $other ? ', both trips' : '' }}</dt>
                    <dd class="whitespace-nowrap font-display text-3xl font-extrabold tracking-tight tabular-nums">{{ $money($payment->payment_amount) }}</dd>
                </div>
            </dl>
            <p class="mt-2 text-base-content/70">
                {{ \App\Livewire\PaymentsTable::methodLabel($payment->payment_method) }}{{ $payment->payment_status === 'Paid' && $payment->payment_date ? ', paid ' . \Carbon\Carbon::parse($payment->payment_date)->format('M j, Y') : '' }}
            </p>
            <p class="mt-1 text-sm text-base-content/60">Booked {{ $booking->created_at?->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</p>
        </section>
    </div>
</article>
