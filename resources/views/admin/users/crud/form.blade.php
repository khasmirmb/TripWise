{{-- Add user ($user is null) and edit user --}}
@include('admin.partials.header')

    @php
        $backRoute = $user?->type === 'admin' ? 'admin.admin' : 'admin.staff';
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="font-display text-2xl font-bold">{{ $user ? 'Edit user' : 'Add user' }}</h1>
        <div>
            <a href="{{ route($backRoute) }}" class="btn btn-ghost">Back to list</a>
        </div>
    </div>

    @include('admin.components.flash')

    <form method="POST" enctype="multipart/form-data" class="card bg-base-100 border border-base-300 max-w-4xl"
        action="{{ $user ? route('admin.user.edit-process', ['user' => $user->id, 'type' => $user->type]) : route('admin.user.add-process') }}">
        @csrf
        <div class="card-body gap-6">
            <div class="flex flex-wrap items-center gap-4">
                <div class="avatar {{ $user?->image ? '' : 'hidden' }}" id="avatar-preview-wrap">
                    <div class="size-24 rounded-full border border-base-300">
                        <img id="avatar-preview" @if ($user?->image) src="{{ asset('profile/' . $user->image) }}" @endif alt="Profile photo preview">
                    </div>
                </div>
                @unless ($user?->image)
                    <div class="avatar placeholder" id="avatar-placeholder" aria-hidden="true">
                        <div class="size-24 rounded-full bg-base-300 text-base-content">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-10" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" /></svg>
                        </div>
                    </div>
                @endunless
                <label class="form-control w-full sm:max-w-sm">
                    <div class="label"><span class="label-text">Profile photo</span></div>
                    <input type="file" name="image" accept="image/png,image/jpeg" class="file-input file-input-bordered w-full @error('image') file-input-error @enderror"
                        onchange="if (this.files[0]) { document.getElementById('avatar-preview').src = URL.createObjectURL(this.files[0]); document.getElementById('avatar-preview-wrap').classList.remove('hidden'); document.getElementById('avatar-placeholder')?.classList.add('hidden'); }" />
                    <div class="label"><span class="label-text-alt text-base-content/70">JPG or PNG, up to 5 MB.</span></div>
                    @error('image') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">First name</span></div>
                    <input type="text" name="firstname" value="{{ old('firstname', $user?->firstname) }}" required maxlength="255" autocomplete="off" class="input input-bordered w-full @error('firstname') input-error @enderror" />
                    @error('firstname') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Middle name</span><span class="label-text-alt text-base-content/70">Optional</span></div>
                    <input type="text" name="middlename" value="{{ old('middlename', $user?->middlename) }}" maxlength="255" autocomplete="off" class="input input-bordered w-full @error('middlename') input-error @enderror" />
                    @error('middlename') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Last name</span></div>
                    <input type="text" name="lastname" value="{{ old('lastname', $user?->lastname) }}" required maxlength="255" autocomplete="off" class="input input-bordered w-full @error('lastname') input-error @enderror" />
                    @error('lastname') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Email</span></div>
                    <input type="email" name="email" value="{{ old('email', $user?->email) }}" required maxlength="255" autocomplete="off" class="input input-bordered w-full @error('email') input-error @enderror" />
                    @error('email') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Phone</span><span class="label-text-alt text-base-content/70">Optional</span></div>
                    <input type="tel" name="phone" value="{{ old('phone', $user?->phone_number) }}" placeholder="09XXXXXXXXX" autocomplete="off" class="input input-bordered w-full @error('phone') input-error @enderror" />
                    @error('phone') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Address</span><span class="label-text-alt text-base-content/70">Optional</span></div>
                    <input type="text" name="address" value="{{ old('address', $user?->address) }}" maxlength="255" autocomplete="off" class="input input-bordered w-full @error('address') input-error @enderror" />
                    @error('address') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                @if ($user)
                    <div class="form-control w-full">
                        <div class="label"><span class="label-text">Role</span></div>
                        <div class="flex h-12 items-center"><span class="badge badge-ghost">{{ ucfirst($user->type) }}</span></div>
                    </div>
                @else
                    <label class="form-control w-full">
                        <div class="label"><span class="label-text">Role</span></div>
                        <select name="type" required class="select select-bordered w-full @error('type') select-error @enderror">
                            <option value="0" @selected(old('type', '0') == '0')>Staff</option>
                            <option value="1" @selected(old('type') == '1')>Admin</option>
                        </select>
                        @error('type') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                    </label>
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">{{ $user ? 'New password' : 'Password' }}</span></div>
                    <input type="password" name="password" @required(! $user) minlength="8" autocomplete="new-password" class="input input-bordered w-full @error('password') input-error @enderror" />
                    <div class="label"><span class="label-text-alt text-base-content/70">{{ $user ? 'Leave blank to keep the current password.' : 'At least 8 characters.' }}</span></div>
                    @error('password') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Confirm password</span></div>
                    <input type="password" name="password_confirmation" @required(! $user) minlength="8" autocomplete="new-password" class="input input-bordered w-full" />
                </label>
            </div>

            <div class="card-actions justify-end">
                <a href="{{ route($backRoute) }}" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $user ? 'Save changes' : 'Add user' }}</button>
            </div>
        </div>
    </form>

@include('admin.partials.footer')
