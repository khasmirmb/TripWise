{{-- One confirm dialog for every destructive action of a page. A button opens it with confirmDelete(this):
       data-action   URL the DELETE request goes to
       data-title    "Delete sailing S-100121?"
       data-body     what is lost
       data-confirm  label of the red button (default "Delete")
     wire:ignore keeps the filled-in dialog as it is while the table around it re-renders. --}}
@once
    <dialog id="confirm-delete" class="modal text-left" wire:ignore>
        <div class="modal-box max-w-md">
            <h3 data-title></h3>
            <p class="mt-2 text-sm text-base-content/70" data-body></p>
            <form method="POST" class="modal-action">
                @csrf
                @method('DELETE')
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-outline btn-error" data-confirm>Delete</button>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>

    <script>
        function confirmDelete(button) {
            const dialog = document.getElementById('confirm-delete');
            dialog.querySelector('form[method="POST"]').action = button.dataset.action;
            dialog.querySelector('[data-title]').textContent = button.dataset.title;
            dialog.querySelector('[data-body]').textContent = button.dataset.body ?? 'This cannot be undone.';
            dialog.querySelector('[data-confirm]').textContent = button.dataset.confirm ?? 'Delete';
            dialog.showModal();
        }
    </script>
@endonce
