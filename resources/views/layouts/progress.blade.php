{{-- Booking progress, drawn as the crossing itself. $step: 1 Sailing, 2 Passengers, 3 Payment, 4 Seats (the search is always behind you) --}}
@php
    $stops = ['Search', 'Sailing', 'Passengers', 'Payment', 'Seats'];
    // Only the steps a plain GET can re-open are links: the search until the booking is saved,
    // and the passenger form from the payment page. /booking/schedule is POST-only.
    $links = [
        0 => $step < 4 ? route('booking.search.show') : null,
        2 => $step === 3 ? route('booking.passenger.show') : null,
    ];
@endphp
<nav aria-label="Booking progress" class="border-b border-base-300 bg-base-100">
    <style>
        @media (prefers-reduced-motion: no-preference) {
            /* The ferry sails in from the stop before, once per page */
            .progress-ferry { animation: progress-sail .9s cubic-bezier(.3, .7, .2, 1) both; }
            @keyframes progress-sail { from { left: -50%; } to { left: 50%; } }
        }
    </style>
    <ol class="mx-auto grid max-w-3xl grid-cols-5 px-2 py-3 sm:py-4">
        @foreach ($stops as $i => $label)
            @php $done = $i < $step; $current = $i === $step; @endphp
            <li class="relative flex min-w-0 flex-col items-center gap-1.5" @if ($current) aria-current="step" @endif>
                {{-- The water between this stop and the one before: sailed is solid, ahead is dashed --}}
                @if ($i > 0)
                    <span class="absolute right-1/2 top-[0.6875rem] w-full border-t-2 {{ $done || $current ? 'border-primary' : 'border-dashed border-base-300' }}" aria-hidden="true"></span>
                @endif

                @if ($current)
                    <span class="h-6" aria-hidden="true"></span>
                    <span class="progress-ferry absolute left-1/2 top-0 z-10 grid size-6 -translate-x-1/2 place-items-center rounded-full bg-primary text-primary-content ring-4 ring-base-100" aria-hidden="true">
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M2.5 15h19l-2.3 4.3a1.5 1.5 0 0 1-1.3.7H6.1a1.5 1.5 0 0 1-1.3-.7L2.5 15Z" />
                            <path d="M6 10h12a1 1 0 0 1 1 1v2.5H5V11a1 1 0 0 1 1-1Z" />
                            <path d="M9 6h5.5a1 1 0 0 1 1 1v1.5H8V7a1 1 0 0 1 1-1Z" />
                        </svg>
                    </span>
                @else
                    <span class="relative z-10 grid size-6 place-items-center" aria-hidden="true">
                        @if ($done)
                            <span class="grid size-4 place-items-center rounded-full bg-primary text-primary-content ring-4 ring-base-100">
                                <svg class="size-2.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="4" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                            </span>
                        @else
                            <span class="size-3 rounded-full border-2 border-base-300 bg-base-100 ring-4 ring-base-100"></span>
                        @endif
                    </span>
                @endif

                @php $text = 'max-w-full truncate px-1 text-[0.6875rem] leading-tight sm:text-sm ' . ($current ? 'font-semibold text-base-content' : ($done ? 'font-medium text-base-content/70' : 'text-base-content/50')); @endphp
                @if ($done && ! empty($links[$i]))
                    <a href="{{ $links[$i] }}" class="{{ $text }} rounded underline decoration-base-300 underline-offset-4 hover:text-base-content hover:decoration-primary">
                        {{ $label }}<span class="sr-only"> (done, go back)</span>
                    </a>
                @else
                    <span class="{{ $text }}">{{ $label }}@if ($done)<span class="sr-only"> (done)</span>@endif</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
