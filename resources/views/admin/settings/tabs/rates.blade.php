{{-- Price board for vehicles and cargo. One dialog adds and edits --}}
@php
    use App\Models\BookingCargo;
    use App\Models\CargoRate;

    // Deck spaces and weights come with a later migration
    $limits = CargoRate::hasLimits();
    $new = ['id' => null, 'category' => 'vehicle', 'name' => '', 'price' => '', 'is_active' => true, 'deck_spaces' => 1, 'weight_kg' => 0, 'wheels' => 4, 'needs_plate' => true, 'note' => '', 'max_quantity' => CargoRate::MAX_PER_RATE];

    // A dialog that failed validation opens again with what was typed
    $retry = $errors->cargoRate->any()
        ? ['id' => old('id'), 'category' => old('category', 'vehicle'), 'name' => old('name'), 'price' => old('price'), 'is_active' => (bool) old('is_active'), 'deck_spaces' => old('deck_spaces', 1), 'weight_kg' => old('weight_kg', 0), 'wheels' => old('wheels', 4), 'needs_plate' => (bool) old('needs_plate'), 'note' => old('note'), 'max_quantity' => old('max_quantity')]
        : null;
@endphp
<div x-data="{
    blank: @js($new),
    rate: @js($retry ?? $new),
    open() { document.getElementById('rate-dialog').showModal() },
}" @if ($retry) x-init="$nextTick(() => open())" @endif>
    <div class="flex flex-wrap items-center gap-3">
        @if ($cargoRates->isEmpty())
            <form method="POST" action="{{ route('admin.cargo-rate.starter') }}">
                @csrf
                <button type="submit" class="btn btn-primary">Add the usual list</button>
            </form>
        @endif
        <button type="button" class="btn btn-outline" x-on:click="rate = { ...blank }; open()">Add a rate</button>
        @if ($cargoRates->isEmpty())
            <p class="text-sm text-base-content/70">2-wheeler, 3-wheeler, 4-wheeler, truck, boxes and sacks, with example prices you can edit.</p>
        @endif
    </div>

    <div class="mt-5 grid items-start gap-6 2xl:grid-cols-2">
        @foreach (CargoRate::CATEGORIES as $category => $label)
            @php $list = $cargoRates[$category] ?? collect(); @endphp
            <section class="min-w-0">
                <h3 class="mb-3 font-display text-xl font-bold">{{ $label }}</h3>
                @if ($list->isEmpty())
                    <p class="rounded-2xl border-2 border-dashed border-base-300 p-5 text-base-content/70">None yet, so customers cannot add {{ $category === 'vehicle' ? 'a vehicle' : 'cargo' }} to a trip.</p>
                @elseif (! $list->contains('is_active', true))
                    <p class="mb-3 font-semibold">All off, so customers cannot add {{ $category === 'vehicle' ? 'a vehicle' : 'cargo' }} to a trip.</p>
                @endif
                @if ($list->isNotEmpty())
                    <ul class="bo-rows">
                        @foreach ($list->sortBy(fn ($rate) => $rate->wheels()) as $rate)
                            <li class="flex items-center gap-2 py-1.5 pl-4 pr-2">
                                <div class="flex min-w-0 flex-1 flex-wrap items-baseline justify-between gap-x-4 {{ $rate->is_active ? '' : 'text-base-content/60' }}">
                                    <p class="min-w-0 break-words font-semibold">{{ $rate->name }}
                                        @if ($rate->type()) <span class="ml-1 whitespace-nowrap rounded-md border-2 border-base-content/25 px-1.5 text-sm">{{ $rate->type() }}</span> @endif
                                        @if ($limits)
                                            <span class="block text-sm font-normal tabular-nums text-base-content/70">{{ collect([
                                                $category === 'vehicle' ? BookingCargo::amount($rate->deck_spaces) . ' deck ' . ($rate->deck_spaces == 1 ? 'space' : 'spaces') : null,
                                                $rate->weight_kg > 0 ? BookingCargo::amount($rate->weight_kg) . ' kg' : 'no weight set',
                                                "up to {$rate->most()} per booking",
                                                $category === 'vehicle' && ! $rate->needsPlate() ? 'no plate number' : null,
                                                $rate->note,
                                            ])->filter()->join(', ') }}</span>
                                        @endif
                                    </p>
                                    <p class="font-display text-lg font-extrabold tabular-nums tracking-tight">{{ $peso($rate->price) }}</p>
                                </div>
                                <form action="{{ route('admin.cargo-rate.edit') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $rate->id }}">
                                    @unless ($rate->is_active) <input type="hidden" name="is_active" value="1"> @endunless
                                    <button type="submit" role="switch" aria-checked="{{ $rate->is_active ? 'true' : 'false' }}" aria-label="Offer {{ $rate->name }} to customers"
                                        class="group flex min-h-11 items-center gap-2 rounded-xl px-2 text-sm font-semibold transition duration-150 ease-out hover:bg-base-200 {{ $focus }}">
                                        <span class="flex h-7 w-12 items-center rounded-full border-2 px-0.5 transition-colors duration-150 {{ $rate->is_active ? 'justify-end border-primary bg-primary' : 'border-base-content/40 bg-base-200' }}" aria-hidden="true"><span class="size-5 rounded-full transition-transform duration-150 group-active:scale-90 {{ $rate->is_active ? 'bg-primary-content' : 'bg-base-content/50' }}"></span></span>
                                        <span class="hidden w-14 text-left sm:block">{{ $rate->is_active ? 'Offered' : 'Off' }}</span>
                                    </button>
                                </form>
                                <button type="button" class="btn btn-outline" aria-label="Edit {{ $rate->name }}"
                                    x-on:click="rate = @js(['deck_spaces' => $rate->deck_spaces ?: 1, 'weight_kg' => $rate->weight_kg ?? 0, 'wheels' => $rate->wheels() ?? 4, 'needs_plate' => $rate->needsPlate(), 'note' => $rate->note ?? '', 'max_quantity' => $rate->most()] + $rate->only('id', 'category', 'name', 'price', 'is_active')); open()">Edit</button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>

    <x-bo.dialog id="rate-dialog" title="Vehicle or cargo rate">
        <form method="POST" action="{{ route('admin.cargo-rate.add') }}" :action="rate.id ? @js(route('admin.cargo-rate.edit')) : @js(route('admin.cargo-rate.add'))" class="space-y-5">
            @csrf
            @if ($errors->cargoRate->any())
                <p role="alert" class="font-medium text-error">{{ $errors->cargoRate->first() }}</p>
            @endif
            <input type="hidden" name="id" :value="rate.id">
            <x-bo.segmented name="category" label="Type" :options="['vehicle' => 'Vehicle', 'cargo' => 'Cargo']" x-model="rate.category" />
            <div>
                <label for="rate-name" class="{{ $field }}">Name</label>
                <input id="rate-name" type="text" name="name" x-model="rate.name" required maxlength="80" placeholder="Such as Motorcycle" class="input w-full">
            </div>
            <x-bo.number name="price" label="Price per trip" min="0.01" max="99999999.99" step="0.01" prefix="₱" required x-model="rate.price" />
            @if ($limits)
                <div x-show="rate.category === 'vehicle'" class="space-y-3">
                    <p class="{{ $field }}">Kind of vehicle</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ([2, 3, 4, 6, 8, 10] as $wheels)
                            <button type="button" x-on:click="rate.wheels = {{ $wheels }}" :aria-pressed="+rate.wheels === {{ $wheels }}"
                                :class="+rate.wheels === {{ $wheels }} ? 'border-primary bg-primary text-primary-content' : 'border-base-content/25 hover:border-base-content'"
                                class="min-h-11 rounded-xl border-2 px-3 font-semibold transition-colors duration-150 {{ $focus }}">{{ $wheels }}-wheeler</button>
                        @endforeach
                    </div>
                    <x-bo.number name="wheels" label="Or type how many wheels" min="1" max="30" step="1" required x-model="rate.wheels" />
                    <input type="hidden" name="needs_plate" value="0">
                    <label class="flex min-h-11 cursor-pointer items-center gap-3 font-semibold">
                        <input type="checkbox" name="needs_plate" value="1" x-model="rate.needs_plate" class="toggle toggle-primary"> Ask for the plate number
                    </label>
                </div>
                <x-bo.number name="deck_spaces" label="Deck spaces" min="0.25" max="20" step="0.25" hint="A car takes 1, a motorcycle about 0.5, a truck 2." required x-show="rate.category === 'vehicle'" x-model="rate.deck_spaces" />
                <x-bo.number name="weight_kg" label="Weight of one (kg)" min="0" max="100000" step="1" hint="Counts toward what the ferry can carry. 0 means not weighed." required x-model="rate.weight_kg" />
                <x-bo.number name="max_quantity" label="Most in one booking" :min="1" :max="CargoRate::MAX_PER_BOOKING" step="1" required x-model="rate.max_quantity" />
                <div>
                    <label for="rate-note" class="{{ $field }}">Note for customers (optional)</label>
                    <input id="rate-note" type="text" name="note" x-model="rate.note" maxlength="120" placeholder="Such as Up to 150 cc" class="input w-full">
                </div>
            @endif
            <label x-show="rate.id" class="flex min-h-11 cursor-pointer items-center gap-3 font-semibold">
                <input type="checkbox" name="is_active" value="1" x-model="rate.is_active" class="toggle toggle-primary"> Offered to customers
            </label>
            <div class="modal-action">
                <button type="submit" form="rate-delete" x-show="rate.id" class="btn btn-outline mr-auto text-error">Delete</button>
                <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary" x-text="rate.id ? 'Save rate' : 'Add rate'">Save rate</button>
            </div>
        </form>
        <form id="rate-delete" method="POST" :action="@js(url('/admin/settings/cargo-rate')) + '/' + rate.id" x-on:submit="confirm('Delete ' + rate.name + '? Bookings that carry it keep it.') || $event.preventDefault()">
            @csrf
            @method('DELETE')
        </form>
    </x-bo.dialog>
</div>
