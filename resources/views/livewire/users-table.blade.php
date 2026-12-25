@php
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $noRole = ['key' => null, 'label' => 'No role', 'about' => 'Cannot open anything until a job is chosen', 'can' => []];
@endphp
<section aria-label="Team">
    {{-- Press a job to see only that one, press it again for all --}}
    <div class="grid grid-cols-2 gap-3 xl:grid-cols-4 xl:gap-4" role="group" aria-label="Show one job">
        @foreach (App\Models\User::ROLES as $type => $job)
            @php $on = $picked === $type; @endphp
            <button type="button" wire:key="tile-{{ $type }}" wire:click="$set('role', '{{ $on ? '' : $type }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                class="flex min-h-16 items-center gap-2.5 rounded-2xl border-2 bg-base-100 px-3 py-2 text-left transition duration-150 ease-out active:scale-[.98] sm:gap-4 sm:px-5 {{ $focus }} {{ $on ? 'border-base-content -translate-y-0.5 [box-shadow:4px_4px_0_0_oklch(var(--bc))]' : 'border-base-300 hover:border-base-content/50' }}">
                <span class="font-display text-3xl font-extrabold tabular-nums {{ $counts->has($type) ? '' : 'text-base-content/60' }}">{{ $counts->get($type, 0) }}</span>
                <span class="min-w-0 text-sm font-semibold leading-tight sm:text-base">{{ $job['label'] }}</span>
            </button>
        @endforeach
    </div>

    <div class="bo-bar mt-4">
        <label for="team-search" class="sr-only">Find a person</label>
        <input id="team-search" type="search" wire:model.live.debounce.300ms="search" maxlength="100" placeholder="Name, email or phone" class="input w-full sm:w-96">
        <p class="text-base-content/70" role="status"><span class="font-display text-2xl font-extrabold tabular-nums text-base-content">{{ $users->total() }}</span> {{ Str::plural('person', $users->total()) }}</p>
        @if ($search !== '' || $picked !== null)
            <button type="button" wire:click="clear" class="btn btn-outline">Show everyone</button>
        @endif
        <span wire:loading.delay class="loading loading-spinner loading-sm text-primary" aria-hidden="true"></span>
    </div>

    <div class="mt-2 space-y-8 transition-opacity duration-150" wire:loading.class="opacity-60" data-list>
        @if ($groups->isEmpty())
            <x-bo.empty title="Nobody matches" text="Try part of the name, the email or the phone number." />
        @endif

        @foreach ($groups as $type => $crew)
            @php $job = App\Models\User::ROLES[$type] ?? $noRole; @endphp
            <section wire:key="role-{{ $type }}" aria-labelledby="role-{{ $type }}">
                <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                    <div class="min-w-0">
                        <h2 id="role-{{ $type }}" class="font-display text-2xl font-extrabold leading-tight tracking-tight">{{ $job['label'] }}</h2>
                        <p class="text-base-content/70">{{ $job['about'] }}.</p>
                    </div>
                    @if ($job['key'])
                        <a href="{{ route('admin.user.add', ['role' => $type]) }}" class="btn btn-outline">Add {{ $job['key'] === 'admin' ? 'an' : 'a' }} {{ Str::lower($job['label']) }}</a>
                    @endif
                </div>

                @if ($job['key'])
                    <details wire:key="can-{{ $type }}-{{ $picked === null ? 'all' : 'one' }}" class="group/can mt-1" wire:ignore.self @if ($picked !== null) open @endif>
                        <summary class="flex min-h-11 w-fit cursor-pointer list-none items-center gap-1.5 rounded-lg font-semibold underline decoration-base-content/30 decoration-2 underline-offset-4 hover:decoration-base-content [&::-webkit-details-marker]:hidden {{ $focus }}">
                            What this job can do
                            <svg class="size-4 transition-transform duration-150 ease-out group-open/can:rotate-180" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                        </summary>
                        <ul class="grid gap-x-8 gap-y-2 pb-2 pt-1 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($job['key'] === 'admin' ? ['Open and change everything, including accounts and roles'] : array_intersect_key(App\Models\User::ABILITIES, array_flip($job['can'])) as $can)
                                <li class="flex gap-3">
                                    <svg class="mt-0.5 size-5 shrink-0 text-primary" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                                    {{ $can }}
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif

                @if ($crew->isEmpty())
                    <p class="mt-3 rounded-2xl border-2 border-dashed border-base-content/20 px-5 py-6 text-base-content/70">Nobody has this job yet.</p>
                @else
                    <ul class="bo-rows mt-3">
                        @foreach ($crew as $user)
                            @php $name = trim("$user->firstname $user->lastname"); @endphp
                            <li wire:key="user-{{ $user->id }}">
                                <div class="bo-row group/person grid-cols-[2.75rem_minmax(0,1fr)_1.25rem] md:grid-cols-[2.75rem_minmax(0,1fr)_minmax(0,1.2fr)_9rem_1.25rem]">
                                    @if ($user->image)
                                        <img src="{{ asset('profile/' . $user->image) }}" alt="" class="size-11 rounded-xl object-cover max-md:row-span-2">
                                    @else
                                        <span class="grid size-11 place-items-center rounded-xl border border-base-300 bg-base-200 font-display font-extrabold max-md:row-span-2" aria-hidden="true">{{ Str::upper(Str::substr($user->firstname, 0, 1) . Str::substr($user->lastname, 0, 1)) }}</span>
                                    @endif
                                    <p class="truncate font-semibold">
                                        {{-- The whole row opens the account; the contact links sit above it --}}
                                        <a href="{{ route('admin.user.edit', $user) }}" class="after:absolute after:inset-0 after:rounded-[.9375rem] focus-visible:outline-none focus-visible:after:outline focus-visible:after:outline-2 focus-visible:after:outline-primary" aria-label="Edit {{ $name }}">{{ $name }}</a>
                                        @if ($user->id === auth()->id())
                                            <span class="ml-1 rounded-md border border-base-content px-1.5 text-xs font-semibold">You</span>
                                        @endif
                                    </p>
                                    <a href="mailto:{{ $user->email }}" class="relative z-10 w-fit max-w-full truncate text-base-content/70 underline-offset-4 hover:text-base-content hover:underline max-md:col-start-2 max-md:row-start-2 max-md:text-sm {{ $focus }}">{{ $user->email }}</a>
                                    @if ($user->phone_number)
                                        <a href="tel:{{ $user->phone_number }}" class="relative z-10 w-fit tabular-nums text-base-content/70 underline-offset-4 hover:text-base-content hover:underline max-md:hidden {{ $focus }}">{{ $user->phone_number }}</a>
                                    @else
                                        <span class="text-base-content/60 max-md:hidden">No phone</span>
                                    @endif
                                    <svg class="size-5 text-base-content/60 transition-transform duration-150 ease-out group-hover/person:translate-x-0.5 max-md:col-start-3 max-md:row-span-2 max-md:row-start-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach

        @include('livewire.fleet.pagination', ['paginator' => $users])
    </div>
</section>
