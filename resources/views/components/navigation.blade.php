@php
    use App\Models\Setting;

    // What people come here to do, in their words: [label, what they find there, icon, address, is it the current page]
    $here = fn (string ...$patterns) => request()->routeIs(...$patterns);
    $book = ['Book a trip', 'Choose your ports, your day and your ferry.', 'calendar', route('booking.search.show'), $here('booking.search.*', 'booking.schedule*', 'booking.passenger*', 'booking.payment*')];
    $mine = ['My booking', 'See your trip, choose seats, get your e-ticket or change the date.', 'ticket', route('booking.manage.show'), $here('booking.manage.*', 'booking.seats', 'booking.rebook*')];
    $links = array_filter([
        // The board on the home page; it can be switched off under Settings
        Setting::get('show_sailings') ? ['Sailing times', 'The next ferries to leave, with prices and seats left.', 'clock', url('/') . '#sailings', false] : null,
        ['Our ferries', 'Photos, decks and seats of every ferry.', 'ferry', route('accommodation'), $here('accommodation')],
        $mine,
    ]);
    $help = [
        ['How to book', 'Every step, from search to e-ticket.', 'question', route('guide.booking'), $here('guide.booking')],
        ['Change my trip', 'Move a paid booking to another sailing.', 'swap', route('guide.rebooking'), $here('guide.rebooking')],
        ['Contact us', 'Send us a message.', 'mail', route('contact'), $here('contact')],
    ];
    $onHelp = $here('guide.*', 'contact');

    $icons = [
        'calendar' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
        'ticket' => 'M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z',
        'clock' => 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'ferry' => 'M3 14h18l-2.2 4.5H5.2L3 14ZM6.5 14v-3.5h9l2 3.5M9.5 10.5v-3H13v3M2 21.5c1.7 0 1.7-1 3.3-1s1.7 1 3.4 1 1.6-1 3.3-1 1.7 1 3.3 1 1.7-1 3.4-1 1.6 1 3.3 1',
        'question' => 'M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z',
        'swap' => 'M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5',
        'mail' => 'M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75',
        'sun' => 'M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z',
        'moon' => 'M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z',
        'menu' => 'M4 6.5h16M4 12h16M4 17.5h16',
        'close' => 'm6 6 12 12M18 6 6 18',
        'down' => 'm19.5 8.25-7.5 7.5-7.5-7.5',
    ];
    $icon = fn (string $name, string $class = 'size-6', string $more = '') => new Illuminate\Support\HtmlString(
        '<svg class="shrink-0 ' . $class . '" ' . $more . ' xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . $icons[$name] . '" /></svg>');

    $stripes = new Illuminate\Support\HtmlString('<span class="pointer-events-none absolute inset-x-2 bottom-0 flex h-1 lg:inset-x-3" aria-hidden="true">'
        . collect(['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'])->map(fn ($colour) => "<span class=\"flex-1\" style=\"background:$colour\"></span>")->implode('') . '</span>');

    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    // The page you are on: full ink and the sail stripes under it. Hovering only tints, so it never looks like "you are here"
    $link = fn (bool $current) => 'flex h-11 cursor-pointer select-none items-center gap-1.5 whitespace-nowrap rounded-xl px-3 text-base transition duration-150 ease-out hover:bg-base-content/10 active:scale-[.97] motion-reduce:transition-none ' . $focus . ' ' . ($current ? 'font-bold' : 'font-medium text-base-content/80 hover:text-base-content');
    // The one filled control in the bar: teal, with a hard ink edge that it sinks into when pressed
    $button = 'items-center justify-center whitespace-nowrap rounded-xl bg-primary font-semibold text-primary-content shadow-[3px_3px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[5px_5px_0_0_oklch(var(--bc))] active:translate-x-[3px] active:translate-y-[3px] active:shadow-none motion-reduce:transition-none ' . $focus;
    // Phone bar: an icon with its name under it
    $tab = 'relative flex h-14 flex-col items-center justify-center gap-0.5 rounded-xl px-1.5 text-xs font-semibold transition duration-150 ease-out active:scale-95 motion-reduce:transition-none ' . $focus;
@endphp

<style>
    /* darkmode.js swaps the two icons with .hidden. Here "hidden" means set below the horizon, so the swap can animate */
    #theme-toggle svg { transition: transform .5s cubic-bezier(.3, 1.3, .5, 1), opacity .2s ease-out; }
    #theme-toggle svg.hidden { display: block; opacity: 0; }
    #theme-toggle-dark-icon.hidden { transform: translate(-.9rem, 1.3rem) rotate(-70deg); }
    #theme-toggle-light-icon.hidden { transform: translate(.9rem, 1.3rem) rotate(70deg); }

    /* The help menu opens on click, tap or Enter, never on hover */
    [data-nav-help] > summary::-webkit-details-marker { display: none; }
    [data-nav-help][open] > summary svg { transform: rotate(180deg); }
    [data-nav-help][open] > div { animation: nav-drop .16s ease-out; }
    @keyframes nav-drop { from { opacity: 0; transform: translateY(-6px); } }

    /* The phone menu: a full-height sheet that slides in from the right */
    #site-menu { overscroll-behavior: contain; }
    #site-menu::backdrop { background: transparent; }
    #site-menu[open] { animation: site-menu-in .28s cubic-bezier(.2, .8, .2, 1); }
    #site-menu[data-closing] { animation: site-menu-out .18s ease-in forwards; }
    @keyframes site-menu-in { from { transform: translateX(100%); } }
    @keyframes site-menu-out { to { transform: translateX(100%); } }

    @media (prefers-reduced-motion: reduce) {
        #theme-toggle svg, #site-menu[open], [data-nav-help][open] > div { animation: none; transition: none; }
    }
</style>

<header data-site-nav class="sticky top-0 z-40 border-b border-base-300 bg-base-100">
    <a href="#page-content" class="sr-only z-50 rounded-xl bg-base-content px-5 py-3 font-semibold text-base-100 focus:not-sr-only focus:absolute focus:left-4 focus:top-2 focus:px-5 focus:py-3 {{ $focus }}">Skip to content</a>
    <nav class="mx-auto flex h-16 max-w-screen-xl items-center justify-between gap-3 px-4" aria-label="Main">
        <a href="{{ url('/') }}" class="group flex min-w-0 items-center gap-1.5 rounded-lg sm:gap-2.5 lg:mr-3 {{ $focus }}" @if (request()->is('/')) aria-current="page" @endif>
            {{-- Decorative: the name next to it is the accessible label --}}
            <svg class="size-9 shrink-0 origin-bottom sm:size-11 transition-transform duration-300 ease-out group-hover:-rotate-6 motion-reduce:transition-none" aria-hidden="true"><use href="#tripwise-mark" /></svg>
            <span class="truncate font-display text-lg font-extrabold leading-tight tracking-tight sm:text-[1.45rem]">{{ config('app.name', 'TripWise') }}</span>
        </a>

        <ul data-nav-links class="hidden h-full shrink-0 items-center gap-0.5 lg:mr-auto lg:flex">
            @foreach ($links as [$label, $about, $name, $href, $current])
                <li class="relative flex h-full items-center">
                    <a href="{{ $href }}" class="{{ $link($current) }}" @if ($current) aria-current="page" @endif>{{ $label }}</a>
                    @if ($current) {{ $stripes }} @endif
                </li>
            @endforeach
            <li class="relative flex h-full items-center">
                <details data-nav-help>
                    <summary class="list-none {{ $link($onHelp) }}">Help {{ $icon('down', 'size-4 transition-transform duration-200 ease-out motion-reduce:transition-none') }}</summary>
                    <div class="absolute left-0 top-full z-50 w-80 rounded-2xl border-2 border-base-content bg-base-100 p-2 shadow-[5px_5px_0_0_oklch(var(--bc))]">
                        <ul>
                            @foreach ($help as [$label, $about, $name, $href, $current])
                                <li>
                                    <a href="{{ $href }}" class="flex items-start gap-3 rounded-xl px-3 py-3 transition-colors duration-150 ease-out hover:bg-base-200 {{ $current ? 'bg-base-200' : '' }} {{ $focus }}" @if ($current) aria-current="page" @endif>
                                        {{ $icon($name, 'mt-0.5 size-6 text-primary') }}
                                        <span><span class="block font-semibold">{{ $label }}</span><span class="block text-sm text-base-content/70">{{ $about }}</span></span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </details>
                @if ($onHelp) {{ $stripes }} @endif
            </li>
        </ul>

        <div class="flex shrink-0 items-center gap-2">
            <button id="theme-toggle" type="button" class="hidden lg:flex {{ $link(false) }}">
                <span class="grid overflow-hidden">
                    {{ $icon('moon', 'hidden col-start-1 row-start-1 size-5', 'id="theme-toggle-dark-icon"') }}
                    {{ $icon('sun', 'hidden col-start-1 row-start-1 size-5', 'id="theme-toggle-light-icon"') }}
                </span>
                <span class="[[data-theme=dark]_&]:hidden">Dark mode</span><span class="hidden [[data-theme=dark]_&]:inline">Light mode</span>
            </button>

            {{-- Phones: finding a booking and starting one never need the menu --}}
            <a href="{{ $mine[3] }}" class="lg:hidden {{ $tab }}" @if ($mine[4]) aria-current="page" @endif>
                {{ $icon('ticket') }} {{ $mine[0] }}
                @if ($mine[4]) {{ $stripes }} @endif
            </a>
            <a href="{{ $book[3] }}" class="inline-flex h-11 px-4 text-base {{ $button }}" @if ($book[4]) aria-current="page" @endif>Book<span class="max-[430px]:sr-only">&nbsp;a trip</span></a>
            <button type="button" data-menu-open class="lg:hidden {{ $tab }}" aria-haspopup="dialog">
                {{ $icon('menu') }} Menu
            </button>
        </div>
    </nav>

{{-- Phone menu. A native modal dialog: focus stays inside it and Escape closes it --}}
<dialog id="site-menu" class="m-0 h-dvh max-h-none w-full max-w-none bg-base-100 p-0 text-base-content lg:hidden" aria-label="Menu">
    <div class="flex min-h-full flex-col">
        <div class="sticky top-0 z-10 flex h-16 shrink-0 items-center justify-between border-b border-base-300 bg-base-100 px-4">
            <p class="font-display text-2xl font-extrabold tracking-tight">Menu</p>
            <button type="button" data-menu-close autofocus class="{{ $tab }}">{{ $icon('close') }} Close</button>
        </div>

        <ul class="px-2 py-2">
            @foreach ([$book, $mine, ...array_filter($links, fn ($item) => $item !== $mine), ...$help] as [$label, $about, $name, $href, $current])
                <li class="border-b border-base-300">
                    <a href="{{ $href }}" class="flex min-h-[4.5rem] items-center gap-4 rounded-xl px-2 py-3 transition duration-150 ease-out active:scale-[.98] active:bg-base-200 motion-reduce:transition-none {{ $focus }}" @if ($current) aria-current="page" @endif>
                        {{ $icon($name, 'size-7 text-primary') }}
                        <span class="min-w-0 flex-1">
                            <span class="block font-display text-xl font-bold leading-tight">{{ $label }}</span>
                            <span class="mt-0.5 block text-[0.95rem] leading-snug text-base-content/70">{{ $about }}</span>
                        </span>
                        @if ($current) <span class="shrink-0 text-sm font-semibold text-primary">You are here</span> @endif
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="mt-auto flex flex-wrap items-center justify-between gap-x-4 px-4 pb-6">
            <button type="button" data-theme-flip class="-ml-3 {{ $link(false) }}">
                <span class="[[data-theme=dark]_&]:hidden">{{ $icon('moon', 'size-5 inline') }} Dark mode</span><span class="hidden [[data-theme=dark]_&]:inline">{{ $icon('sun', 'size-5 inline') }} Light mode</span>
            </button>
        </div>
    </div>
</dialog>

<script>
    (() => {
        const help = document.querySelector('[data-nav-help]');
        const shut = () => (help.open = false);
        document.addEventListener('click', (e) => help.contains(e.target) || shut());
        help.addEventListener('focusout', (e) => e.relatedTarget && !help.contains(e.relatedTarget) && shut());
        help.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape' || !help.open) return;
            shut();
            help.querySelector('summary').focus();
        });

        const menu = document.getElementById('site-menu');
        const closeMenu = () => (matchMedia('(prefers-reduced-motion: reduce)').matches ? menu.close() : menu.setAttribute('data-closing', ''));
        document.querySelector('[data-menu-open]').addEventListener('click', () => menu.showModal());
        menu.querySelector('[data-menu-close]').addEventListener('click', closeMenu);
        // A link to a part of this page only scrolls it, so the menu would stay open over it
        menu.addEventListener('click', (e) => e.target.closest('a[href*="#"]') && menu.close());
        menu.querySelector('[data-theme-flip]').addEventListener('click', () => document.getElementById('theme-toggle').click());
        // Escape: play the slide-out before the dialog really closes
        menu.addEventListener('cancel', (e) => {
            e.preventDefault();
            closeMenu();
        });
        menu.addEventListener('animationend', (e) => {
            if (e.target !== menu || !menu.hasAttribute('data-closing')) return;
            menu.removeAttribute('data-closing');
            menu.close();
        });
        matchMedia('(min-width: 1024px)').addEventListener('change', (e) => e.matches && menu.open && menu.close());
    })();
</script>
{{-- "Skip to content" lands here, right before the page --}}
<span id="page-content" tabindex="-1" class="outline-none"></span>
</header>

{{-- Flash messages for every public page (controllers redirect back with these keys) --}}
@if (collect(['success', 'status', 'message', 'error'])->contains(fn ($key) => session()->has($key)))
<div class="mx-auto w-full max-w-screen-xl px-4 pt-6">
    @include('partials.flash')
</div>
@endif
