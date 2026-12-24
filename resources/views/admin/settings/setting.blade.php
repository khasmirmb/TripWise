@include('admin.partials.header')

    @php
        $logoPath = public_path('logo/tripwise.png');
        // The logo keeps its filename, so version it or the browser shows the old one after an upload
        $logoUrl = asset('logo/tripwise.png') . '?v=' . (file_exists($logoPath) ? filemtime($logoPath) : 0);
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="font-display text-2xl font-bold">Settings</h1>
    </div>

    @include('admin.components.flash')
    {{-- Accommodation forms live in dialogs that are closed after the redirect, so their errors show here --}}
    @if ($errors->has('name') || $errors->has('id'))
        <div role="alert" class="alert alert-error">
            <span>Accommodation not saved: {{ $errors->first('name') ?: $errors->first('id') }}</span>
        </div>
    @endif

    @if ($errors->cargoRate->any())
        <div role="alert" class="alert alert-error">
            <span>Rate not saved: {{ $errors->cargoRate->first() }}</span>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6">
            <section class="card bg-base-100 border border-base-300">
                <form action="{{ route('admin.update.logo') }}" method="POST" enctype="multipart/form-data" class="card-body gap-4">
                    @csrf
                    <h2 class="card-title">Website logo</h2>
                    <img class="size-28 rounded-lg border border-base-300 bg-base-200 object-contain" src="{{ $logoUrl }}" alt="Current website logo" id="logo-preview">
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">New logo</span></div>
                        <input type="file" name="picture-upload" accept="image/png" required class="file-input file-input-bordered w-full @error('picture-upload') file-input-error @enderror"
                            onchange="if (this.files[0]) document.getElementById('logo-preview').src = URL.createObjectURL(this.files[0])" />
                        <div class="label"><span class="label-text-alt text-base-content/70">PNG only, up to 2 MB.</span></div>
                        @error('picture-upload') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                    </label>
                    <div class="card-actions">
                        <button type="submit" class="btn btn-primary">Save logo</button>
                    </div>
                </form>
            </section>

            <section class="card bg-base-100 border border-base-300">
                <form action="{{ route('admin.update.fee') }}" method="POST" class="card-body gap-4">
                    @csrf
                    <h2 class="card-title">Rebooking fee</h2>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Fee per rebooking (₱)</span></div>
                        <input type="number" name="rebooking_fee" min="0" max="999999.99" step="0.01" required placeholder="0.00"
                            value="{{ old('rebooking_fee', $fee->rebooking_fee) }}" class="input input-bordered w-full @error('rebooking_fee') input-error @enderror" />
                        <div class="label"><span class="label-text-alt text-base-content/70">Charged when a passenger moves a booking to another trip.</span></div>
                        @error('rebooking_fee') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                    </label>
                    <div class="card-actions">
                        <button type="submit" class="btn btn-primary">Save fee</button>
                    </div>
                </form>
            </section>
        </div>

        <div class="space-y-6 xl:col-span-2">
            <section class="card bg-base-100 border border-base-300">
                <form action="{{ route('admin.socials.update') }}" method="POST" class="card-body gap-4">
                    @csrf
                    <div>
                        <h2 class="card-title">Social links</h2>
                        <p class="text-sm text-base-content/70">Shown in the public site footer. Each link must be a full http(s) address.</p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($socials as $name => $url)
                            <label class="form-control w-full">
                                <div class="label"><span class="label-text">{{ ucfirst($name) }}</span></div>
                                <input type="url" name="{{ $name }}" value="{{ old($name, $url) }}" required maxlength="255" placeholder="https://"
                                    class="input input-bordered w-full @error($name) input-error @enderror" />
                                @error($name) <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                            </label>
                        @endforeach
                    </div>
                    <div class="card-actions">
                        <button type="submit" class="btn btn-primary">Save links</button>
                    </div>
                </form>
            </section>

            <section class="card bg-base-100 border border-base-300">
                <div class="card-body gap-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="card-title">Accommodations</h2>
                            <p class="text-sm text-base-content/70">Seat classes offered when setting ferry fares.</p>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" onclick="add_accommodation.showModal()">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                            Add new
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">Name</th>
                                    <th scope="col" class="text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($accommodations->sortBy('acc_type') as $accommodation)
                                    <tr>
                                        <th scope="row" class="font-medium">{{ $accommodation->acc_type }}</th>
                                        <td>
                                            <div class="flex justify-end gap-2">
                                                <button type="button" class="btn btn-sm btn-outline" onclick="edit_accommodation_{{ $accommodation->id }}.showModal()">Edit</button>
                                                <button type="button" class="btn btn-sm btn-error btn-outline" onclick="delete_accommodation_{{ $accommodation->id }}.showModal()">Delete</button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="py-10 text-center text-base-content/70">No accommodations yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            @if ($cargoRates)
                <section class="card bg-base-100 border border-base-300">
                    <div class="card-body gap-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="card-title">Vehicle and cargo rates</h2>
                                <p class="text-sm text-base-content/70">What customers can bring on a sailing and its price per trip. Switch a rate off to stop offering it; past bookings keep their price.</p>
                            </div>
                            <button type="button" class="btn btn-primary btn-sm" onclick="add_cargo_rate.showModal()">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                                Add new
                            </button>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Name</th>
                                        <th scope="col">Type</th>
                                        <th scope="col">Price per trip</th>
                                        <th scope="col">Status</th>
                                        <th scope="col" class="text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($cargoRates as $rate)
                                        <tr>
                                            <th scope="row" class="font-medium">{{ $rate->name }}</th>
                                            <td>{{ ucfirst($rate->category) }}</td>
                                            <td class="whitespace-nowrap">₱ {{ number_format($rate->price, 2) }}</td>
                                            <td><span class="badge {{ $rate->is_active ? 'badge-success' : 'badge-ghost' }}">{{ $rate->is_active ? 'Offered' : 'Off' }}</span></td>
                                            <td class="text-right">
                                                <button type="button" class="btn btn-sm btn-outline" onclick="edit_cargo_rate_{{ $rate->id }}.showModal()">Edit</button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="py-10 text-center text-base-content/70">No rates yet. Customers cannot add vehicles or cargo until one is added.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            @endif
        </div>
    </div>

    @if ($cargoRates)
        <dialog id="add_cargo_rate" class="modal">
            <div class="modal-box border border-base-300">
                <h2 class="text-lg font-bold">Add vehicle or cargo rate</h2>
                <form action="{{ route('admin.cargo-rate.add') }}" method="POST" class="mt-4 space-y-4">
                    @csrf
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Type</span></div>
                        <select name="category" required class="select select-bordered w-full">
                            <option value="vehicle">Vehicle</option>
                            <option value="cargo">Cargo</option>
                        </select>
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Name</span></div>
                        <input type="text" name="name" required maxlength="255" placeholder="e.g. Motorcycle" class="input input-bordered w-full" />
                    </label>
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Price per trip (₱)</span></div>
                        <input type="number" name="price" required min="0" max="99999999.99" step="0.01" placeholder="0.00" class="input input-bordered w-full" />
                    </label>
                    <div class="modal-action">
                        <button type="button" class="btn btn-ghost" onclick="add_cargo_rate.close()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add rate</button>
                    </div>
                </form>
            </div>
            <form method="dialog" class="modal-backdrop"><button>close</button></form>
        </dialog>

        @foreach ($cargoRates as $rate)
            <dialog id="edit_cargo_rate_{{ $rate->id }}" class="modal">
                <div class="modal-box border border-base-300">
                    <h2 class="text-lg font-bold">Edit rate</h2>
                    <form action="{{ route('admin.cargo-rate.edit') }}" method="POST" class="mt-4 space-y-4">
                        @csrf
                        <input type="hidden" name="id" value="{{ $rate->id }}">
                        <label class="form-control w-full">
                            <div class="label"><span class="label-text">Name</span></div>
                            <input type="text" name="name" value="{{ $rate->name }}" required maxlength="255" class="input input-bordered w-full" />
                        </label>
                        <label class="form-control w-full">
                            <div class="label"><span class="label-text">Price per trip (₱)</span></div>
                            <input type="number" name="price" value="{{ $rate->price }}" required min="0" max="99999999.99" step="0.01" class="input input-bordered w-full" />
                        </label>
                        <label class="label cursor-pointer justify-start gap-3">
                            <input type="checkbox" name="is_active" value="1" class="toggle toggle-primary" @checked($rate->is_active) />
                            <span class="label-text">Offered to customers</span>
                        </label>
                        <div class="modal-action">
                            <button type="button" class="btn btn-ghost" onclick="edit_cargo_rate_{{ $rate->id }}.close()">Cancel</button>
                            <button type="submit" class="btn btn-primary">Save changes</button>
                        </div>
                    </form>
                </div>
                <form method="dialog" class="modal-backdrop"><button>close</button></form>
            </dialog>
        @endforeach
    @endif

    <dialog id="add_accommodation" class="modal">
        <div class="modal-box border border-base-300">
            <h2 class="text-lg font-bold">Add accommodation</h2>
            <form action="{{ route('admin.accommodation.add') }}" method="POST" class="mt-4 space-y-4">
                @csrf
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Name</span></div>
                    <input type="text" name="name" required maxlength="255" placeholder="e.g. Economy" class="input input-bordered w-full" />
                </label>
                <div class="modal-action">
                    <button type="button" class="btn btn-ghost" onclick="add_accommodation.close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add accommodation</button>
                </div>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    @foreach ($accommodations as $accommodation)
        <dialog id="edit_accommodation_{{ $accommodation->id }}" class="modal">
            <div class="modal-box border border-base-300">
                <h2 class="text-lg font-bold">Edit accommodation</h2>
                <form action="{{ route('admin.accommodation.edit') }}" method="POST" class="mt-4 space-y-4">
                    @csrf
                    <input type="hidden" name="id" value="{{ $accommodation->id }}">
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Name</span></div>
                        <input type="text" name="name" value="{{ $accommodation->acc_type }}" required maxlength="255" class="input input-bordered w-full" />
                    </label>
                    <div class="modal-action">
                        <button type="button" class="btn btn-ghost" onclick="edit_accommodation_{{ $accommodation->id }}.close()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save changes</button>
                    </div>
                </form>
            </div>
            <form method="dialog" class="modal-backdrop"><button>close</button></form>
        </dialog>

        <dialog id="delete_accommodation_{{ $accommodation->id }}" class="modal">
            <div class="modal-box border border-base-300">
                <h2 class="text-lg font-bold">Delete accommodation</h2>
                <p class="mt-2 text-base-content/70">Delete <span class="font-semibold text-base-content">{{ $accommodation->acc_type }}</span>? This cannot be undone.</p>
                <form method="POST" action="{{ route('admin.accommodation.delete', $accommodation->id) }}" class="modal-action">
                    @csrf
                    @method('DELETE')
                    <button type="button" class="btn btn-ghost" onclick="delete_accommodation_{{ $accommodation->id }}.close()">Cancel</button>
                    <button type="submit" class="btn btn-error">Delete</button>
                </form>
            </div>
            <form method="dialog" class="modal-backdrop"><button>close</button></form>
        </dialog>
    @endforeach

@include('admin.partials.footer')
