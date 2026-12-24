{{-- One edit dialog for every seat of the page. It sits outside the polling deck plan (a refresh would close it)
     and is filled from the data attributes of the seat that was clicked. Expects $fares. --}}
<dialog id="edit-seat" class="modal">
    <div class="modal-box max-w-md">
        <h3>Update seat</h3>
        <p class="mt-1 text-sm text-base-content/60">Marking a seat booked takes it off sale without a passenger.</p>
        <form id="edit-seat-form" method="POST" class="mt-5 space-y-4">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Seat number</span></div>
                    <input type="text" name="seat_number" class="input w-full" required maxlength="255">
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Class</span></div>
                    <select name="class" class="select w-full" required>
                        @foreach ($fares as $fare)
                            <option value="{{ $fare->type }}">{{ $fare->type }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="form-control w-full">
                <div class="label"><span class="label-text">Status</span></div>
                <select name="seat_status" class="select w-full" required>
                    <option value="available">Available</option>
                    <option value="booked">Booked</option>
                </select>
            </label>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Update seat</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

<script>
    function editSeat(button) {
        const form = document.getElementById('edit-seat-form');
        form.action = button.dataset.action;
        form.elements.namedItem('seat_number').value = button.dataset.number;
        form.elements.namedItem('class').value = button.dataset.class;
        form.elements.namedItem('seat_status').value = button.dataset.status;
        document.getElementById('edit-seat').showModal();
    }
</script>
