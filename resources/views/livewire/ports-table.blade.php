<div class="card bg-base-100 border border-base-300">
    <div class="p-4 border-b border-base-300">
        <label class="input input-bordered flex items-center gap-2 w-full max-w-md">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5 text-base-content/70" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
            <span class="sr-only">Search ports</span>
            <input type="search" class="grow" placeholder="Search by name or location" wire:model.live.debounce.300ms="search">
            <span class="loading loading-spinner loading-sm" wire:loading wire:target="search"></span>
        </label>
    </div>

    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Name</th>
                    <th scope="col">Location</th>
                    <th scope="col" class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($ports as $port)
                    <tr wire:key="port-{{ $port->id }}">
                        <td>{{ $ports->firstItem() + $loop->index }}</td>
                        <td class="font-semibold">{{ $port->name }}</td>
                        <td>{{ $port->location }}</td>
                        <td>
                            <div class="flex items-center justify-end gap-2">
                                {{-- The edit dialog lives in admin/ports/crud/edit-port.blade.php and is filled by editPort() --}}
                                <button type="button" class="btn btn-outline btn-sm" data-id="{{ $port->id }}" data-name="{{ $port->name }}" data-location="{{ $port->location }}" onclick="editPort(this)">Edit</button>
                                <form method="POST" action="{{ route('admin.port.delete', $port->id) }}" data-confirm="Delete the port {{ $port->name }}? This cannot be undone." onsubmit="return confirm(this.dataset.confirm)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-error btn-outline btn-sm">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="py-10 text-center text-base-content/70">
                            {{ trim($search) !== '' ? 'No ports match your search.' : 'No ports yet. Add the first one to start scheduling trips.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('livewire.fleet.pagination', ['paginator' => $ports])
</div>
