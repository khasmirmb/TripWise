@include('partials.header')

    @include('components.navigation')

    @livewireStyles

    {{-- No progress bar: it would tick off "Payment", which is still to come --}}
    @php
        $legs = array_filter(['Departure' => $departBooking, 'Return' => $returnBooking]);

        // One payment covers both trips, so the first hold to end is the one that counts.
        // This page can be opened again later, so it also has to tell a booking that was paid or released since.
        $held = collect($legs)->map->heldUntil()->min();
        $state = match (true) {
            $payment->payment_status === \App\Models\Payment::REFUND_DUE => 'refund',
            $departBooking->status === 'Paid' => 'paid',
            $departBooking->status === 'Pending' && $held->isFuture() => 'waiting',
            default => 'released',
        };
        $amount = '₱ ' . number_format($payment->payment_amount, 2);

        // Button styles the ticket (manage/ticket.blade.php) expects, the same as on Manage booking
        $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content';
        $go = 'flex min-h-14 w-[calc(100%-4px)] items-center justify-center gap-3 rounded-2xl bg-base-content px-5 text-center font-display text-lg font-bold text-base-100 shadow-[4px_4px_0_0_oklch(var(--p))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--p))] active:translate-x-1 active:translate-y-1 active:shadow-none aria-busy:pointer-events-none motion-reduce:transition-none ' . $focus;
        $quiet = 'flex min-h-12 items-center justify-center rounded-2xl border-2 border-base-content/25 px-5 text-center font-semibold transition duration-150 ease-out hover:border-base-content active:scale-[.98] motion-reduce:transition-none ' . $focus;
    @endphp

    <main class="flex-1 overflow-x-clip bg-base-200">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:py-14 lg:pb-20">
            @if ($state === 'waiting')
                <h1 class="max-w-4xl font-display text-4xl font-extrabold leading-none tracking-tight sm:text-6xl">Pay at the port by {{ $held->format('D, M j, g:i A') }}</h1>
                <p class="mt-5 max-w-2xl text-lg text-base-content/70">
                    Your booking is saved and your {{ count($departPassengers) === 1 ? 'seat is' : 'seats are' }} held until then. If it is still unpaid,
                    {{ count($departPassengers) === 1 ? 'the seat is' : 'the seats are' }} released for others to book.
                </p>

                {{-- What to do with it, in order --}}
                <ol class="mt-8 grid overflow-hidden rounded-3xl border border-base-300 bg-base-100 md:grid-cols-3">
                    @foreach ([
                        ['Keep your reference', 'Copy it from the ticket below or download the booking details. A copy goes to ' . $contactPerson->email . '.'],
                        ["Pay $amount", 'Go to the port ticket office and give the reference number. There is no service charge.'],
                        ['Choose your seats', 'Once it is paid, open My booking with the same reference number.'],
                    ] as [$step, $text])
                        <li class="flex gap-4 border-base-300 p-5 transition-colors duration-150 hover:bg-base-200 max-md:border-t max-md:first:border-t-0 sm:p-6 md:border-l md:first:border-l-0">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full border-2 border-base-content font-display text-sm font-bold" aria-hidden="true">{{ $loop->iteration }}</span>
                            <div class="min-w-0">
                                <h2 class="font-display text-xl font-bold leading-tight tracking-tight">{{ $step }}</h2>
                                <p class="mt-1 break-words text-base-content/70">{{ $text }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @else
                @php
                    [$heading, $text] = match ($state) {
                        'paid' => ['Your booking is paid', 'Choose a seat for everyone, then download your e-ticket.'],
                        'refund' => ['We owe you a refund', "We received $amount, but this trip can no longer be booked, so you do not have a ticket. Contact us with your reference number."],
                        'released' => ['Your seats were released', 'This booking is no longer held, so its seats went back on sale. Nothing was charged online. You can book the trip again.'],
                    };
                @endphp
                <h1 class="max-w-4xl font-display text-4xl font-extrabold leading-none tracking-tight sm:text-6xl">{{ $heading }}</h1>
                <p class="mt-5 max-w-2xl text-lg text-base-content/70">{{ $text }}</p>
            @endif

            <div class="mt-10 space-y-12 lg:mt-12">
                @foreach ($legs as $label => $leg)
                    @include('manage.ticket', count($legs) > 1 ? ['label' => $label] : ['label' => null])
                @endforeach
            </div>

            <p class="mt-12 text-base-content/70">
                Lost this page? <a href="{{ route('booking.manage.show') }}" class="rounded font-semibold text-base-content underline decoration-2 underline-offset-4 hover:decoration-primary {{ $focus }}">My booking</a>
                opens the booking again with your reference number and email.
            </p>
        </div>
    </main>

    @livewireScripts

@include('partials.footer')
