@include('admin.partials.header')

<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <div class="breadcrumbs text-sm text-base-content/70">
            <ul>
                <li><a href="{{ route('admin.ferry') }}">Ferries</a></li>
                <li>Edit</li>
            </ul>
        </div>
        <h1 class="font-display text-2xl font-bold">Edit {{ $ferry->name }}</h1>
    </div>
</div>

@include('livewire.fleet.flash')

<div class="card bg-base-100 border border-base-300">
    <div class="card-body">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="card-title">Fares</h2>
                <p class="text-sm text-base-content/70">One fare per accommodation type. Capacity: {{ $ferry->capacity }} seats.</p>
            </div>
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('add-fare{{ $ferry->id }}').showModal()">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                Add fare
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Photos</th>
                        <th scope="col">Type</th>
                        <th scope="col">Price</th>
                        <th scope="col">Seats</th>
                        <th scope="col" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ferry->fares as $fare)
                        <tr>
                            <td>
                                <div class="flex gap-2">
                                    @foreach ([$fare->fare_image1, $fare->fare_image2, $fare->fare_image3] as $image)
                                        <img class="h-16 w-20 shrink-0 rounded object-cover" loading="lazy" src="{{ $image ? asset('ferries/' . $image) : asset('images/no_image.png') }}" alt="{{ $fare->type }} photo {{ $loop->iteration }}">
                                    @endforeach
                                </div>
                            </td>
                            <td class="font-semibold">{{ $fare->type }}</td>
                            <td class="whitespace-nowrap">₱ {{ number_format($fare->price, 2) }}</td>
                            <td>{{ $fare->seats }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-2">
                                    <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('edit-fare{{ $fare->id }}').showModal()">Edit</button>
                                    <form action="{{ route('ferry.deletefare', ['id' => $fare->id]) }}" method="POST" data-confirm="Delete the {{ $fare->type }} fare? This cannot be undone." onsubmit="return confirm(this.dataset.confirm)">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="ferry_id" value="{{ $ferry->id }}">
                                        <button type="submit" class="btn btn-error btn-outline btn-sm">Delete</button>
                                    </form>
                                </div>

                                @include('admin.ferries.fares.edit-fare')
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-base-content/70">This ferry has no fares yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('admin.ferries.fares.add-fare')

<form action="{{ route('admin.ferry.edit-process', ['ferry' => $ferry->id]) }}" method="POST" enctype="multipart/form-data" class="space-y-6">
    @csrf

    <div class="card bg-base-100 border border-base-300">
        <div class="card-body">
            <h2 class="card-title">Details</h2>
            <p class="text-sm text-base-content/70">Fields marked <span class="text-error">*</span> are required. Images: JPG or PNG, up to 5 MB. Leave an image empty to keep the current one.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Name <span class="text-error">*</span></span></div>
                    <input type="text" name="name" class="input input-bordered w-full capitalize @error('name') input-error @enderror" placeholder="MV Anata" required maxlength="255" value="{{ old('name', $ferry->name) }}">
                    @error('name') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Photo</span></div>
                    <input type="file" name="image" class="file-input file-input-bordered w-full @error('image') file-input-error @enderror" accept=".jpg,.jpeg,.png" onchange="previewImage(this, 'preview-image')">
                    @error('image') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                {{-- The column arrives with the cargo migration --}}
                @if (\App\Models\CargoRate::ready())
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Vehicle deck capacity <span class="text-error">*</span></span></div>
                        <input type="number" name="vehicle_capacity" min="0" max="65535" step="1" required class="input input-bordered w-full @error('vehicle_capacity') input-error @enderror" value="{{ old('vehicle_capacity', $ferry->vehicle_capacity) }}">
                        <div class="label"><span class="label-text-alt text-base-content/70">Vehicles one sailing can carry. Use 0 for a passenger-only ferry.</span></div>
                        @error('vehicle_capacity') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                    </label>
                @endif
                <label class="form-control w-full sm:col-span-2">
                    <div class="label"><span class="label-text">Description</span></div>
                    <textarea name="description" rows="4" class="textarea textarea-bordered w-full @error('description') textarea-error @enderror" placeholder="Route, amenities and anything passengers should know">{{ old('description', $ferry->description) }}</textarea>
                    @error('description') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
            </div>
            @php $current = asset('ferries/' . ($ferry->image ?: 'default.png')); @endphp
            <img id="preview-image" class="h-52 w-72 rounded-lg border border-base-300 object-cover" src="{{ $current }}" data-current="{{ $current }}" alt="Photo of {{ $ferry->name }}">
        </div>
    </div>

    <div class="card bg-base-100 border border-base-300">
        <div class="card-body">
            <h2 class="card-title">Deck plans</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach (['upper' => 'Upper deck', 'middle' => 'Middle deck', 'lower' => 'Lower deck'] as $deck => $label)
                    @php $current = $ferry->$deck ? asset('ferries/' . $ferry->$deck) : asset('images/no_image.png'); @endphp
                    <div class="space-y-3">
                        <label class="form-control w-full">
                            <div class="label"><span class="label-text">{{ $label }}</span></div>
                            <input type="file" name="{{ $deck }}" class="file-input file-input-bordered w-full @error($deck) file-input-error @enderror" accept=".jpg,.jpeg,.png" onchange="previewImage(this, '{{ $deck }}-preview-image')">
                            @error($deck) <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                        </label>
                        <img id="{{ $deck }}-preview-image" class="h-44 w-full rounded-lg border border-base-300 object-contain" src="{{ $current }}" data-current="{{ $current }}" alt="{{ $label }} plan of {{ $ferry->name }}">
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-2">
        <a href="{{ route('admin.ferry') }}" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary">Update ferry</button>
    </div>
</form>

<script>
    // Shows the image picked in a file input, or the saved one again when the choice is cleared
    function previewImage(input, id) {
        const image = document.getElementById(id);
        const file = input.files[0];
        if (image.src.startsWith('blob:')) URL.revokeObjectURL(image.src);
        image.src = file ? URL.createObjectURL(file) : image.dataset.current;
    }
</script>

@include('admin.partials.footer')
