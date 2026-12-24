{{-- Add port dialog. Expects $cities. --}}
<dialog id="add-port" class="modal">
    <div class="modal-box">
        <h3 class="text-lg font-bold">Add port</h3>
        <form action="{{ route('admin.port.addport') }}" method="POST" class="mt-4 space-y-4">
            @csrf
            <label class="form-control w-full">
                <div class="label"><span class="label-text">Name</span></div>
                <input type="text" name="name" class="input input-bordered w-full" placeholder="Port name" required maxlength="255" value="{{ old('id') ? '' : old('name') }}">
            </label>
            <label class="form-control w-full">
                <div class="label"><span class="label-text">Location</span></div>
                <select name="location" class="select select-bordered w-full" required>
                    <option value="">Select location</option>
                    @foreach ($cities as $city)
                        <option value="{{ $city->city }}" @selected(! old('id') && old('location') == $city->city)>{{ $city->city }}</option>
                    @endforeach
                </select>
            </label>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Add port</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

{{-- A rejected "add" (it posts no id, unlike an edit) reopens the dialog with what was typed --}}
@if ($errors->any() && ! old('id'))
    <script>document.getElementById('add-port').showModal();</script>
@endif
