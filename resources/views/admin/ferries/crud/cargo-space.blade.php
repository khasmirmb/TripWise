{{-- "Vehicles and cargo" on the ferry form: the weight limits, inside x-bo.deck-designer. The cargo deck itself is
     drawn in the ship; this uses the designer's `vehicles` (that deck, or undefined) and `spaces`.
     Expects $ferry (null for a new one). Fields: App\Services\CargoSpace::rules(). --}}
@error('vehicle_deck') <p role="alert" class="rounded-xl border border-error px-4 py-3 font-medium text-error">{{ $message }}</p> @enderror
@if (\App\Models\CargoRate::ready() && \App\Models\CargoRate::hasLimits())
<section x-data="cargoLimits(@js(['kinds' => \App\Services\CargoSpace::kinds(), 'deckKg' => old('deck_max_kg', $ferry?->deck_max_kg), 'eachKg' => old('vehicle_max_kg', $ferry?->vehicle_max_kg)]))" aria-labelledby="cargo-space-title">
    <h2 id="cargo-space-title" class="font-display text-3xl font-extrabold tracking-tight">Vehicles and cargo</h2>
    <p class="mb-5 mt-1 max-w-2xl text-base-content/70">How much this ferry may carry. Booking stops by itself when a sailing is full or too heavy.</p>

    <div class="grid gap-6 lg:grid-cols-2">
        <fieldset class="rounded-3xl border border-base-300 bg-base-100 p-5 sm:p-6" x-show="vehicles">
            <legend class="float-left mb-4 w-full font-display text-xl font-bold">Cargo Deck limits</legend>
            <div class="clear-both grid gap-5 sm:grid-cols-2">
                <x-bo.number name="deck_max_kg" label="All vehicles together, kg" :min="1" :max="4000000" :value="$ferry?->deck_max_kg" placeholder="No limit" hint="Leave empty for no limit." x-model="deckKg" />
                <x-bo.number name="vehicle_max_kg" label="Heaviest single vehicle, kg" :min="1" :max="4000000" :value="$ferry?->vehicle_max_kg" placeholder="No limit" hint="Heavier kinds cannot be booked." x-model="eachKg" />
            </div>
            <p class="mt-5 border-t border-base-300 pt-4" x-show="example" aria-live="polite">Room for <span class="font-semibold" x-text="example"></span></p>
        </fieldset>
        <fieldset class="rounded-3xl border border-base-300 bg-base-100 p-5 sm:p-6">
            <legend class="float-left mb-4 w-full font-display text-xl font-bold">Cargo hold limits</legend>
            <div class="clear-both grid gap-5 sm:grid-cols-2">
                <x-bo.number name="hold_max_items" label="Boxes, sacks and other items" :min="1" :max="4000000" :value="$ferry?->hold_max_items" placeholder="No limit" hint="Leave empty for no limit." />
                <x-bo.number name="hold_max_kg" label="Weight of all cargo, kg" :min="1" :max="4000000" :value="$ferry?->hold_max_kg" placeholder="No limit" hint="What each kind weighs is under Settings." />
            </div>
        </fieldset>
    </div>
</section>

<script>
    window.cargoLimits = (seed) => ({
        ...seed,

        // The same sum as CargoSpace::example()
        fits(kind, spaces, kg) {
            if (+this.eachKg && kind.kg > +this.eachKg) return 0;
            return Math.max(0, Math.min(Math.floor(spaces / kind.spaces), kg === null || ! kind.kg ? Infinity : Math.floor(kg / kind.kg)));
        },
        get example() {
            const [car, large] = this.kinds;
            const kg = +this.deckKg || null;
            const cars = car ? this.fits(car, this.spaces, kg) : 0;
            if (! cars) return '';
            const say = (count, kind) => `${count} ${count === 1 ? kind.one : kind.many}`;
            const half = Math.floor(cars / 2);
            const larges = large ? this.fits(large, this.spaces - half, kg === null ? null : kg - half * car.kg) : 0;
            return `about ${say(cars, car)}${half && larges ? `, or ${say(half, car)} and ${say(larges, large)}` : ''}`;
        },
    });
</script>
@endif
