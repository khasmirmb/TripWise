{{-- Back-office shell, shared by admin and staff (staff.partials.header includes this file).
     Opens <main>; admin.partials.footer closes it and renders the sidebar. Takes no variables:
     the breadcrumb and <title> come from the navigation entry that matches the current route. --}}
@php
    $user = auth()->user();
    $role = $user?->type === 'admin' ? 'admin' : 'staff';
    $admin = $role === 'admin';

    // Group => [[label, route, routeIs patterns, icon, badge?]]. The footer draws the sidebar from the same list.
    $nav = array_filter([
        'Operations' => [
            ['Dashboard', "$role.home", ["$role.home"], 'home'],
            ['Bookings', "$role.booking", ["$role.booking*", "$role.generate.pdf"], 'ticket'],
            ['Scan QR', "$role.scan.qr", ["$role.scan.*", "$role.check.*"], 'qr'],
        ],
        'Sailings' => array_merge(
            [['Schedules', "$role.schedule", ["$role.schedule*"], 'calendar']],
            $admin ? [
                ['Ferries', 'admin.ferry', ['admin.ferry*'], 'ship'],
                ['Ports', 'admin.port', ['admin.port*'], 'pin'],
            ] : []
        ),
        'Records' => [
            ['Payments', "$role.record.payment", ["$role.record.payment"], 'banknotes'],
            ['Passengers', "$role.record.passenger", ["$role.record.passenger"], 'users'],
            ['Contacts', "$role.record.contact", ["$role.record.contact"], 'phone'],
        ],
        'Team' => $admin ? [
            ['Staff', 'admin.staff', ['admin.staff*'], 'user'],
            ['Admins', 'admin.admin', ['admin.admin*'], 'shield'],
        ] : [],
        'Office' => $admin ? [
            ['Messages', 'admin.message', ['admin.message*'], 'envelope', \App\Models\Message::where('read', false)->count()],
            ['Settings', 'admin.settings', ['admin.settings*', 'admin.update.*', 'admin.accommodation.*', 'admin.socials.*', 'admin.cargo-rate.*'], 'settings'],
        ] : [],
    ]);

    // The add/edit user form belongs to whichever list the user is in; it has no list of its own
    $crumb = request()->routeIs('admin.user.*') ? ['Team', 'Users'] : null;

    foreach ($nav as $group => $items) {
        foreach ($items as $item) {
            if (request()->routeIs(...$item[2])) {
                $crumb = [$group, $item[0]];
            }
        }
    }

    // Handed to admin.partials.footer, which draws the sidebar at the end of the same page
    app()->instance('backoffice.nav', $nav);

    $manila = now('Asia/Manila');
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $iconButton = 'grid size-10 shrink-0 place-items-center overflow-hidden rounded-xl text-base-content/70 transition duration-150 ease-out hover:bg-base-200 hover:text-base-content active:scale-95 ' . $focus;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $crumb ? $crumb[1] . ' · ' : '' }}{{ config('app.name', 'TripWise') }} {{ $admin ? 'admin' : 'staff' }}</title>

        <link rel="shortcut icon" href="{{ asset('logo/tripwise.png') }}">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600..800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

        <script>document.documentElement.dataset.theme = localStorage.getItem('color-theme') ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>

        {{-- Inline page scripts use $; the Vite bundle does not ship jQuery --}}
        <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>

        @vite(['resources/css/app.css', 'resources/js/' . $role . '.js'])
        @include('admin.partials.styles')
    </head>
    <body class="bo min-h-screen bg-base-200 font-sans text-base-content antialiased">
        <a href="#content" class="sr-only z-50 rounded-xl bg-base-100 px-4 py-2 font-semibold focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to content</a>

        {{-- The brand mark: a mast, a hull and a vinta sail in the five stripe colours (same drawing as the public site) --}}
        <svg class="absolute size-0" width="0" height="0" aria-hidden="true">
            <symbol id="tripwise-mark" viewBox="0 0 32 32">
                <clipPath id="tripwise-sail"><path d="M8.5 3 27 6.5 25.2 21H8.5Z" /></clipPath>
                <g clip-path="url(#tripwise-sail)">
                    @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $i => $colour)
                    <rect x="{{ 8.5 + $i * 3.7 }}" y="0" width="3.8" height="22" fill="{{ $colour }}" />
                    @endforeach
                </g>
                <path d="M6 2h1.6v22H6zM2.5 24h27l-4.2 5.5H6.7Z" fill="currentColor" />
            </symbol>
        </svg>

        <div class="drawer lg:drawer-open">
            <input id="backoffice-drawer" type="checkbox" class="drawer-toggle" aria-label="Toggle sidebar">

            <div class="drawer-content flex min-h-screen min-w-0 flex-col">
                <header class="sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-base-300 bg-base-100 px-3 sm:px-4 lg:px-8">
                    <label for="backoffice-drawer" class="{{ $iconButton }} cursor-pointer lg:hidden" aria-label="Open menu">
                        <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>
                    </label>

                    <nav aria-label="Breadcrumb" class="min-w-0 flex-1">
                        <ol class="flex min-w-0 items-center gap-2 text-sm">
                            @if ($crumb)
                                <li class="hidden shrink-0 text-base-content/60 sm:block">{{ $crumb[0] }}</li>
                                <li class="hidden shrink-0 text-base-content/30 sm:block" aria-hidden="true">/</li>
                                <li class="truncate font-display text-lg font-bold leading-none tracking-tight" aria-current="page">{{ $crumb[1] }}</li>
                            @else
                                <li class="truncate font-display text-lg font-bold leading-none tracking-tight">{{ $admin ? 'Admin' : 'Staff' }}</li>
                            @endif
                        </ol>
                    </nav>

                    {{-- Quick find goes to the bookings list, which reads ?search= --}}
                    <form action="{{ route("$role.booking") }}" method="GET" role="search" class="relative hidden md:block">
                        <label for="quick-find" class="sr-only">Find a booking</label>
                        <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-base-content/50" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
                        <input id="quick-find" type="search" name="search" maxlength="100" autocomplete="off" placeholder="Find a booking: reference or name"
                            class="h-10 w-64 rounded-xl border border-base-300 bg-base-200 pl-9 pr-10 text-sm placeholder:text-base-content/50 transition-[width,background-color] duration-150 ease-out hover:border-base-content/30 focus:w-80 focus:border-primary focus:bg-base-100 focus:outline focus:outline-[3px] focus:outline-primary/25 xl:w-80 xl:focus:w-96">
                        <kbd class="pointer-events-none absolute right-2.5 top-1/2 grid size-5 -translate-y-1/2 place-items-center rounded-md border border-base-300 bg-base-100 font-sans text-xs text-base-content/60" aria-hidden="true">/</kbd>
                    </form>

                    {{-- Phones: the same form drops down from a search button --}}
                    <details class="md:hidden" data-quick-find>
                        <summary class="{{ $iconButton }} cursor-pointer list-none [&::-webkit-details-marker]:hidden" aria-label="Find a booking">
                            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
                        </summary>
                        <form action="{{ route("$role.booking") }}" method="GET" role="search" class="absolute inset-x-0 top-full flex gap-2 border-b border-base-300 bg-base-100 p-3">
                            <label for="quick-find-phone" class="sr-only">Find a booking</label>
                            <input id="quick-find-phone" type="search" name="search" maxlength="100" autocomplete="off" placeholder="Reference or name" class="input w-full">
                            <button type="submit" class="btn btn-primary">Find</button>
                        </form>
                    </details>

                    {{-- Trip times are Manila time whatever the device says, so the office clock is too --}}
                    <div class="hidden shrink-0 items-baseline gap-2 border-l border-base-300 pl-4 text-sm lg:flex" title="Philippine time (Manila)">
                        <span class="text-base-content/60" data-manila-date>{{ $manila->format('D, M j') }}</span>
                        <time class="font-display text-base font-bold tabular-nums" datetime="{{ $manila->toIso8601String() }}" data-manila-time>{{ $manila->format('g:i A') }}</time>
                    </div>

                    <button id="theme-toggle" type="button" class="{{ $iconButton }} relative" aria-label="Toggle dark mode">
                        <svg id="theme-toggle-dark-icon" class="absolute hidden size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                        </svg>
                        <svg id="theme-toggle-light-icon" class="absolute hidden size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                        </svg>
                    </button>
                </header>

                <main id="content" class="mx-auto w-full max-w-[96rem] space-y-6 p-4 lg:p-8">
