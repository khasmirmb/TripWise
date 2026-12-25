{{-- The ferry form, for a new ferry and (through edit-ferry, which passes $ferry) for a saved one. Expects $classes, $drawing and $touched. --}}
@php
    $ferry ??= null;
    // A class longer than the drawing can show keeps its seats as long as nobody draws
    $shown = preg_match_all('/[a-z]/', implode('', array_merge(...array_column($drawing['decks'], 'rows'))));
    $saved = array_sum(array_column($classes, 'seats'));
@endphp
@include('admin.partials.header')

<x-bo.page :title="$ferry ? 'Edit ' . $ferry->name : 'Add a ferry'" :lede="$ferry ? 'Change the vessel, draw on its decks and set its fares. Nothing changes until you save.' : 'Describe the vessel, then draw its decks seat by seat. Passengers see the same ship on the Vessels page.'">
    <x-slot:actions>
        <a href="{{ route('admin.ferry') }}" class="btn btn-outline">Back to ferries</a>
    </x-slot:actions>
</x-bo.page>

@include('livewire.fleet.flash')
@if ($errors->any())
    <p class="text-sm font-medium">Please choose any new photos again: browsers do not keep selected files after an error.</p>
@endif

<form action="{{ $ferry ? route('admin.ferry.edit-process', ['ferry' => $ferry->id]) : route('admin.ferry.add-process') }}" method="POST" enctype="multipart/form-data" class="space-y-10">
    @csrf

    <section class="grid gap-6 lg:grid-cols-2 lg:gap-10" aria-label="The vessel">
        <x-bo.photo name="image" label="Vessel photo" :current="$ferry?->image ? asset('ferries/' . $ferry->image) : null" accept=".jpg,.jpeg,.png" hint="JPG or PNG, up to 5 MB. A wide shot of the whole ship works best." />

        <div class="space-y-5">
            <label class="form-control w-full">
                <span class="label"><span class="label-text">Name</span></span>
                <input type="text" name="name" class="input w-full font-display text-xl font-bold @error('name') input-error @enderror" placeholder="MV Anata" required maxlength="255" value="{{ old('name', $ferry?->name) }}">
                @error('name') <span class="mt-1 text-sm text-error">{{ $message }}</span> @enderror
            </label>
            <label class="form-control w-full">
                <span class="label"><span class="label-text">Description</span></span>
                <textarea name="description" rows="5" maxlength="5000" class="textarea w-full @error('description') textarea-error @enderror" placeholder="Route, amenities and anything passengers should know">{{ old('description', $ferry?->description) }}</textarea>
                @error('description') <span class="mt-1 text-sm text-error">{{ $message }}</span> @enderror
            </label>
        </div>
    </section>

    <x-bo.deck-designer :classes="$classes" :drawing="$drawing" :vehicles="$vehicles" :touched="$touched">
        @foreach (['drawing', 'fares'] as $field)
            @error($field) <p class="font-medium text-error">{{ $message }}</p> @enderror
        @endforeach
        @if (! $touched && $shown < $saved)
            <p x-show="! touched">This ferry has {{ $saved }} seats and the drawing can show {{ $shown }} of them. Leave the drawing as it is to keep them all.</p>
        @endif

        @include('admin.ferries.crud.cargo-space')

        <section aria-label="Classes and fares">
            <h2 class="mb-5 font-display text-3xl font-extrabold tracking-tight">Classes and fares</h2>
            @foreach ($classes as $class)
                @include('admin.ferries.crud.fare-row')
            @endforeach
        </section>
    </x-bo.deck-designer>

    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-base-300 pt-6">
        <a href="{{ route('admin.ferry') }}" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary">{{ $ferry ? 'Save changes' : 'Add ferry' }}</button>
    </div>
</form>

@include('admin.partials.footer')
