@php
    // The real ways forward, as piers the vinta can sail to
    $piers = [
        ['Home', 'Start again from the front page', url('/')],
        ['Book a trip', 'Search sailings and fares', route('booking.search.show')],
        ['Manage booking', 'Open a trip you already booked', route('booking.manage.show')],
        ['Contact', 'Tell us what you were looking for', route('contact')],
    ];
@endphp
@include('partials.header')

@include('components.navigation')

{{-- Livewire only adds its scripts (and Alpine) to pages answered with 200, so they are asked for here --}}
@livewireStyles
<style>
    @media (prefers-reduced-motion: no-preference) {
        .vinta { animation: vinta 2.6s ease-in-out infinite; transform-origin: 50% 100%; }
        @keyframes vinta { 50% { transform: translateY(-3px) rotate(-5deg) } }
        .swell { animation: swell 7s linear infinite; }
        @keyframes swell { to { transform: translateX(-80px) } }
    }
</style>

<main class="flex-1 overflow-x-clip bg-base-200" x-data="{ at: 0 }">
    <div class="mx-auto max-w-screen-xl px-4 py-14 lg:py-20">
        <div class="grid items-end gap-x-16 gap-y-6 lg:grid-cols-[auto_minmax(0,1fr)]">
            {{-- 404, the zero a lifebuoy that turns when you touch it --}}
            <p class="flex items-center font-display text-[7.5rem] font-extrabold leading-[.8] tracking-tighter sm:text-[11rem] lg:text-[15rem]" aria-hidden="true">
                4
                <svg class="mx-[.04em] size-[.74em] text-accent transition-transform duration-700 ease-out hover:rotate-180 motion-reduce:transition-none" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="50" cy="50" r="36" fill="none" stroke="currentColor" stroke-width="24" />
                    <circle cx="50" cy="50" r="36" fill="none" class="stroke-base-100" stroke-width="24" stroke-dasharray="28.3 28.3" stroke-dashoffset="14.15" />
                    <circle cx="50" cy="50" r="48" fill="none" class="stroke-base-content" stroke-width="3" />
                    <circle cx="50" cy="50" r="24" fill="none" class="stroke-base-content" stroke-width="3" />
                </svg>
                4
            </p>
            <div class="pb-2">
                <h1 class="font-display text-4xl font-extrabold leading-none tracking-tight lg:text-6xl">No ferry sails to this address.</h1>
                <p class="mt-4 max-w-xl text-lg text-base-content/70">The link may be out of date, or the booking it points to is not available to you. Pick a pier and we will take you there.</p>
            </div>
        </div>

        <nav class="mt-12 lg:mt-16" aria-label="Ways forward">
            {{-- The water: the vinta crosses to the pier you point at or tab to --}}
            <div class="relative h-16" aria-hidden="true">
                {{-- two piers to a row on a phone, four on a desktop --}}
                <div class="absolute bottom-0 left-[calc((var(--col)+.5)*50%)] transition-[left] duration-700 ease-out motion-reduce:transition-none lg:left-[calc((var(--i)+.5)*25%)]"
                    :style="`--i:${at};--col:${at % 2}`" style="--i:0;--col:0">
                    @include('guidelines.vinta', ['class' => 'vinta h-14 w-16 -translate-x-1/2 text-base-content'])
                </div>
            </div>
            <div class="overflow-hidden text-primary" aria-hidden="true">
                <svg class="swell h-3 w-[calc(100%+80px)]" xmlns="http://www.w3.org/2000/svg">
                    <defs><pattern id="swell" width="40" height="12" patternUnits="userSpaceOnUse"><path d="M0 6c10-8 10 8 20 0s10 8 20 0" fill="none" stroke="currentColor" stroke-width="2" /></pattern></defs>
                    <rect width="100%" height="12" fill="url(#swell)" />
                </svg>
            </div>

            <ul class="grid grid-cols-2 lg:grid-cols-4">
                @foreach ($piers as $i => [$name, $text, $url])
                <li>
                    <a href="{{ $url }}" @mouseenter="at = {{ $i }}" @focus="at = {{ $i }}"
                        class="group flex h-full flex-col items-center px-2 pb-4 text-center transition duration-150 ease-out active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        {{-- the pier post --}}
                        <span class="h-8 w-1.5 transition-colors duration-150 lg:h-12" :class="at === {{ $i }} ? 'bg-base-content' : 'bg-base-content/20'"></span>
                        <span class="w-full rounded-2xl border-2 bg-base-100 px-3 py-4 transition duration-150 ease-out group-hover:-translate-y-1 lg:px-5 lg:py-6"
                            :class="at === {{ $i }} ? 'border-base-content [box-shadow:5px_5px_0_0_oklch(var(--b3))]' : 'border-base-300'">
                            <span class="block font-display text-xl font-bold leading-tight lg:text-2xl">{{ $name }}</span>
                            <span class="mt-1 block text-sm text-base-content/70 lg:text-base">{{ $text }}</span>
                        </span>
                    </a>
                </li>
                @endforeach
            </ul>
        </nav>
    </div>
</main>

@livewireScripts
@include('partials.footer')
