{{-- One class and its fare, inside x-bo.deck-designer (uses its Alpine scope). Expects $class, one entry of `classes` from AdminFerryController::form().
     A class that is not on the ship is a disabled fieldset, so nothing of it is posted; its photos stay chosen if it comes back. --}}
@php $key = $class['key']; $name = "fares[{$key}]"; @endphp
<fieldset class="min-w-0 border-t border-base-300 py-7" @disabled(! $class['on']) :disabled="! classes[{{ $key }}].on" x-show="classes[{{ $key }}].on" @if (! $class['on']) x-cloak @endif>
    <legend class="sr-only">{{ $class['type'] }}</legend>
    <input type="hidden" name="{{ $name }}[id]" value="{{ $class['id'] }}">
    <input type="hidden" name="{{ $name }}[type]" value="{{ $class['type'] }}">

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] lg:gap-10">
        <div class="space-y-5">
            <div>
                <h3 class="font-display text-2xl font-extrabold tracking-tight">{{ $class['type'] }}</h3>
                <p class="mt-1 text-sm text-base-content/70">
                    New sailings sell <span class="font-semibold tabular-nums text-base-content" x-text="seatsOf({{ $key }})">{{ $class['seats'] }}</span> seats<span x-show="{{ $class['id'] ? 'true' : 'false' }} && seatsOf({{ $key }}) !== {{ (int) $class['seats'] }}" x-cloak>, now {{ $class['seats'] }}</span>.
                </p>
            </div>

            <x-bo.number name="{{ $name }}[price]" label="Fare per passenger" prefix="₱" :min="0" step="0.01" :value="$class['price']" required />
            @foreach (['id', 'type'] as $field)
                @error("fares.{$key}.{$field}") <p class="text-sm font-medium text-error">{{ $message }}</p> @enderror
            @endforeach

            @if ($class['locked'])
                <p class="text-sm text-base-content/70">{{ $class['locked'] }}</p>
            @else
                <button type="button" class="btn btn-outline btn-error" @click="removeClass({{ $key }})">Take {{ $class['type'] }} off this ferry</button>
            @endif
        </div>

        <div class="space-y-3">
            <div>
                <p class="font-semibold">Photos of {{ $class['type'] }}</p>
                <p class="text-sm text-base-content/70">Up to three. Passengers see them next to the fare. JPG or PNG, up to 5 MB each.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach ($class['photos'] as $photo)
                    <x-bo.photo name="{{ $name }}[photo{{ $loop->iteration }}]" label="Photo {{ $loop->iteration }}" :current="$photo ? asset('ferries/' . $photo) : null" accept=".jpg,.jpeg,.png" />
                @endforeach
            </div>
        </div>
    </div>
</fieldset>

@if ($class['id'])
    <input type="hidden" name="remove[]" value="{{ $class['id'] }}" @disabled($class['on']) :disabled="classes[{{ $key }}].on">
@endif
