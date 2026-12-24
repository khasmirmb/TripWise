{{-- The booking page: Rebook is offered for paid bookings only. Switch the example's status to see it --}}
<div class="{{ $panel }}">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-sm text-base-content/60">Reference number</p>
            <p class="truncate font-mono font-semibold">{{ $sample }}</p>
        </div>
        <span class="rounded-md border-2 px-2 py-0.5 text-sm font-semibold transition-colors duration-150" :class="paid ? 'border-success text-success' : 'border-warning text-warning'" x-text="paid ? 'Paid' : 'Pending'">Paid</span>
    </div>

    <p class="mt-4 font-display text-2xl font-extrabold leading-tight">{{ $from }} to {{ $to }}</p>
    @if ($at)
    <p class="text-base-content/70">{{ $at->format($when) }}@if ($next), {{ $next->ferries->name }}@endif</p>
    @endif

    <div class="mt-5 border-t border-dashed border-base-300 pt-4">
        <p id="status-switch" class="text-sm text-base-content/60">Try it with a booking that is</p>
        <div class="mt-2 grid grid-cols-2 gap-1 rounded-xl border-2 border-base-300 p-1" role="group" aria-labelledby="status-switch">
            @foreach (['true' => 'Paid', 'false' => 'Not paid yet'] as $value => $label)
            <button type="button" @click="paid = {{ $value }}" :aria-pressed="paid === {{ $value }}"
                class="rounded-lg py-2 font-semibold transition duration-150 ease-out active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                :class="paid === {{ $value }} ? 'bg-base-content text-base-100' : 'text-base-content/60 hover:text-base-content'">{{ $label }}</button>
            @endforeach
        </div>
    </div>

    <button type="button" @click="go(step + 1)" :disabled="! paid" class="{{ $advance }} disabled:opacity-30 disabled:hover:translate-y-0">Rebook to another sailing</button>
    <p class="mt-3 text-sm text-base-content/70" aria-live="polite"
        x-text="paid ? 'Move this trip to another sailing of the same vessel and route. A rebooking fee applies.' : 'Only paid bookings can be rebooked.'">Move this trip to another sailing of the same vessel and route. A rebooking fee applies.</p>
</div>
