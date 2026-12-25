{{-- Add an account ($account is null) or edit one. $pages: address => the roles that may open it, read from the routes --}}
@include('admin.partials.header')

    @php
        $own = $account && $account->id === auth()->id();
        $picked = $own ? $account->getRawOriginal('type') : old('type', $account?->getRawOriginal('type') ?? request('role'));
        $picked = isset(App\Models\User::ROLES[$picked]) ? (int) $picked : null;
    @endphp

    <x-bo.page :title="$account ? 'Edit account' : 'Add account'" :lede="$account ? trim($account->firstname . ' ' . $account->lastname) : 'Choose the job first. It decides which pages this person can open.'">
        <x-slot:actions>
            <a href="{{ route('admin.user') }}" class="btn btn-outline">Back to team</a>
        </x-slot:actions>
    </x-bo.page>

    @include('admin.components.flash')

    <form method="POST" enctype="multipart/form-data" action="{{ $account ? route('admin.user.edit-process', $account) : route('admin.user.add-process') }}"
        class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] xl:gap-8"
        @submit="sending = true"
        x-data="{
            role: @js($picked), was: @js($account ? $picked : null), roles: @js(collect(App\Models\User::ROLES)->map(fn ($role) => $role['label'])), sending: false, menu: [],
            allowed: @js($pages),
            {{-- An administrator's own menu holds every page, so the preview is that menu cut down to the chosen role --}}
            init() {
                this.menu = [...document.querySelectorAll('#backoffice-menu nav a')].map((a) => ({
                    url: a.getAttribute('href'),
                    label: a.querySelector('.bo-tip').textContent.trim(),
                    icon: a.querySelector('svg path').getAttribute('d'),
                }));
            },
            of(role) { return role === null ? [] : this.menu.filter((page) => (this.allowed[page.url] ?? []).includes(role)) },
            get seen() { return this.of(this.role) },
            missing(from, to) { return this.of(from).filter((page) => ! this.of(to).includes(page)).map((page) => page.label).join(', ') },
        }">
        @csrf

        <fieldset class="min-w-0 lg:col-start-1" @if ($own) aria-describedby="own-role" @endif>
            <legend class="font-display text-2xl font-extrabold tracking-tight">What is their job?</legend>
            @if ($own)
                <p id="own-role" class="mt-1 text-base-content/70">You cannot change your own role. Another administrator can do it for you.</p>
            @endif
            @error('type') <p class="mt-2 font-medium text-error">{{ $message }}</p> @enderror
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach (App\Models\User::ROLES as $key => $job)
                    <label @class(['group relative', 'cursor-pointer' => ! $own, 'opacity-50' => $own && $picked !== $key])>
                        <input type="radio" name="type" value="{{ $key }}" class="peer sr-only" x-model.number="role" @checked($picked === $key) @disabled($own) required>
                        <span class="flex h-full items-start gap-4 rounded-2xl border-2 border-base-300 bg-base-100 p-5 transition duration-150 ease-out group-hover:border-base-content/50 group-active:scale-[.98] peer-checked:-translate-y-0.5 peer-checked:!border-base-content peer-checked:[box-shadow:5px_5px_0_0_oklch(var(--bc))] peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary">
                            <span class="min-w-0 flex-1">
                                <span class="block font-display text-xl font-extrabold leading-tight">{{ $job['label'] }}</span>
                                <span class="mt-1 block text-base-content/70">{{ $job['about'] }}</span>
                            </span>
                        </span>
                        <svg class="absolute right-4 top-4 size-6 scale-50 text-primary opacity-0 transition duration-150 ease-out peer-checked:scale-100 peer-checked:opacity-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                    </label>
                @endforeach
            </div>
        </fieldset>

        {{-- Preview of the menu this role gets --}}
        <section aria-labelledby="menu-preview" class="lg:sticky lg:top-24 lg:col-start-2 lg:row-span-2 lg:row-start-1">
            <h2 id="menu-preview" class="font-display text-2xl font-extrabold tracking-tight">What they will see</h2>
            <div class="mt-4 rounded-2xl border border-base-300 bg-base-100 p-4">
                <p x-show="role === null" class="p-2 text-base-content/70">Choose a job to see its menu.</p>
                <div x-cloak x-show="role !== null">
                    <p class="px-2 pb-3" aria-live="polite"><span class="font-display text-3xl font-extrabold tabular-nums" x-text="seen.length"></span> of <span x-text="menu.length"></span> pages for <span class="font-semibold" x-text="roles[role]"></span></p>
                    <ul class="border-t border-base-300 pt-2">
                        <template x-for="page in seen" :key="page.url">
                            <li class="flex min-h-10 items-center gap-3 px-2 font-medium">
                                <svg class="size-5 shrink-0 text-primary" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" :d="page.icon" /></svg>
                                <span x-text="page.label"></span>
                            </li>
                        </template>
                    </ul>
                    @if ($account && ! $own)
                        <div x-show="role !== was" class="mt-2 space-y-1 border-t border-base-300 px-2 pt-3">
                            <p x-show="missing(role, was)"><span class="font-semibold">Gains:</span> <span x-text="missing(role, was)"></span></p>
                            <p x-show="missing(was, role)"><span class="font-semibold">Loses:</span> <span x-text="missing(was, role)"></span></p>
                        </div>
                    @endif
                </div>
            </div>
            <p x-cloak x-show="role === 1" class="mt-3 px-2 font-medium">An administrator can change every account, role, fee and rate.</p>
        </section>

        <div class="min-w-0 space-y-6 lg:col-start-1">
            <x-bo.panel title="Who they are">
                <div class="grid gap-5 sm:grid-cols-2">
                    @include('admin.users.crud.field', ['name' => 'firstname', 'label' => 'First name', 'value' => $account?->firstname])
                    @include('admin.users.crud.field', ['name' => 'lastname', 'label' => 'Last name', 'value' => $account?->lastname])
                    @include('admin.users.crud.field', ['name' => 'middlename', 'label' => 'Middle name', 'value' => $account?->middlename, 'optional' => true])
                    @include('admin.users.crud.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $account?->phone_number, 'optional' => true, 'placeholder' => '09171234567', 'hint' => '11 digits, starting with 09.'])
                    <div class="sm:col-span-2">
                        @include('admin.users.crud.field', ['name' => 'address', 'label' => 'Address', 'value' => $account?->address, 'optional' => true])
                    </div>
                    <div class="sm:col-span-2">
                        <x-bo.photo name="image" label="Photo" class="sm:max-w-xs" :current="$account?->image ? asset('profile/' . $account->image) : null" accept="image/png,image/jpeg" hint="Up to 5 MB. Without a photo, their initials are shown." />
                    </div>
                </div>
            </x-bo.panel>

            <x-bo.panel title="How they sign in">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        @include('admin.users.crud.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $account?->email])
                    </div>
                    @include('admin.users.crud.field', ['name' => 'password', 'label' => $account ? 'New password' : 'Password', 'type' => 'password', 'optional' => (bool) $account, 'hint' => $account ? 'Leave empty to keep the current one.' : 'At least 8 characters.'])
                    @include('admin.users.crud.field', ['name' => 'password_confirmation', 'label' => 'Type it again', 'type' => 'password', 'optional' => (bool) $account])
                </div>
            </x-bo.panel>

            <div class="flex flex-wrap justify-end gap-3">
                <a href="{{ route('admin.user') }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary" :disabled="sending" x-text="sending ? 'Saving' : @js($account ? 'Save changes' : 'Add account')">{{ $account ? 'Save changes' : 'Add account' }}</button>
            </div>
        </div>
    </form>

    @if ($account && ! $own)
        @php $name = trim("$account->firstname $account->lastname"); @endphp
        <x-bo.panel title="Delete this account" hint="For someone who no longer works here. To change what they can open, choose another job instead.">
            <button type="button" class="btn btn-outline btn-error" onclick="document.getElementById('delete_user').showModal()">Delete account</button>
        </x-bo.panel>

        <x-bo.dialog id="delete_user" title="Delete this account?">
            <p class="text-base-content/70"><span class="font-semibold text-base-content">{{ $name }}</span>, {{ Str::lower($account->role()['label'] ?? 'no role') }}, will no longer be able to sign in. This cannot be undone.</p>
            <form method="POST" action="{{ route('admin.user.delete', $account) }}" class="mt-6 flex flex-wrap justify-end gap-3">
                @csrf
                @method('DELETE')
                <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Keep account</button>
                <button type="submit" class="btn btn-outline btn-error">Delete account</button>
            </form>
        </x-bo.dialog>
    @endif

@include('admin.partials.footer')
