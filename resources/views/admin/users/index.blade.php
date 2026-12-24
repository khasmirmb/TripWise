{{-- Staff and admin lists. $role: 'staff' | 'admin' --}}
@include('admin.partials.header')

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="font-display text-3xl font-bold tracking-tight">{{ $role === 'admin' ? 'Admins' : 'Staff' }}</h1>
            <p class="mt-1 text-base-content/60">{{ $role === 'admin' ? 'Admins run the whole back office, settings included.' : 'Staff take bookings, manage seats and scan tickets.' }}</p>
        </div>
        <a href="{{ route('admin.user.add') }}" class="btn btn-primary">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
            Add user
        </a>
    </div>

    <nav class="bo-seg" aria-label="Role">
        <a href="{{ route('admin.staff') }}" @if ($role !== 'admin') aria-current="page" @endif>Staff</a>
        <a href="{{ route('admin.admin') }}" @if ($role === 'admin') aria-current="page" @endif>Admins</a>
    </nav>

    @include('admin.components.flash')

    <livewire:users-table :role="$role" />

    {{-- One confirm dialog for every row: the delete button hands it the user's name and delete URL --}}
    <dialog id="delete_user" class="modal">
        <div class="modal-box">
            <h2>Delete this user?</h2>
            <p class="mt-2 text-base-content/70"><span class="font-semibold text-base-content" data-user-name></span> will no longer be able to sign in. This cannot be undone.</p>
            <form method="POST" class="modal-action">
                @csrf
                @method('DELETE')
                <button type="button" class="btn btn-ghost" onclick="delete_user.close()">Cancel</button>
                <button type="submit" class="btn btn-error">Delete user</button>
            </form>
        </div>
        <form method="dialog" class="modal-backdrop"><button>close</button></form>
    </dialog>
    <script>
        function confirmUserDelete(button) {
            const dialog = document.getElementById('delete_user');
            dialog.querySelector('[data-user-name]').textContent = button.dataset.name;
            dialog.querySelector('form[method="POST"]').action = button.dataset.action;
            dialog.showModal();
        }
    </script>

@include('admin.partials.footer')
