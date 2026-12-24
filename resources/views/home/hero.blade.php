@php
    $vinta = ['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'];
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $credits = Route::has('credits') ? route('credits') : null;
@endphp

    {{-- Hero: copy on the left, one local photograph on the right, on the page colour. Nothing moves by itself.
         data-nav-over lets the navbar start clear. --}}
    <section data-nav-over class="relative overflow-hidden border-b border-base-300 bg-base-100">
        <div class="mx-auto grid max-w-screen-xl items-center gap-x-14 gap-y-12 px-4 pb-16 pt-10 lg:min-h-[min(calc(100svh-4rem),50rem)] lg:grid-cols-[minmax(0,1fr)_minmax(0,1.08fr)] lg:pt-8">
            <div>
                <p class="flex items-center gap-3 font-semibold text-primary">
                    <span class="flex h-[5px] w-9 overflow-hidden rounded-full" aria-hidden="true">
                        @foreach ($vinta as $colour)
                        <span class="flex-1" style="background:{{ $colour }}"></span>
                        @endforeach
                    </span>
                    Zamboanga, Basilan, Sulu
                </p>
                <h1 class="mt-5 font-display text-[3.1rem] font-extrabold leading-[0.92] tracking-tight sm:text-7xl lg:text-[clamp(3rem,4.6vw,4.25rem)]">
                    <span class="lg:block">Zamboanga to</span>
                    <span class="lg:block">Basilan and Sulu,</span>
                    <span class="lg:block">by ferry.</span>
                </h1>
                <p class="mt-6 max-w-md text-lg leading-relaxed text-base-content/70">See today's sailings, pay online or at the counter, pick your seat on the deck plan and board with an e-ticket.</p>
                <div class="mt-9 flex flex-wrap items-center gap-x-8 gap-y-5">
                    {{-- Same button language as the navbar's: solid, a hard ink edge, and it sinks when pressed --}}
                    <a href="{{ route('booking.search.show') }}" class="inline-flex h-14 items-center rounded-2xl bg-primary px-7 text-lg font-semibold text-primary-content shadow-[4px_4px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--bc))] active:translate-x-1 active:translate-y-1 active:shadow-none motion-reduce:transition-none {{ $focus }}">Search trips</a>
                    <a href="{{ route('booking.manage.show') }}" class="font-semibold underline decoration-base-content/25 decoration-2 underline-offset-8 transition-colors duration-150 hover:decoration-base-content {{ $focus }}">Manage a booking</a>
                </div>
            </div>

            {{-- --n is ink on the light page and a step lighter than the page in dark, where an ink edge would vanish --}}
            <figure class="relative mx-auto w-full max-w-[40rem] overflow-hidden rounded-3xl border border-base-300 shadow-[6px_6px_0_0_oklch(var(--n))] lg:max-w-none">
                <img src="{{ asset('images/place2.jpg') }}" width="1920" height="1280" fetchpriority="high"
                    alt="A blue and white ferry crossing calm water towards the hills of Basilan Island under morning cloud"
                    class="aspect-[4/3] w-full object-cover object-[62%_50%] lg:aspect-auto lg:h-[clamp(26rem,calc(100svh-13rem),40rem)]">
                <figcaption class="absolute bottom-3 right-3">
                    <a @if ($credits) href="{{ $credits }}" @endif class="block rounded-full border border-base-300 bg-base-100 px-3 py-1 text-xs font-medium transition-colors duration-150 hover:bg-base-200 {{ $focus }}">On the way to Basilan Island</a>
                </figcaption>
            </figure>
        </div>
    </section>
