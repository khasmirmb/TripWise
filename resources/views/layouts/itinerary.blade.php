{{-- The trip being booked, shown on top of every step --}}
@php
    $day = fn ($date) => \Carbon\Carbon::parse($date)->format('D, M j');
    $facts = array_filter([
        'Trip' => $trip_type,
        'Departure' => $day($depart_date),
        'Return' => is_null($return_date) ? null : $day($return_date),
        'Passengers' => $passenger,
    ]);
@endphp
<section aria-label="Your search" class="border-b border-base-300 bg-base-200">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-10 gap-y-3 px-4 py-4">
        {{-- Point at the route and the ferry makes the crossing --}}
        <p class="group flex min-w-0 max-w-xl flex-1 basis-72 items-center gap-3 font-display text-lg font-bold">
            <span class="truncate">{{ $origin }}</span>
            <span class="sr-only">{{ $trip_type == 'Round Trip' ? 'to and back from' : 'to' }}</span>
            <span class="relative h-6 min-w-14 flex-1" aria-hidden="true">
                <span class="absolute inset-x-0 top-1/2 border-t-2 border-dashed border-base-content/30"></span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                    class="absolute left-0 top-0 size-6 bg-base-200 text-primary transition-[left] duration-700 ease-in-out group-hover:left-[calc(100%-1.5rem)] motion-reduce:transition-none">
                    <path d="M3 14h18l-2.2 4.5H5.2L3 14Z" /><path d="M6.5 14V10.5h9l2 3.5" /><path d="M9.5 10.5V7.5h3.5v3" /><path d="M2 21.5c1.7 0 1.7-1 3.3-1s1.7 1 3.4 1 1.6-1 3.3-1 1.7 1 3.3 1 1.7-1 3.4-1 1.6 1 3.3 1" />
                </svg>
            </span>
            <span class="truncate">{{ $destination }}</span>
        </p>
        <dl class="grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:flex sm:gap-0 sm:divide-x sm:divide-base-300">
            @foreach ($facts as $label => $value)
                <div class="sm:px-5 sm:first:pl-0 sm:last:pr-0">
                    <dt class="text-base-content/60">{{ $label }}</dt>
                    <dd class="font-display text-base font-bold leading-tight">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>
