{{-- Vehicles and cargo for the trip search form: fields cargo[<rate id>][quantity] and cargo[<rate id>][details].
     Renders nothing until the cargo migration has been run. --}}
@php
    $cargoRates = \App\Models\CargoRate::ready()
        ? \App\Models\CargoRate::where('is_active', true)->orderBy('price')->get()->groupBy('category')
        : collect();
    $cargoOld = collect(old('cargo', []))->map(fn ($line) => (int) data_get($line, 'quantity'));
    $cargoPerBooking = \App\Models\CargoRate::MAX_PER_BOOKING;
@endphp

@if ($cargoRates->isNotEmpty())
    {{-- wire:ignore: the block keeps its own state when a surrounding Livewire component re-renders --}}
    <details wire:ignore class="group rounded-2xl border border-base-300 bg-base-100"
        x-data="{ q: @js($cargoRates->flatten()->mapWithKeys(fn ($rate) => [$rate->id => $cargoOld[$rate->id] ?? 0])), get total() { return Object.values(this.q).reduce((sum, n) => sum + (+n || 0), 0) } }"
        @if ($cargoOld->sum() || $errors->has('cargo') || $errors->has('cargo.*')) open @endif>
        <summary class="flex cursor-pointer list-none items-center gap-3 rounded-2xl p-4 transition-colors duration-150 ease-out hover:bg-base-200 group-open:rounded-b-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transition-none sm:p-5 [&::-webkit-details-marker]:hidden">
            <span class="hidden size-11 shrink-0 place-items-center rounded-xl border border-base-300 bg-base-200 sm:grid">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" /></svg>
            </span>
            <span class="min-w-0 flex-1">
                <span class="block font-display text-lg font-bold leading-tight">Bringing a vehicle or cargo?</span>
                <span class="block text-sm text-base-content/70">Pick a 2-wheeler, 4-wheeler or truck, or add boxes and sacks.</span>
            </span>
            <span x-show="total" style="display: none" class="shrink-0 rounded-lg bg-primary px-2.5 py-1 text-sm font-semibold tabular-nums text-primary-content"><span x-text="total"></span><span class="max-sm:sr-only"> added</span></span>
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5 shrink-0 transition-transform duration-150 ease-out group-open:rotate-180 motion-reduce:transition-none" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
        </summary>

        <div class="grid gap-x-10 gap-y-6 border-t border-base-300 p-4 sm:p-5 lg:grid-cols-2">
            @error('cargo')
                <p role="alert" class="text-sm font-medium text-error lg:col-span-2">{{ $message }}</p>
            @enderror

            @foreach (\App\Models\CargoRate::CATEGORIES as $category => $label)
                @continue(empty($cargoRates[$category]))
                <fieldset class="min-w-0">
                    <legend class="font-display font-bold">{{ $label }}</legend>
                    {{-- Vehicles by wheels, the way the port tells them apart; loose cargo is one group without a heading --}}
                    @foreach ($cargoRates[$category]->groupBy(fn ($rate) => $rate->wheels() ?? 0)->sortKeys() as $wheels => $kinds)
                    @if ($wheels)
                    <p class="mt-4 flex items-center gap-2.5 text-sm font-semibold">
                        <span class="flex gap-1" aria-hidden="true">@for ($i = 0; $i < min($wheels, 12); $i++)<span class="size-3 rounded-full border-[3px] border-base-content"></span>@endfor</span>
                        {{ $kinds->first()->type() }}
                    </p>
                    @endif
                    <ul class="mt-1 divide-y divide-base-300">
                        @foreach ($kinds as $rate)
                            <li class="py-3">
                                <div class="flex items-center justify-between gap-3">
                                    <label for="cargo-{{ $rate->id }}" class="min-w-0">
                                        <span class="block font-medium">{{ $rate->name }}</span>
                                        <span class="block text-sm tabular-nums text-base-content/70">₱ {{ number_format($rate->price, 2) }} per trip</span>
                                        @if ($rate->note) <span class="block text-sm text-base-content/70">{{ $rate->note }}</span> @endif
                                    </label>

                                    {{-- Stepper. Without JavaScript the two buttons stay hidden and the number is typed. --}}
                                    <div class="flex shrink-0 items-center rounded-xl border-2 border-base-content bg-base-100 shadow-[0_3px_0_0_oklch(var(--bc))] transition-colors duration-150 ease-out motion-reduce:transition-none"
                                        x-bind:class="q[{{ $rate->id }}] > 0 && '!border-primary !shadow-[0_3px_0_0_oklch(var(--p))]'">
                                        <button type="button" x-show="true" style="display: none" aria-label="One fewer: {{ $rate->name }}"
                                            x-on:click="q[{{ $rate->id }}] = Math.max(0, (+q[{{ $rate->id }}] || 0) - 1)" x-bind:disabled="!(q[{{ $rate->id }}] > 0)"
                                            class="grid size-11 place-items-center rounded-l-[0.6rem] transition duration-150 ease-out enabled:hover:bg-base-200 enabled:active:scale-90 disabled:opacity-25 motion-reduce:transform-none motion-reduce:transition-none">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14" /></svg>
                                        </button>
                                        <input id="cargo-{{ $rate->id }}" type="number" inputmode="numeric" name="cargo[{{ $rate->id }}][quantity]" min="0" max="{{ $rate->most() }}"
                                            value="{{ $cargoOld[$rate->id] ?? 0 }}" x-model.number="q[{{ $rate->id }}]"
                                            x-bind:class="q[{{ $rate->id }}] > 0 && 'text-primary'"
                                            class="h-11 w-10 bg-transparent text-center font-display text-lg font-bold tabular-nums outline-none [appearance:textfield] focus-visible:bg-base-200 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                        <button type="button" x-show="true" style="display: none" aria-label="One more: {{ $rate->name }}"
                                            x-on:click="q[{{ $rate->id }}] = (+q[{{ $rate->id }}] || 0) + 1" x-bind:disabled="q[{{ $rate->id }}] >= {{ $rate->most() }} || total >= {{ $cargoPerBooking }}"
                                            class="grid size-11 place-items-center rounded-r-[0.6rem] transition duration-150 ease-out enabled:hover:bg-base-200 enabled:active:scale-90 disabled:opacity-25 motion-reduce:transform-none motion-reduce:transition-none">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                                        </button>
                                    </div>
                                </div>

                                <label x-show="q[{{ $rate->id }}] > 0" class="mt-3 block">
                                    <span class="sr-only">{{ $rate->needsPlate() ? 'Plate number' : 'Description' }} for {{ $rate->name }}</span>
                                    <input type="text" name="cargo[{{ $rate->id }}][details]" maxlength="120" value="{{ old("cargo.{$rate->id}.details") }}"
                                        placeholder="{{ $rate->needsPlate() ? 'Plate number, e.g. ABC 1234' : 'What is it? (optional)' }}"
                                        @if ($rate->needsPlate()) x-bind:required="q[{{ $rate->id }}] > 0" @endif
                                        class="w-full rounded-xl border bg-base-200 px-3 py-2.5 text-sm outline-none transition-colors duration-150 ease-out placeholder:text-base-content/50 focus:border-primary focus:bg-base-100 motion-reduce:transition-none {{ $errors->has("cargo.{$rate->id}.details") ? 'border-error' : 'border-base-300' }}">
                                    @error("cargo.{$rate->id}.details")
                                        <span class="mt-1 block text-sm text-error">{{ $message }}</span>
                                    @enderror
                                </label>
                                @if ($category === 'cargo' && \App\Models\CargoRate::hasLimits())
                                    <label x-show="q[{{ $rate->id }}] > 0" class="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm">
                                        <span>Total weight in kg, if you know it<span class="sr-only"> for {{ $rate->name }}</span></span>
                                        <input type="text" inputmode="numeric" name="cargo[{{ $rate->id }}][kg]" maxlength="6" pattern="[0-9]*" value="{{ old("cargo.{$rate->id}.kg") }}"
                                            @if ($rate->weight_kg) x-bind:placeholder="(+q[{{ $rate->id }}] || 1) * {{ $rate->weight_kg }}" @endif
                                            class="w-28 rounded-xl border bg-base-200 px-3 py-2.5 text-right tabular-nums outline-none transition-colors duration-150 ease-out placeholder:text-base-content/50 focus:border-primary focus:bg-base-100 motion-reduce:transition-none {{ $errors->has("cargo.{$rate->id}.kg") ? 'border-error' : 'border-base-300' }}">
                                        @error("cargo.{$rate->id}.kg")
                                            <span class="block w-full text-error">{{ $message }}</span>
                                        @enderror
                                    </label>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @endforeach
                </fieldset>
            @endforeach

            <p class="text-sm text-base-content/70 lg:col-span-2">
                Up to {{ $cargoPerBooking }} items in one booking.
                On a round trip they travel, and are charged, both ways.
            </p>
        </div>
    </details>
@elseif (\App\Models\CargoRate::ready())
    {{-- No rate on sale yet: say where to go instead of hiding the question --}}
    <p class="rounded-2xl border border-base-300 bg-base-100 p-4 sm:p-5">
        <span class="block font-display text-lg font-bold leading-tight">Bringing a vehicle or cargo?</span>
        <span class="block text-sm text-base-content/70">It cannot be booked online yet. Ask at the port ticket counter.</span>
    </p>
@endif
