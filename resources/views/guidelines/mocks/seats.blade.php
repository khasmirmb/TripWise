{{-- Seats: one per passenger on a small deck plan. Seats 2, 3, 7... are taken, as other passengers' seats are on the real plan --}}
@php $taken = [2, 3, 7, 12, 13, 18]; @endphp
<div class="{{ $panel }}">
    <div class="flex items-baseline justify-between gap-3">
        <p class="font-display text-lg font-bold">Tap <span x-text="need === 1 ? 'a free seat' : need + ' free seats'">a free seat</span></p>
        <p class="text-sm tabular-nums text-base-content/70" aria-live="polite"><span x-text="picked.length">0</span> of <span x-text="need">1</span> chosen</p>
    </div>
    <p class="mt-2 rounded-xl border border-warning px-3 py-2 text-sm" x-show="kind === 'booking' && pay === 'counter'">
        Paying over the counter? The seat plan opens in Manage booking once the port ticket office has taken your payment.
    </p>

    {{-- The bow is at the top --}}
    <div class="mx-auto mt-4 w-fit rounded-b-2xl rounded-t-[3.5rem] border-2 border-base-300 px-5 pb-4 pt-9">
        <div class="grid grid-cols-[repeat(2,2.5rem)_1rem_repeat(2,2.5rem)] gap-2">
            @for ($n = 1; $n <= 20; $n++)
            @if ($n % 4 === 3) <span aria-hidden="true"></span> @endif
            @if (in_array($n, $taken))
            <span class="flex size-10 items-center justify-center rounded-lg bg-base-300 text-base-content/40" role="img" aria-label="Seat {{ $n }}, taken">
                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
            </span>
            @else
            <button type="button" @click="seat({{ $n }})" :aria-pressed="picked.includes({{ $n }})" aria-label="Seat {{ $n }}"
                class="flex size-10 items-center justify-center rounded-lg border-2 text-sm font-bold tabular-nums transition duration-150 ease-out active:scale-90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                :class="picked.includes({{ $n }}) ? '-translate-y-0.5 border-primary bg-primary text-primary-content [box-shadow:0_3px_0_0_oklch(var(--bc)/.25)]' : 'border-base-300 hover:border-base-content'">{{ $n }}</button>
            @endif
            @endfor
        </div>
    </div>

    <button type="button" @click="go(step + 1)" class="{{ $advance }}">Confirm seats</button>
    <p class="mt-3 text-center text-sm text-base-content/60">On the real plan a confirmed seat cannot be changed.</p>
</div>
