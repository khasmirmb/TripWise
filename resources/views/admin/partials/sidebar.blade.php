{{-- The back-office menu. Included by admin.partials.header, which provides $nav (already filtered by role), $user and $focus.
     Below 1024px it is a sheet opened from the top bar; above, <html data-rail> narrows it to icons (see admin.partials.styles). --}}
@php
    // Heroicons outline paths (the ship is the project's own ferry glyph) and, for roles with a short menu, what the page is for
    $icons = [
        'home' => ['m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25', 'Today at the terminal'],
        'ticket' => ['M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z', 'Sell, find and change tickets'],
        'id' => ['M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Zm6-10.125a1.875 1.875 0 1 1-3.75 0 1.875 1.875 0 0 1 3.75 0Zm1.294 6.336a6.721 6.721 0 0 1-3.17.789 6.721 6.721 0 0 1-3.168-.789 3.376 3.376 0 0 1 6.338 0Z', 'Look at senior, PWD and student IDs'],
        'banknotes' => ['M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z', 'What was paid and what is due'],
        'barcode' => ['M3.75 5.25v13.5M7.5 5.25v13.5M10.5 5.25v13.5M14.25 5.25v13.5M16.5 5.25v13.5M20.25 5.25v13.5', 'Check a ticket at the gate'],
        'list' => ['M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 12h.007v.008H3.75V12Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm-.375 5.25h.007v.008H3.75v-.008Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z', 'Who is on each sailing'],
        'truck' => ['M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12', 'What goes on the cargo deck'],
        'calendar' => ['M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5', 'Sailings and their seats'],
        'ship' => ['M21.63 14.66l-.41 1.86C20.51 19.72 18 22 14.38 22H9.62C6 22 3.49 19.72 2.78 16.52l-.41-1.86c-.2-.91.34-1.94 1.21-2.29L5 11.8l5.51-2.21a4.05 4.05 0 0 1 2.98 0L19 11.8l1.42.57c.87.35 1.41 1.38 1.21 2.29ZM19 11.8V8c0-1.65-1.35-3-3-3H8C6.35 5 5 6.35 5 8v3.8M14.5 5V3c0-.55-.45-1-1-1h-3c-.55 0-1 .45-1 1v2', 'Vessels, decks and fares'],
        'pin' => ['M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z', 'Where the ferries call'],
        'users' => ['M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z', 'Everyone who has booked'],
        'phone' => ['M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z', 'Who to call about a booking'],
        'envelope' => ['M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75', 'Questions from passengers'],
        'shield' => ['M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z', 'Accounts and what they may do'],
        'settings' => ['M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75', 'Fees, rates and site details'],
    ];

    // A short menu needs no headings: it gets taller entries that say what each page is for
    $rows = collect($nav)->flatten(1)->count();
    $short = $rows <= 7;
    $name = trim(ucfirst((string) $user->firstname) . ' ' . ucfirst((string) $user->lastname)) ?: $user->email;
    $initials = Str::upper(Str::substr((string) $user->firstname, 0, 1) . Str::substr((string) $user->lastname, 0, 1)) ?: Str::upper(Str::substr($user->email, 0, 1));
@endphp
<div data-menu-scrim class="fixed inset-0 z-40 hidden bg-neutral/60 lg:hidden [[data-menu-open]_&]:block"></div>

<aside id="backoffice-menu" class="bo-side flex w-72 shrink-0 flex-col border-r border-base-300 bg-base-200 max-lg:invisible max-lg:fixed max-lg:inset-y-0 max-lg:left-0 max-lg:z-50 max-lg:-translate-x-full max-lg:transition-[transform,visibility] max-lg:duration-200 max-lg:ease-out lg:sticky lg:top-0 lg:z-40 lg:h-dvh max-lg:[[data-menu-open]_&]:visible max-lg:[[data-menu-open]_&]:transition-transformmax-lg:[[data-menu-open]_&]:translate-x-0">
    <div class="flex h-16 shrink-0 items-center justify-between gap-2 px-5">
        <a href="{{ route('admin.home') }}" class="group flex items-center gap-2.5 rounded-lg {{ $focus }}" aria-label="{{ config('app.name', 'TripWise') }} dashboard">
            <svg class="size-10 shrink-0 origin-bottom transition-transform duration-300 ease-out group-hover:-rotate-6" aria-hidden="true"><use href="#tripwise-mark" /></svg>
            <span data-full class="font-display text-[1.45rem] font-extrabold leading-none tracking-tight">{{ config('app.name', 'TripWise') }}</span>
        </a>
        <button type="button" data-menu-close class="{{ $iconButton }} lg:hidden" aria-label="Close menu">
            <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" /></svg>
        </button>
    </div>

    <nav aria-label="Main navigation" style="--rows: {{ $rows }}" class="flex-1 overflow-y-auto overscroll-contain px-4 pb-6 pt-2 [scrollbar-width:none] {{ $short ? 'space-y-1.5' : 'bo-long space-y-3.5 lg:space-y-2.5 lg:pb-2 lg:pt-1' }}">
        @foreach ($nav as $group => $items)
            <div>
                @unless ($short)
                    <p data-full class="px-3 pb-1 text-sm font-semibold lg:pb-0.5 text-base-content/60" id="nav-{{ Str::slug($group) }}">{{ $group }}</p>
                @endunless
                <ul class="{{ $short ? 'space-y-1.5' : 'space-y-0.5 lg:space-y-0' }}" @unless ($short) aria-labelledby="nav-{{ Str::slug($group) }}" @endunless>
                    @foreach ($items as $item)
                        @php
                            [$label, $route, $patterns, $icon, , $badge] = array_pad($item, 6, 0);
                            $current = request()->routeIs(...$patterns);
                        @endphp
                        <li>
                            <a href="{{ route($route) }}" @if ($current) aria-current="page" @endif
                                @class([
                                    'group relative flex items-center gap-3.5 rounded-xl border-2 px-3 transition duration-150 ease-out active:scale-[.98] ' . $focus,
                                    'min-h-16 py-2 text-lg' => $short,
                                    'min-h-11 text-base' => ! $short,
                                    'border-base-content bg-base-100 font-bold [box-shadow:4px_4px_0_0_oklch(var(--bc))]' => $current,
                                    'border-transparent font-medium text-base-content/75 hover:bg-base-content/5 hover:text-base-content' => ! $current,
                                ])>
                                <svg class="size-6 shrink-0 transition-transform duration-150 ease-out group-hover:scale-110 {{ $current ? 'text-primary' : '' }}" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="{{ $current ? '2' : '1.6' }}" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$icon][0] }}" /></svg>
                                <span class="min-w-0 flex-1">
                                    <span class="bo-tip block truncate leading-tight">{{ $label }}</span>
                                    @if ($short)
                                        <span data-full class="mt-0.5 block text-sm font-normal leading-snug text-base-content/60">{{ $icons[$icon][1] }}</span>
                                    @endif
                                </span>
                                @if ($badge)
                                    <span class="bo-badge grid h-6 min-w-6 place-items-center rounded-full bg-base-content px-1.5 text-xs font-bold tabular-nums text-base-100">{{ $badge > 99 ? '99+' : $badge }}<span class="sr-only"> waiting</span></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="bo-person flex shrink-0 items-center gap-3 border-t border-base-300 p-4">
        @if ($user->image)
            <img src="{{ asset('profile/' . $user->image) }}" alt="" class="size-11 shrink-0 rounded-xl border-2 border-base-content object-cover">
        @else
            <span class="grid size-11 shrink-0 place-items-center rounded-xl border-2 border-base-content bg-base-100 font-display text-base font-extrabold" aria-hidden="true">{{ $initials }}</span>
        @endif
        <div data-full class="min-w-0 flex-1">
            <p class="truncate font-semibold leading-tight" title="{{ $user->email }}">{{ $name }}</p>
            <p class="mt-0.5 text-sm leading-tight text-base-content/60">{{ $user->role()['label'] }}</p>
        </div>
        <form action="{{ route('logout') }}" method="POST" class="shrink-0">
            @csrf
            <button type="submit" class="{{ $iconButton }}" aria-label="Sign out" title="Sign out">
                <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" /></svg>
            </button>
        </form>
    </div>
</aside>
