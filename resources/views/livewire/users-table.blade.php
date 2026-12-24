<section class="overflow-hidden rounded-2xl border border-base-300 bg-base-100" aria-label="{{ $role === 'admin' ? 'Admins' : 'Staff' }}">
    <div class="flex flex-wrap items-center gap-3 border-b border-base-300 p-4">
        @include('admin.components.search', ['placeholder' => 'Name, email or phone'])
        <span wire:loading class="loading loading-spinner loading-sm text-primary" role="status" aria-label="Loading"></span>
        <p class="ml-auto text-sm text-base-content/60"><span class="font-semibold tabular-nums text-base-content">{{ number_format($users->total()) }}</span> {{ Str::plural($role === 'admin' ? 'admin' : 'staff member', $users->total()) }}</p>
    </div>

    @if ($users->isEmpty())
        @if ($search !== '')
            @include('admin.components.empty', ['title' => 'No one matches', 'text' => 'Try part of the name, the email or the phone number.', 'action' => 'Clear search', 'click' => "\$set('search', '')"])
        @else
            @include('admin.components.empty', ['title' => $role === 'admin' ? 'No admins yet' : 'No staff yet', 'text' => 'Staff can take bookings and scan tickets. Admins can also change schedules, ferries and settings.', 'action' => 'Add a user', 'href' => route('admin.user.add')])
        @endif
    @else
        <div class="overflow-x-auto transition-opacity duration-150" wire:loading.class="opacity-50">
            <table class="bo-stack table">
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Phone</th>
                        <th scope="col">Address</th>
                        <th scope="col">Added</th>
                        <th scope="col" class="text-right"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr wire:key="user-{{ $user->id }}">
                            <td>
                                <div class="flex items-center gap-3">
                                    @if ($user->image)
                                        <img src="{{ asset('profile/' . $user->image) }}" alt="" class="size-10 shrink-0 rounded-full border border-base-300 object-cover">
                                    @else
                                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-base-200 text-sm font-semibold text-base-content/70" aria-hidden="true">{{ strtoupper(substr($user->firstname, 0, 1) . substr($user->lastname, 0, 1)) }}</span>
                                    @endif
                                    <div class="min-w-0">
                                        <p class="flex items-center gap-2 font-semibold">
                                            {{ ucfirst($user->firstname) . " " . ucfirst(substr($user->middlename, 0, 1)) . " " . ucfirst($user->lastname) }}
                                            @if ($user->id === auth()->id())
                                                <span class="rounded-full border border-base-300 bg-base-200 px-2 py-px text-xs font-semibold">You</span>
                                            @endif
                                        </p>
                                        <p class="break-all text-sm text-base-content/60">{{ $user->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Phone" class="whitespace-nowrap">
                                @if ($user->phone_number)
                                    {{ $user->phone_number }}
                                @else
                                    <span class="text-base-content/50">Not set</span>
                                @endif
                            </td>
                            <td data-label="Address">
                                @if ($user->address)
                                    {{ $user->address }}
                                @else
                                    <span class="text-base-content/50">Not set</span>
                                @endif
                            </td>
                            <td data-label="Added" class="whitespace-nowrap text-base-content/70">{{ $user->created_at?->format('M j, Y') }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('admin.user.edit', ['user' => $user->id]) }}" class="btn btn-outline btn-sm">Edit</a>
                                    {{-- Hidden for your own account; AdminUserController::deleteUser is the real guard.
                                         The confirm dialog lives on the page (admin.users.index), outside this component. --}}
                                    @if ($user->id !== auth()->id())
                                        <button type="button" class="tooltip tooltip-left grid size-9 place-items-center rounded-lg text-error transition-colors duration-150 hover:bg-error/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-error"
                                            data-tip="Delete" aria-label="Delete {{ $user->firstname }} {{ $user->lastname }}"
                                            data-action="{{ route('admin.user.delete', ['user' => $user->id]) }}" data-name="{{ $user->firstname }} {{ $user->lastname }}"
                                            onclick="confirmUserDelete(this)">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" /></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @include('livewire.fleet.pagination', ['paginator' => $users])
</section>
