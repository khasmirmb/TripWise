{{-- Find the booking: the reference and the contact email, as on Manage booking --}}
<div class="{{ $panel }}">
    <p class="font-display text-lg font-bold">Booking reference</p>
    <div class="mt-3 flex items-center gap-[3px]" role="img" :aria-label="typed ? 'Example reference ' + typed : 'Empty reference field'">
        @foreach (str_split($sample) as $i => $char)
        @if ($char === '-')
        <span class="h-0.5 w-2 shrink-0 bg-base-content/40"></span>
        @else
        <span class="flex h-9 min-w-0 flex-1 items-center justify-center rounded-md border-2 font-mono text-sm font-semibold transition duration-150 ease-out"
            :class="typed.length > {{ $i }} ? '-translate-y-0.5 border-base-content' : 'border-base-300'" x-text="typed[{{ $i }}] ?? ''"></span>
        @endif
        @endforeach
    </div>

    <p class="mt-5 font-display text-lg font-bold">Contact email</p>
    <p class="mt-2 flex h-12 items-center rounded-xl border-2 px-4 font-semibold transition-colors duration-150"
        :class="typed.length === sample.length ? 'border-base-content' : 'border-base-300 text-base-content/60'">name@email.com</p>

    <button type="button" @click="fill()"
        class="mt-4 flex h-12 w-full items-center justify-center rounded-xl border-2 border-base-300 font-semibold transition duration-150 ease-out hover:border-base-content active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Fill in an example</button>
    <button type="button" @click="go(step + 1)" class="{{ $advance }} !mt-3">Find my booking</button>
    <p class="mt-3 text-center text-sm text-base-content/60">Both must match the booking: the reference alone opens nothing.</p>
</div>
