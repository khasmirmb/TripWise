{{-- Add fare dialog. Expects $ferry and $accommodations. --}}
<dialog id="add-fare{{ $ferry->id }}" class="modal">
    <div class="modal-box w-11/12 max-w-2xl">
        <h3 class="text-lg font-bold">Add fare</h3>
        <p class="text-sm text-base-content/70">Fields marked <span class="text-error">*</span> are required. Photos: JPG or PNG, up to 5 MB.</p>
        <form action="{{ route('ferry.addfare') }}" method="POST" enctype="multipart/form-data" class="mt-4">
            @csrf
            <input type="hidden" name="ferry_id" value="{{ $ferry->id }}">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Type <span class="text-error">*</span></span></div>
                    <select name="type" class="select select-bordered w-full" required>
                        <option value="" disabled selected>Choose a type</option>
                        @foreach ($accommodations->sortBy('acc_type') as $accommodation)
                            <option value="{{ $accommodation->acc_type }}">{{ $accommodation->acc_type }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Price (₱) <span class="text-error">*</span></span></div>
                    <input type="number" name="price" min="0" step="0.01" class="input input-bordered w-full" placeholder="500" required>
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Seats <span class="text-error">*</span></span></div>
                    <input type="number" name="seats" min="1" step="1" class="input input-bordered w-full" placeholder="50" required>
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Photo 1 <span class="text-error">*</span></span></div>
                    <input type="file" name="fare_image1" class="file-input file-input-bordered w-full" accept=".jpg,.jpeg,.png" required>
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Photo 2</span></div>
                    <input type="file" name="fare_image2" class="file-input file-input-bordered w-full" accept=".jpg,.jpeg,.png">
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Photo 3</span></div>
                    <input type="file" name="fare_image3" class="file-input file-input-bordered w-full" accept=".jpg,.jpeg,.png">
                </label>
            </div>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Add fare</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>
