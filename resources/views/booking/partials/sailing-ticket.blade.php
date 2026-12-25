{{-- One sailing drawn as a ticket: the crossing on the body, a few facts on the tear-off stub.
     @include('booking.partials.sailing-ticket', ['sched' => $schedule, 'label' => 'Departure', 'stub' => ['Accommodation' => 'Economy']])
     Optional: 'id' (id of the heading), 'void' => true for a sailing that is being left behind. --}}
@php
    $departs = \Carbon\Carbon::parse("{$sched->departure_date} {$sched->departure_time}");
    $arrives = \Carbon\Carbon::parse(($sched->arrival_date ?: $sched->departure_date) . " {$sched->arrival_time}");
    $stub ??= [];
    $void ??= false;
    $time = 'whitespace-nowrap font-display text-3xl font-extrabold leading-none tracking-tight tabular-nums sm:text-4xl';
    $notch = 'absolute size-6 rounded-full border border-base-300 bg-base-200';
@endphp
{{-- overflow-hidden cuts the two notches into half circles on the ticket's edge --}}
<article class="group/ticket relative grid overflow-hidden rounded-3xl border border-base-300 bg-base-100 [box-shadow:6px_6px_0_0_oklch(var(--b3))] {{ $stub ? 'sm:grid-cols-[minmax(0,1fr)_13.5rem]' : '' }}" @isset($id) aria-labelledby="{{ $id }}" @endisset>
    <div class="relative min-w-0 p-5 pl-8 sm:p-7 sm:pl-11">
        <div class="absolute inset-y-0 left-0 flex w-2.5 flex-col sm:w-3" aria-hidden="true">
            @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                <span class="flex-1" style="background:{{ $stripe }}"></span>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
            <p class="font-semibold {{ $void ? 'text-base-content/60' : '' }}">
                {{ $label }}<span class="font-normal text-base-content/60"> · {{ $departs->format('D, M j, Y') }}</span>
            </p>
            <p class="flex min-w-0 items-center gap-2.5 text-sm font-medium text-base-content/70">
                <img src="{{ asset('ferries/' . ($sched->ferries->image ?: 'default.png')) }}" alt="" class="size-9 shrink-0 rounded-lg object-cover" loading="lazy">
                <span class="truncate">{{ $sched->ferries->name }}</span>
            </p>
        </div>

        <h2 @isset($id) id="{{ $id }}" @endisset class="sr-only">{{ $sched->departure_port }} to {{ $sched->arrival_port }}</h2>
        <div class="mt-5 grid grid-cols-[auto_minmax(2.5rem,1fr)_auto] items-start gap-3 sm:gap-5 {{ $void ? 'text-base-content/50 line-through decoration-2' : '' }}">
            <div class="min-w-0">
                <p class="{{ $time }}">{{ $departs->format('g:i') }}<span class="ml-1 text-sm font-bold tracking-normal sm:text-base">{{ $departs->format('A') }}</span></p>
                <p class="mt-2 text-sm font-semibold sm:text-base">{{ $sched->departure_port }}</p>
            </div>
            {{-- The ferry waits at the origin and crosses when the ticket is pointed at --}}
            <div class="pt-1 text-center" aria-hidden="true">
                <div class="relative h-6">
                    <span class="absolute inset-x-0 top-1/2 border-t-2 border-dashed border-base-content/30"></span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                        class="absolute left-0 top-0 size-6 bg-base-100 {{ $void ? '' : 'text-primary' }} transition-[left] duration-700 ease-in-out group-hover/ticket:left-[calc(100%-1.5rem)] motion-reduce:transition-none">
                        <path d="M3 14h18l-2.2 4.5H5.2L3 14Z" /><path d="M6.5 14V10.5h9l2 3.5" /><path d="M9.5 10.5V7.5h3.5v3" /><path d="M2 21.5c1.7 0 1.7-1 3.3-1s1.7 1 3.4 1 1.6-1 3.3-1 1.7 1 3.3 1 1.7-1 3.4-1 1.6 1 3.3 1" />
                    </svg>
                </div>
                @if ($arrives->gt($departs))
                    <p class="mt-1 text-xs text-base-content/60 no-underline sm:text-sm">{{ \App\Livewire\NextSailings::duration($departs->diffInMinutes($arrives)) }}</p>
                @endif
            </div>
            <div class="min-w-0 text-right">
                <p class="{{ $time }}">{{ $arrives->format('g:i') }}<span class="ml-1 text-sm font-bold tracking-normal sm:text-base">{{ $arrives->format('A') }}</span></p>
                <p class="mt-2 text-sm font-semibold sm:text-base">{{ $sched->arrival_port }}</p>
            </div>
        </div>
        @if (! $arrives->isSameDay($departs))
            <p class="mt-3 text-sm text-base-content/70">Arrives {{ $arrives->format('D, M j, Y') }}</p>
        @endif
        @if (! $void && $sched->isOpen())
            <p class="mt-4 font-semibold">Be at the port by {{ $sched->stepTime('arrive') }}</p>
            <p class="text-sm text-base-content/70">Boarding is from {{ $sched->stepTime('boarding') }} to {{ $sched->stepTime('closes') }}.</p>
        @endif
    </div>

    @if ($stub)
        <div class="relative border-t-2 border-dashed border-base-300 p-5 pl-8 sm:border-l-2 sm:border-t-0 sm:p-6">
            <span class="{{ $notch }} -left-3 -top-3" aria-hidden="true"></span>
            <span class="{{ $notch }} -right-3 -top-3 sm:-bottom-3 sm:-left-3 sm:right-auto sm:top-auto" aria-hidden="true"></span>
            <dl class="grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-1">
                @foreach ($stub as $term => $value)
                    <div>
                        <dt class="text-sm text-base-content/60">{{ $term }}</dt>
                        <dd class="font-display text-lg font-bold leading-tight tabular-nums">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif
</article>
