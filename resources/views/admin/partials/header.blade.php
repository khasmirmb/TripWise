{{-- Back-office shell for every role: menu, top bar, then <main>, which admin.partials.footer closes.
     Takes no variables: the "where am I" and <title> come from the navigation entry that matches the current route. --}}
@php
    $user = auth()->user();

    // Group => [[label, route, routeIs patterns, icon, ability, badge?]]. An entry shows only if the role has its ability,
    // the same key the route's `can:` middleware checks. admin.partials.sidebar draws it.
    $nav = array_filter(array_map(fn ($items) => array_values(array_filter($items, fn ($item) => $user->can($item[4]))), [
        'Terminal' => [
            ['Dashboard', 'admin.home', ['admin.home'], 'home', 'office'],
            ['Bookings', 'admin.booking', ['admin.booking*', 'admin.generate.pdf'], 'ticket', 'bookings'],
            ['Discounts','admin.discounts', ['admin.discounts*'], 'id', 'bookings', $user->can('bookings') ? \App\Models\DiscountCheck::waitingCount() : 0],
            ['Payments', 'admin.record.payment', ['admin.record.payment'], 'banknotes', 'cashier'],
        ],
        'Boarding' => [
            ['Scan tickets', 'admin.scan', ['admin.scan', 'admin.check.*'], 'barcode', 'scan'],
            ['Boarding lists', 'admin.boarding', ['admin.boarding*'], 'list', 'scan'],
            ['Vehicles and cargo', 'admin.cargo', ['admin.cargo'], 'truck', 'cargo'],
        ],
        'Fleet' => [
            ['Schedules', 'admin.schedule', ['admin.schedule*'], 'calendar', 'schedules'],
            ['Ferries', 'admin.ferry', ['admin.ferry*'], 'ship', 'fleet'],
            ['Ports', 'admin.port', ['admin.port*'], 'pin', 'fleet'],
        ],
        'Customers' => [
            ['Passengers', 'admin.record.passenger', ['admin.record.passenger'], 'users', 'passengers'],
            ['Contacts', 'admin.record.contact', ['admin.record.contact'], 'phone', 'contacts'],
            ['Messages', 'admin.message', ['admin.message*'], 'envelope', 'messages', $user->can('messages') ? \App\Models\Message::where('read', false)->count() : 0],
        ],
        'Office' => [
            ['Team and roles', 'admin.user', ['admin.user*'], 'shield', 'users'],
            ['Settings', 'admin.settings', ['admin.settings*', 'admin.update.*', 'admin.accommodation.*', 'admin.socials.*', 'admin.cargo-rate.*'], 'settings', 'settings'],
        ],
    ]));

    $here = null;

    foreach ($nav as $group => $items) {
        foreach ($items as $item) {
            if (request()->routeIs(...$item[2])) {
                $here = ['group' => $group, 'label' => $item[0], 'route' => $item[1]];
            }
        }
    }

    $app = config('app.name', 'TripWise');
    $manila = now('Asia/Manila');
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $iconButton = 'grid size-11 shrink-0 cursor-pointer place-items-center overflow-hidden rounded-xl text-base-content/70 transition duration-150 ease-out hover:bg-base-content/5 hover:text-base-content active:scale-95 ' . $focus;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $here ? $here['label'] . ' · ' : '' }}{{ $app }} back office</title>

        <link rel="icon" type="image/png" href="{{ \App\Models\Setting::logoUrl() }}">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600..800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

        {{-- Theme and menu width are set before paint so the page never jumps --}}
        <script>
            document.documentElement.dataset.theme = localStorage.getItem('color-theme') ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.toggleAttribute('data-rail', localStorage.getItem('backoffice-rail') === '1');
        </script>

        {{-- Inline page scripts use $; the Vite bundle does not ship jQuery --}}
        <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>

        @vite(['resources/css/app.css', 'resources/js/admin.js'])
        @livewireStyles
        @include('admin.partials.styles')
    </head>
    <body class="bo min-h-screen bg-base-200 font-sans text-base-content antialiased">
        <a href="#content" class="sr-only z-50 rounded-xl bg-base-100 px-4 py-2 font-semibold focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to content</a>

        @include('partials.logo-mark')

        <div class="flex min-h-screen">
            @include('admin.partials.sidebar')

            <div data-page class="flex min-w-0 flex-1 flex-col">
                <header class="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-1 border-b border-base-300 bg-base-200 px-2 sm:gap-2 sm:px-4 lg:px-6">
                    <button type="button" data-menu-toggle class="{{ $iconButton }}" aria-controls="backoffice-menu" aria-label="Menu">
                        <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" d="M4 8.5h16M4 15.5h10" /></svg>
                    </button>

                    {{-- Where am I. On a page below a menu entry the entry is the way back to its list --}}
                    <nav aria-label="Breadcrumb" class="min-w-0 flex-1">
                        <ol class="flex min-w-0 items-center gap-2 text-base">
                            @if ($here)
                                <li class="hidden shrink-0 text-base-content/60 xl:block">{{ $here['group'] }}</li>
                                <li class="hidden shrink-0 text-base-content/30 xl:block" aria-hidden="true">/</li>
                                <li class="min-w-0">
                                    @if (request()->routeIs($here['route']))
                                        <span class="block truncate font-semibold" aria-current="page">{{ $here['label'] }}</span>
                                    @else
                                        <a href="{{ route($here['route']) }}" class="group flex min-h-11 items-center gap-1.5 rounded-lg font-semibold underline decoration-transparent decoration-2 underline-offset-4 transition-colors duration-150 ease-out hover:decoration-primary {{ $focus }}">
                                            <svg class="size-4 shrink-0 transition-transform duration-150 ease-out group-hover:-translate-x-0.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m15 5-7 7 7 7" /></svg>
                                            <span class="truncate">{{ $here['label'] }}</span>
                                        </a>
                                    @endif
                                </li>
                            @else
                                <li class="truncate font-semibold">Back office</li>
                            @endif
                        </ol>
                    </nav>

                    @can('bookings')
                    {{-- Quick find goes to the bookings list, which reads ?search= --}}
                    <form action="{{ route('admin.booking') }}" method="GET" role="search" class="relative hidden md:block">
                        <label for="quick-find" class="sr-only">Find a booking</label>
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-base-content/60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
                        <input id="quick-find" type="search" name="search" maxlength="100" autocomplete="off" placeholder="Booking reference or name"
                            class="h-11 w-72 rounded-xl border-2 border-base-300 bg-base-100 pl-11 pr-11 text-base transition-colors duration-150 ease-out placeholder:text-base-content/60 hover:border-base-content/50 focus:border-base-content focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-primary xl:w-96">
                        <kbd class="pointer-events-none absolute right-3 top-1/2 grid size-6 -translate-y-1/2 place-items-center rounded-md border border-base-300 font-sans text-xs font-semibold text-base-content/60" title="Press / to search" aria-hidden="true">/</kbd>
                    </form>

                    {{-- Phones: the same form drops down from a search button --}}
                    <details class="md:hidden" data-quick-find>
                        <summary class="{{ $iconButton }} list-none [&::-webkit-details-marker]:hidden" aria-label="Find a booking">
                            <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
                        </summary>
                        <form action="{{ route('admin.booking') }}" method="GET" role="search" class="absolute inset-x-0 top-full flex gap-3 border-b border-base-300 bg-base-200 p-4">
                            <label for="quick-find-phone" class="sr-only">Find a booking</label>
                            <input id="quick-find-phone" type="search" name="search" maxlength="100" autocomplete="off" placeholder="Reference or name" class="input min-w-0 flex-1">
                            <button type="submit" class="btn btn-primary">Find</button>
                        </form>
                    </details>
                    @endcan

                    {{-- Trip times are Manila time whatever the device says, so the office clock is too --}}
                    <div class="flex shrink-0 items-baseline gap-2 px-1 sm:px-3" title="Philippine time (Manila)">
                        <span class="hidden text-base-content/60 lg:inline" data-manila-date>{{ $manila->format('D, M j') }}</span>
                        <time class="font-display text-lg font-bold tabular-nums lg:text-xl" data-manila-time>{{ $manila->format('g:i A') }}</time>
                    </div>

                    <button id="theme-toggle" type="button" class="{{ $iconButton }}" aria-label="Toggle dark mode">
                        <svg id="theme-toggle-dark-icon" class="col-start-1 row-start-1 hidden size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                        </svg>
                        <svg id="theme-toggle-light-icon" class="col-start-1 row-start-1 hidden size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                        </svg>
                    </button>
                </header>

                <main id="content" class="mx-auto w-full max-w-[110rem] flex-1 space-y-8 px-4 pb-20 pt-4 lg:px-8 lg:pt-6">
