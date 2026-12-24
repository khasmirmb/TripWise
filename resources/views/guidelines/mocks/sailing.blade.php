{{-- Choose a sailing: the departure with its classes and fares --}}
<div class="{{ $panel }}">
    <div class="flex items-end justify-between gap-4">
        @if ($at)
        <p class="font-display text-4xl font-extrabold leading-none tabular-nums">{{ $at->format('g:i') }} <span class="text-lg">{{ $at->format('A') }}</span></p>
        @endif
        <p class="text-right text-sm text-base-content/70">
            <span x-text="origin + ' to ' + dest">{{ $from }} to {{ $to }}</span>
            @if ($next) <br>{{ $next->ferries->name }}, {{ $at->format('M j') }} @endif
        </p>
    </div>

    <fieldset class="mt-4">
        <legend class="mb-2 text-sm text-base-content/60">Class</legend>
        <div class="grid gap-3 sm:grid-cols-2">
            @forelse ($fares as $i => $fare)
            <label class="{{ $option }} !items-start flex-col !gap-0">
                <input type="radio" name="guide-fare" value="{{ $i }}" x-model.number="fare" class="sr-only">
                <span class="font-semibold">{{ $fare->type }}</span>
                <span class="font-display text-xl font-bold tabular-nums">₱ {{ number_format($fare->price, 2) }}</span>
            </label>
            @empty
            <p class="text-base-content/70 sm:col-span-2">Each sailing lists its classes and fares here.</p>
            @endforelse
        </div>
    </fieldset>

    @if ($fares->isNotEmpty())
    <p class="mt-4 flex items-baseline justify-between gap-4 border-t border-dashed border-base-300 pt-4">
        <span class="text-base-content/70"><span x-text="pax">1</span> <span x-text="pax === 1 ? 'passenger' : 'passengers'">passenger</span>, <span x-text="fares[fare].type">{{ $fares[0]->type }}</span></span>
        <span class="font-display text-2xl font-extrabold tabular-nums" x-text="peso(amount)">₱ {{ number_format($fares[0]->price, 2) }}</span>
    </p>
    @endif

    <button type="button" @click="go(step + 1)" class="{{ $advance }}">Continue</button>
</div>
