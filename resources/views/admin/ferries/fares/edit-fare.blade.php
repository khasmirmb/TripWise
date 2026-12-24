{{-- Edit fare dialog. Expects $ferry and $fare. --}}
<dialog id="edit-fare{{ $fare->id }}" class="modal text-left">
    <div class="modal-box w-11/12 max-w-2xl">
        <h3 class="text-lg font-bold">Edit {{ $fare->type }} fare</h3>
        <p class="text-sm text-base-content/70">Leave a photo empty to keep the current one.</p>
        <form action="{{ route('ferry.editfare') }}" method="POST" enctype="multipart/form-data" class="mt-4">
            @csrf
            <input type="hidden" name="ferry_id" value="{{ $ferry->id }}">
            <input type="hidden" name="id" value="{{ $fare->id }}">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Type <span class="text-error">*</span></span></div>
                    <select name="type" class="select select-bordered w-full" required>
                        @foreach (['Economy', 'Aircon', 'Tourist', 'Business', 'Cabin', 'Suite'] as $type)
                            <option value="{{ $type }}" @selected($fare->type == $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Price (₱) <span class="text-error">*</span></span></div>
                    <input type="number" name="price" min="0" step="0.01" class="input input-bordered w-full" placeholder="500" required value="{{ $fare->price }}">
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Seats <span class="text-error">*</span></span></div>
                    <input type="number" name="seats" min="1" step="1" class="input input-bordered w-full" placeholder="50" required value="{{ $fare->seats }}">
                </label>
                @foreach ([1, 2, 3] as $number)
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Photo {{ $number }}</span></div>
                        <input type="file" name="fare_image{{ $number }}" class="file-input file-input-bordered w-full" accept=".jpg,.jpeg,.png">
                    </label>
                @endforeach
            </div>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Update fare</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>
