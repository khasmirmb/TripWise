@include('admin.partials.header')

<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <div class="breadcrumbs text-sm text-base-content/70">
            <ul>
                <li><a href="{{ route('admin.ferry') }}">Ferries</a></li>
                <li>Add</li>
            </ul>
        </div>
        <h1 class="font-display text-2xl font-bold">Add ferry</h1>
    </div>
</div>

@include('livewire.fleet.flash')

<form action="{{ route('admin.ferry.add-process') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
    @csrf

    <div class="card bg-base-100 border border-base-300">
        <div class="card-body">
            <h2 class="card-title">Details</h2>
            <p class="text-sm text-base-content/70">Fields marked <span class="text-error">*</span> are required. Images: JPG or PNG, up to 5 MB.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Name <span class="text-error">*</span></span></div>
                    <input type="text" name="name" class="input input-bordered w-full capitalize @error('name') input-error @enderror" placeholder="MV Anata" required maxlength="255" value="{{ old('name') }}">
                    @error('name') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Photo</span></div>
                    <input type="file" name="image" class="file-input file-input-bordered w-full @error('image') file-input-error @enderror" accept=".jpg,.jpeg,.png" onchange="previewImage(this, 'preview-image')">
                    @error('image') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full sm:col-span-2">
                    <div class="label"><span class="label-text">Description</span></div>
                    <textarea name="description" rows="4" class="textarea textarea-bordered w-full @error('description') textarea-error @enderror" placeholder="Route, amenities and anything passengers should know">{{ old('description') }}</textarea>
                    @error('description') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
            </div>
            <img id="preview-image" class="h-52 w-72 rounded-lg border border-base-300 object-cover" alt="Preview of the ferry photo" hidden>
        </div>
    </div>

    <div class="card bg-base-100 border border-base-300">
        <div class="card-body">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="card-title">Fares <span class="text-error">*</span></h2>
                    <p class="text-sm text-base-content/70">One fare per accommodation type. The ferry capacity is the total of the seats.</p>
                </div>
                <button type="button" id="add-fare" class="btn btn-outline btn-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                    Add fare
                </button>
            </div>
            @if (old('type'))
                <p class="text-sm text-warning">Please choose the fare photos again: browsers do not keep selected files after an error.</p>
            @endif
            <div id="fare-container" class="space-y-4">
                @foreach (old('type', []) as $index => $value)
                    @include('admin.ferries.crud.fare-row', ['index' => $index])
                @endforeach
            </div>
            <template id="fare-template">
                @include('admin.ferries.crud.fare-row', ['index' => null])
            </template>
        </div>
    </div>

    <div class="card bg-base-100 border border-base-300">
        <div class="card-body">
            <h2 class="card-title">Deck plans</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach (['upper' => 'Upper deck', 'middle' => 'Middle deck', 'lower' => 'Lower deck'] as $deck => $label)
                    <div class="space-y-3">
                        <label class="form-control w-full">
                            <div class="label"><span class="label-text">{{ $label }}</span></div>
                            <input type="file" name="{{ $deck }}" class="file-input file-input-bordered w-full @error($deck) file-input-error @enderror" accept=".jpg,.jpeg,.png" onchange="previewImage(this, '{{ $deck }}-preview-image')">
                            @error($deck) <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                        </label>
                        <img id="{{ $deck }}-preview-image" class="h-44 w-full rounded-lg border border-base-300 object-contain" alt="Preview of the {{ strtolower($label) }} plan" hidden>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-2">
        <a href="{{ route('admin.ferry') }}" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary">Add ferry</button>
    </div>
</form>

<script>
    // Shows the image picked in a file input
    function previewImage(input, id) {
        const image = document.getElementById(id);
        const file = input.files[0];
        if (image.src.startsWith('blob:')) URL.revokeObjectURL(image.src);
        image.hidden = ! file;
        if (file) image.src = URL.createObjectURL(file);
    }

    // Repeatable fares: each row is a copy of the template
    const fareContainer = document.getElementById('fare-container');
    const addFare = () => fareContainer.append(document.getElementById('fare-template').content.cloneNode(true));

    document.getElementById('add-fare').addEventListener('click', addFare);
    fareContainer.addEventListener('click', (event) => {
        if (event.target.closest('[data-remove-fare]')) event.target.closest('.fare-row').remove();
    });

    // A ferry needs at least one fare, so the form starts with one
    if (! fareContainer.children.length) addFare();
</script>

@include('admin.partials.footer')
