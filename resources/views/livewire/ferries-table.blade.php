<div class="card bg-base-100 border border-base-300">
    <div class="p-4 border-b border-base-300">
        <label class="input input-bordered flex items-center gap-2 w-full max-w-md">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5 text-base-content/70" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
            <span class="sr-only">Search ferries</span>
            <input type="search" class="grow" placeholder="Search by name or capacity" wire:model.live.debounce.300ms="search">
            <span class="loading loading-spinner loading-sm" wire:loading wire:target="search"></span>
        </label>
    </div>

    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Ferry</th>
                    <th scope="col">Capacity</th>
                    <th scope="col">Fares</th>
                    <th scope="col" class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($ferries as $ferry)
                    <tr wire:key="ferry-{{ $ferry->id }}">
                        <td>{{ $ferries->firstItem() + $loop->index }}</td>
                        <td>
                            <div class="flex items-center gap-3">
                                <img class="h-12 w-16 rounded object-cover" loading="lazy" src="{{ asset('ferries/' . ($ferry->image ?: 'default.png')) }}" alt="{{ $ferry->name }}">
                                <span class="font-semibold">{{ $ferry->name }}</span>
                            </div>
                        </td>
                        <td>{{ $ferry->capacity }} seats</td>
                        <td>
                            <div class="flex flex-wrap gap-1">
                                @forelse ($ferry->fares as $fare)
                                    <span class="badge badge-ghost whitespace-nowrap">{{ $fare->type }} · ₱ {{ number_format($fare->price, 2) }}</span>
                                @empty
                                    <span class="text-base-content/70">No fares</span>
                                @endforelse
                            </div>
                        </td>
                        <td>
                            <div class="flex items-center justify-end gap-2">
                                <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('read-ferry{{ $ferry->id }}').showModal()">View</button>
                                <a href="{{ route('admin.ferry.edit', ['ferry' => $ferry->id]) }}" class="btn btn-outline btn-sm">Edit</a>
                                <form method="POST" action="{{ route('admin.ferry.delete', $ferry->id) }}" data-confirm="Delete {{ $ferry->name }} and its fares? This cannot be undone." onsubmit="return confirm(this.dataset.confirm)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-error btn-outline btn-sm">Delete</button>
                                </form>
                            </div>

                            @include('admin.ferries.crud.read-ferry')
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="py-10 text-center text-base-content/70">
                            {{ trim($search) !== '' ? 'No ferries match your search.' : 'No ferries yet. Add the first one to start scheduling trips.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('livewire.fleet.pagination', ['paginator' => $ferries])
</div>
