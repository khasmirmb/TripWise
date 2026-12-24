{{-- Choose the new sailing: the real upcoming sailings of the same vessel on the same route --}}
<div class="{{ $panel }}">
    @if ($at)
    <p class="text-sm text-base-content/60">Current sailing</p>
    <p class="font-semibold text-base-content/60 line-through decoration-2">{{ $at->format($when) }}</p>
    @endif

    <fieldset class="mt-4">
        <legend class="mb-2 font-display text-lg font-bold">Move to</legend>
        <div class="space-y-2">
            @forelse ($others as $i => $other)
            <label class="{{ $option }}">
                <input type="radio" name="guide-sail" value="{{ $i }}" x-model.number="sail" class="peer sr-only">
                <span class="flex size-5 shrink-0 items-center justify-center rounded-full border-2 border-base-300 peer-checked:border-primary peer-checked:[&>span]:opacity-100" aria-hidden="true"><span class="size-2.5 rounded-full bg-primary opacity-0 transition-opacity duration-150"></span></span>
                <span class="flex-1">
                    <span class="block font-display text-lg font-bold leading-tight">{{ $other->format('D, M j') }}</span>
                    <span class="block text-sm text-base-content/70">{{ $from }} to {{ $to }}</span>
                </span>
                <span class="font-display text-lg font-bold tabular-nums">{{ $other->format('g:i A') }}</span>
            </label>
            @empty
            <p class="text-base-content/70">The other sailings of the same vessel on your route are listed here.</p>
            @endforelse
        </div>
    </fieldset>

    <p class="mt-3 text-sm text-base-content/70">@if ($next) {{ $next->ferries->name }} again. @endif Your passengers and class stay the same.</p>
    <button type="button" @click="go(step + 1)" class="{{ $advance }}">Continue</button>
</div>
