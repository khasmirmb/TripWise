@php
    // [label, route name, route patterns that mark it as the current section]
    $navLinks = [
        ['Manage booking', 'booking.manage.show', ['booking.manage.*', 'booking.seats', 'booking.rebook*']],
        ['Vessels', 'accommodation', ['accommodation']],
        ['Contact', 'contact', ['contact']],
    ];
    $guideLinks = [
        ['Booking guide', 'guide.booking'],
        ['Rebooking guide', 'guide.rebooking'],
    ];
    $onBooking = request()->routeIs('booking.search.*', 'booking.schedule*', 'booking.passenger*', 'booking.payment*');
    $onGuides = request()->routeIs('guide.*');
    $vinta = ['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'];

    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $link = fn (bool $current) => 'flex items-center px-3.5 text-[0.95rem] font-medium transition-colors duration-150 ease-out ' . $focus . ' ' . ($current ? 'text-base-content' : 'text-base-content/60 hover:text-base-content');
    // The one filled control in the bar: teal, with a hard ink edge that it sinks into when pressed
    $book = 'items-center justify-center rounded-xl bg-primary font-semibold text-primary-content shadow-[3px_3px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[5px_5px_0_0_oklch(var(--bc))] active:translate-x-[3px] active:translate-y-[3px] active:shadow-none motion-reduce:transition-none ' . $focus;
    $iconButton = 'grid size-10 place-items-center overflow-hidden rounded-xl text-base-content/70 transition duration-150 ease-out hover:bg-base-content/5 hover:text-base-content active:scale-95 ' . $focus;
@endphp

<style>
    /* Over the home hero the bar is clear until the page scrolls; everywhere else it is the solid bar the server renders.
       Keyed on the hero's own data-nav-over attribute, and only when nothing (a flash message) sits between the two. */
    [data-site-nav]:has(+ main > [data-nav-over]:first-child):not([data-scrolled]) { background-color: transparent; border-color: transparent; }
    [data-site-nav] + main > [data-nav-over]:first-child { margin-top: -4rem; padding-top: 4rem; }

    /* darkmode.js swaps the two icons with .hidden. Here "hidden" means set below the horizon, so the swap can animate */
    #theme-toggle svg { transition: transform .5s cubic-bezier(.3, 1.3, .5, 1), opacity .2s ease-out; }
    #theme-toggle svg.hidden { display: block; opacity: 0; }
    #theme-toggle-dark-icon.hidden { transform: translate(-.9rem, 1.3rem) rotate(-70deg); }
    #theme-toggle-light-icon.hidden { transform: translate(.9rem, 1.3rem) rotate(70deg); }

    /* The phone menu: a full-height sheet that slides in from the right */
    #site-menu { overscroll-behavior: contain; }
    #site-menu::backdrop { background: transparent; }
    #site-menu[open] { animation: site-menu-in .32s cubic-bezier(.2, .8, .2, 1); }
    #site-menu[open] [data-menu-row] { animation: site-menu-row .4s cubic-bezier(.2, .8, .2, 1) both; animation-delay: calc(var(--i) * 45ms + 90ms); }
    #site-menu[data-closing] { animation: site-menu-out .2s ease-in forwards; }
    @keyframes site-menu-in { from { transform: translateX(100%); } }
    @keyframes site-menu-out { to { transform: translateX(100%); } }
    @keyframes site-menu-row { from { transform: translateX(2rem); opacity: 0; } }

    @media (prefers-reduced-motion: reduce) {
        #theme-toggle svg, #site-menu[open], #site-menu[open] [data-menu-row] { animation: none; transition: none; }
    }
</style>

<header data-site-nav class="sticky top-0 z-40 border-b border-base-300 bg-base-100 transition-colors duration-200 ease-out">
    <nav class="mx-auto flex h-16 max-w-screen-xl items-center gap-4 px-4 lg:gap-8" aria-label="Main">
        <a href="{{ url('/') }}" class="group flex shrink-0 items-center gap-2.5 rounded-lg {{ $focus }}">
            {{-- Decorative: the name next to it is the accessible label --}}
            <svg class="size-8 origin-bottom transition-transform duration-300 ease-out group-hover:-rotate-6 motion-reduce:transition-none" aria-hidden="true"><use href="#tripwise-mark" /></svg>
            <span class="font-display text-[1.45rem] font-extrabold leading-none tracking-tight">{{ config('app.name', 'TripWise') }}</span>
        </a>

        {{-- The striped marker under the links slides to whatever is hovered and rests under the current page --}}
        <ul data-nav-links class="relative hidden h-full items-stretch lg:flex">
            @foreach ($navLinks as [$label, $name, $patterns])
                <li data-nav-item class="flex"><a href="{{ route($name) }}" class="{{ $link(request()->routeIs(...$patterns)) }}" @if (request()->routeIs(...$patterns)) aria-current="page" @endif>{{ $label }}</a></li>
            @endforeach
            <li data-nav-item class="group relative flex">
                {{-- Opens on hover and on keyboard focus (focus-within), so it needs no script --}}
                <button type="button" class="{{ $link($onGuides) }} gap-1" aria-haspopup="true" @if ($onGuides) aria-current="page" @endif>
                    Guides
                    <svg class="size-4 transition-transform duration-200 ease-out group-focus-within:rotate-180 group-hover:rotate-180" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>
                <div class="invisible absolute left-0 top-full z-50 w-56 translate-y-1 pt-2 opacity-0 transition duration-150 ease-out group-focus-within:visible group-focus-within:translate-y-0 group-focus-within:opacity-100 group-hover:visible group-hover:translate-y-0 group-hover:opacity-100">
                    <ul class="rounded-xl border border-base-300 bg-base-100 p-1.5">
                        @foreach ($guideLinks as [$label, $name])
                            <li><a href="{{ route($name) }}" class="block rounded-lg px-3 py-2.5 text-[0.95rem] font-medium text-base-content/70 transition-colors duration-150 hover:bg-base-content/5 hover:text-base-content {{ $focus }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </div>
            </li>
            <li data-nav-marker class="pointer-events-none absolute bottom-0 left-0 flex h-[3px] w-10 opacity-0 transition-[transform,width,opacity] duration-300 ease-out motion-reduce:transition-none" aria-hidden="true">
                @foreach ($vinta as $colour)
                <span class="flex-1" style="background:{{ $colour }}"></span>
                @endforeach
            </li>
        </ul>

        <div class="ml-auto flex items-center gap-2 sm:gap-3">
            <button id="theme-toggle" type="button" class="{{ $iconButton }}" aria-label="Toggle dark mode">
                <svg id="theme-toggle-dark-icon" class="hidden col-start-1 row-start-1 size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                </svg>
                <svg id="theme-toggle-light-icon" class="hidden col-start-1 row-start-1 size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                </svg>
            </button>

            <a href="{{ route('booking.search.show') }}" class="hidden h-10 px-4 text-sm sm:inline-flex {{ $book }}" @if ($onBooking) aria-current="page" @endif>Book a trip</a>

            <button type="button" data-menu-open class="{{ $iconButton }} lg:hidden" aria-label="Open menu" aria-haspopup="dialog">
                <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" d="M4 8.5h16M4 15.5h10" />
                </svg>
            </button>
        </div>
    </nav>

{{-- Phone menu. A native modal dialog: focus stays inside it and Escape closes it.
     It and the script live inside the header so the header is still the element right before <main> (see the style rule above) --}}
<dialog id="site-menu" class="m-0 h-dvh max-h-none w-full max-w-none bg-base-100 p-0 text-base-content lg:hidden" aria-label="Menu">
    <div class="flex h-full flex-col">
        <div class="flex h-1.5 shrink-0" aria-hidden="true">
            @foreach ($vinta as $colour)
            <span class="flex-1" style="background:{{ $colour }}"></span>
            @endforeach
        </div>
        <div class="flex h-16 shrink-0 items-center justify-between px-4">
            <a href="{{ url('/') }}" class="flex items-center gap-2.5 rounded-lg {{ $focus }}">
                <svg class="size-8" aria-hidden="true"><use href="#tripwise-mark" /></svg>
                <span class="font-display text-[1.45rem] font-extrabold leading-none tracking-tight">{{ config('app.name', 'TripWise') }}</span>
            </a>
            <button type="button" data-menu-close autofocus class="{{ $iconButton }}" aria-label="Close menu">
                <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" />
                </svg>
            </button>
        </div>

        <ul class="flex-1 overflow-y-auto px-4 pt-2">
            @foreach ([['Book a trip', 'booking.search.show'], ...$navLinks] as $i => [$label, $name])
                <li data-menu-row style="--i: {{ $i }}" class="border-b border-base-300">
                    <a href="{{ route($name) }}" class="group flex items-center justify-between py-5 font-display text-[2rem] font-extrabold leading-none tracking-tight transition-transform duration-150 ease-out active:scale-[.98] {{ $focus }}">
                        {{ $label }}
                        <svg class="size-6 text-base-content/40 transition-transform duration-150 ease-out group-active:translate-x-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                        </svg>
                    </a>
                </li>
            @endforeach
            @foreach ($guideLinks as $i => [$label, $name])
                <li data-menu-row style="--i: {{ $i + 4 }}" class="{{ $i === 0 ? 'pt-3' : '' }}">
                    <a href="{{ route($name) }}" class="block py-3.5 text-lg font-medium text-base-content/70 {{ $focus }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <div class="shrink-0 p-4 pb-6">
            <a href="{{ route('booking.search.show') }}" class="flex h-14 w-full text-lg {{ $book }}">Search trips</a>
        </div>
    </div>
</dialog>

<script>
    (() => {
        const nav = document.querySelector('[data-site-nav]');
        const onScroll = () => nav.toggleAttribute('data-scrolled', scrollY > 8);
        addEventListener('scroll', onScroll, { passive: true });
        onScroll();

        const list = nav.querySelector('[data-nav-links]');
        const marker = list.querySelector('[data-nav-marker]');
        const current = list.querySelector('[aria-current="page"]')?.closest('[data-nav-item]');
        const moveTo = (item) => {
            marker.style.opacity = item ? 1 : 0;
            if (!item) return;
            marker.style.width = `${item.offsetWidth - 28}px`;
            marker.style.transform = `translateX(${item.offsetLeft + 14}px)`;
        };
        const rest = () => moveTo(current);
        list.querySelectorAll('[data-nav-item]').forEach((item) => {
            item.addEventListener('pointerenter', () => moveTo(item));
            item.addEventListener('focusin', () => moveTo(item));
        });
        list.addEventListener('pointerleave', rest);
        list.addEventListener('focusout', rest);
        addEventListener('resize', rest);
        // First placement without the slide, and again once the web font has set the real widths
        marker.style.transition = 'none';
        rest();
        document.fonts?.ready.then(() => {
            rest();
            requestAnimationFrame(() => (marker.style.transition = ''));
        });

        const menu = document.getElementById('site-menu');
        const closeMenu = () => (matchMedia('(prefers-reduced-motion: reduce)').matches ? menu.close() : menu.setAttribute('data-closing', ''));
        document.querySelector('[data-menu-open]').addEventListener('click', () => menu.showModal());
        menu.querySelector('[data-menu-close]').addEventListener('click', closeMenu);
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
</header>

{{-- Flash messages for every public page (controllers redirect back with these keys) --}}
@if (collect(['success', 'status', 'message', 'error'])->contains(fn ($key) => session()->has($key)))
<div class="mx-auto w-full max-w-screen-xl px-4 pt-6">
    @include('partials.flash')
</div>
@endif
