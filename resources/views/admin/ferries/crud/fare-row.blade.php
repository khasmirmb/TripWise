{{-- One fare of the "add ferry" form. $index is set for rows rebuilt from old() input, null for the blank template row. --}}
@php $index = $index ?? null; @endphp
<div class="fare-row rounded-lg border border-base-300 p-4">
    <div class="grid gap-4 sm:grid-cols-3">
        <label class="form-control w-full">
            <div class="label"><span class="label-text">Type <span class="text-error">*</span></span></div>
            <select name="type[]" class="select select-bordered w-full @error('type.' . $index) select-error @enderror" required>
                <option value="" disabled @selected($index === null || ! old('type.' . $index))>Choose a type</option>
                @foreach ($accommodations->sortBy('acc_type') as $accommodation)
                    <option value="{{ $accommodation->acc_type }}" @selected($index !== null && old('type.' . $index) == $accommodation->acc_type)>{{ $accommodation->acc_type }}</option>
                @endforeach
            </select>
            @error('type.' . $index) <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
        </label>
        <label class="form-control w-full">
            <div class="label"><span class="label-text">Price (₱) <span class="text-error">*</span></span></div>
            <input type="number" name="price[]" min="0" step="0.01" class="input input-bordered w-full @error('price.' . $index) input-error @enderror" placeholder="500" required value="{{ $index !== null ? old('price.' . $index) : '' }}">
            @error('price.' . $index) <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
        </label>
        <label class="form-control w-full">
            <div class="label"><span class="label-text">Seats <span class="text-error">*</span></span></div>
            <input type="number" name="seats[]" min="1" step="1" class="input input-bordered w-full @error('seats.' . $index) input-error @enderror" placeholder="30" required value="{{ $index !== null ? old('seats.' . $index) : '' }}">
            @error('seats.' . $index) <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
        </label>
        <label class="form-control w-full">
            <div class="label"><span class="label-text">Photo 1 <span class="text-error">*</span></span></div>
            <input type="file" name="fare_image1[]" class="file-input file-input-bordered w-full" accept=".jpg,.jpeg,.png" required>
        </label>
        <label class="form-control w-full">
            <div class="label"><span class="label-text">Photo 2</span></div>
            <input type="file" name="fare_image2[]" class="file-input file-input-bordered w-full" accept=".jpg,.jpeg,.png">
        </label>
        <label class="form-control w-full">
            <div class="label"><span class="label-text">Photo 3</span></div>
            <input type="file" name="fare_image3[]" class="file-input file-input-bordered w-full" accept=".jpg,.jpeg,.png">
        </label>
    </div>
    <div class="mt-3 flex justify-end">
        <button type="button" class="btn btn-ghost btn-sm text-error" data-remove-fare>Remove fare</button>
    </div>
</div>
