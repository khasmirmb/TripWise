{{-- One edit dialog for every port of the page, filled from the data attributes of the row's Edit button. Expects $cities. --}}
<dialog id="edit-port" class="modal">
    <div class="modal-box">
        <h3 class="text-lg font-bold">Edit port</h3>
        <p class="text-sm text-base-content/70">Renaming a port also renames it on its schedules.</p>
        <form id="edit-port-form" action="{{ route('admin.port.editport') }}" method="POST" class="mt-4 space-y-4">
            @csrf
            <input type="hidden" name="id">
            <label class="form-control w-full">
                <div class="label"><span class="label-text">Name</span></div>
                <input type="text" name="name" class="input input-bordered w-full" placeholder="Port name" required maxlength="255">
            </label>
            <label class="form-control w-full">
                <div class="label"><span class="label-text">Location</span></div>
                <select name="location" class="select select-bordered w-full" required>
                    <option value="">Select location</option>
                    @foreach ($cities as $city)
                        <option value="{{ $city->city }}">{{ $city->city }}</option>
                    @endforeach
                </select>
            </label>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Update port</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

<script>
    function editPort(button) {
        const form = document.getElementById('edit-port-form');
        form.elements.namedItem('id').value = button.dataset.id;
        form.elements.namedItem('name').value = button.dataset.name;
        form.elements.namedItem('location').value = button.dataset.location;
        document.getElementById('edit-port').showModal();
    }
</script>
