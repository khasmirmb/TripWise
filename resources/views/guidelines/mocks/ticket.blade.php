{{-- The e-ticket, filled in with what was picked in the earlier steps. The reference shown is an example --}}
<div class="relative rounded-2xl border border-base-300 bg-base-100">
    <div class="flex h-2 overflow-hidden rounded-t-2xl" aria-hidden="true">
        @foreach ($stripes as $stripe)
        <span class="flex-1" style="background:{{ $stripe }}"></span>
        @endforeach
    </div>

    <div class="p-5 sm:p-6">
        <div class="flex items-center justify-between gap-3">
            <span class="flex items-center gap-2">
                <img src="{{ \App\Models\Setting::logoUrl() }}" alt="" class="size-8">
                <span class="font-display font-extrabold tracking-tight">{{ config('app.name', 'TripWise') }}</span>
            </span>
            @if ($kind === 'booking')
            <span class="rounded-md border-2 px-2 py-0.5 text-sm font-semibold" :class="pay === 'counter' ? 'border-warning' :'border-success text-success'" x-text="pay === 'counter' ? 'Pending' : 'Paid'">Paid</span>
            @else
            <span class="rounded-md border-2 border-success px-2 py-0.5 text-sm font-semibold text-success">Paid</span>
            @endif
        </div>

        <p class="mt-5 flex items-center justify-between gap-3 font-display text-2xl font-extrabold leading-tight">
            <span class="truncate" x-text="origin">{{ $from }}</span>
            <svg class="size-6 shrink-0 text-base-content/40" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
            <span class="sr-only">to</span>
            <span class="truncate text-right" x-text="dest">{{ $to }}</span>
        </p>

        <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3">
            @if ($at)
            <div class="col-span-2">
                <dt class="text-sm text-base-content/60">Departs</dt>
                <dd class="font-semibold" @if ($kind === 'rebooking') x-text="sails[sail] ?? @js($at->format($when))" @endif>{{ $at->format($when) }}</dd>
            </div>
            @endif
            @if ($kind === 'booking')
            <div class="min-w-0">
                <dt class="text-sm text-base-content/60">Passenger</dt>
                <dd class="truncate font-semibold capitalize" :class="name.trim() ? '' : 'text-base-content/60'" x-text="(name.trim() || 'Your name') + (pax > 1 ? ' + ' + (pax - 1) : '')">Your name</dd>
            </div>
            @if ($fares->isNotEmpty())
            <div>
                <dt class="text-sm text-base-content/60">Class</dt>
                <dd class="font-semibold" x-text="fares[fare].type">{{ $fares[0]->type }}</dd>
            </div>
            @endif
            @endif
            @if ($next)
            <div>
                <dt class="text-sm text-base-content/60">Vessel</dt>
                <dd class="font-semibold">{{ $next->ferries->name }}</dd>
            </div>
            @endif
            <div>
                <dt class="text-sm text-base-content/60" x-text="need === 1 ? 'Seat' : 'Seats'">Seat</dt>
                <dd class="font-display text-xl font-extrabold tabular-nums" :class="picked.length ? '' : 'font-sans !text-base !font-semibold text-base-content/60'"
                    x-text="picked.length ? [...picked].sort((a, b) => a - b).join(', ') : 'Not chosen yet'">Not chosen yet</dd>
            </div>
        </dl>
    </div>

    <div class="relative border-t-2 border-dashed border-base-300" aria-hidden="true">
        <span class="absolute -left-3 -top-3 size-6 rounded-full border border-base-300 bg-base-200 [clip-path:inset(0_0_0_50%)]"></span>
        <span class="absolute -right-3 -top-3 size-6 rounded-full border border-base-300 bg-base-200 [clip-path:inset(0_50%_0_0)]"></span>
    </div>

    <div class="p-5 sm:p-6">
        <p class="text-sm text-base-content/60">{{ $kind === 'rebooking' ? 'New reference number (example)' : 'Reference number (example)' }}</p>
        @if ($kind === 'rebooking')
        <p class="font-mono text-sm text-base-content/60 line-through">{{ $sample }}</p>
        <p class="font-mono text-lg font-semibold">k2Tq-8ZbR4mXw1Lc</p>
        @else
        <p class="font-mono text-lg font-semibold">{{ $sample }}</p>
        <p class="mt-2 text-sm text-base-content/70" x-show="pay === 'counter'">Bring this reference to the port ticket office and pay within {{ $counterHold }}.</p>
        @endif
    </div>
</div>
