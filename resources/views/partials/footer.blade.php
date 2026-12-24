        @php
            $footLink = 'w-fit text-base-content/70 underline decoration-transparent decoration-2 underline-offset-4 transition-colors duration-150 ease-out hover:text-base-content hover:decoration-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
        @endphp
        {{-- The footer's top hairline is a waterline: a small ferry rides it and follows the pointer --}}
        <footer data-site-footer class="relative mt-auto border-t border-base-300 bg-base-200">
            <svg data-footer-ferry class="pointer-events-none absolute -top-[23px] left-0 h-6 w-[52px] text-base-content transition-transform duration-1000 ease-out [transform:translateX(var(--x,12vw))_scaleX(var(--dir,1))] motion-reduce:transition-none" viewBox="0 0 52 24" fill="currentColor" aria-hidden="true">
                <path d="M1 15h46l4-1-5 9H5Z" />
                <path d="M6 10h31l4 4H6Z M11 5.5h19l3.5 3.5H11Z M15 1h5v3.5h-5Z" />
            </svg>

            <div class="mx-auto grid max-w-screen-xl gap-x-8 gap-y-12 px-4 py-16 sm:grid-cols-3 lg:grid-cols-12 lg:py-20">
                <div class="sm:col-span-3 lg:col-span-5">
                    <a href="{{ url('/') }}" class="group flex w-fit items-center gap-3 rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        <svg class="size-11 origin-bottom transition-transform duration-300 ease-out group-hover:-rotate-6 motion-reduce:transition-none" aria-hidden="true"><use href="#tripwise-mark" /></svg>
                        <span class="font-display text-4xl font-extrabold leading-none tracking-tight">{{ config('app.name', 'TripWise') }}</span>
                    </a>
                    <p class="mt-5 max-w-sm text-base-content/70">Ferry tickets for Zamboanga, Basilan and Sulu. Search sailings, pay, pick your seats and board with your e-ticket.</p>
                </div>

                <nav class="flex flex-col gap-3 lg:col-span-2 lg:col-start-7" aria-label="Travel">
                    <h2 class="mb-1 font-display text-lg font-bold">Travel</h2>
                    <a class="{{ $footLink }}" href="{{ route('booking.search.show') }}">Book a trip</a>
                    <a class="{{ $footLink }}" href="{{ route('booking.manage.show') }}">Manage booking</a>
                    <a class="{{ $footLink }}" href="{{ route('accommodation') }}">Vessels</a>
                </nav>
                <nav class="flex flex-col gap-3 lg:col-span-2" aria-label="Help">
                    <h2 class="mb-1 font-display text-lg font-bold">Help</h2>
                    <a class="{{ $footLink }}" href="{{ route('guide.booking') }}">Booking guide</a>
                    <a class="{{ $footLink }}" href="{{ route('guide.rebooking') }}">Rebooking guide</a>
                    <a class="{{ $footLink }}" href="{{ route('contact') }}">Contact</a>
                    {{-- The credits page is added with the Commons photos; the link appears once its route exists --}}
                    @if (Route::has('credits'))
                    <a class="{{ $footLink }}" href="{{ route('credits') }}">Photo credits</a>
                    @endif
                </nav>
                @if (! empty($socials))
                <nav class="lg:col-span-2" aria-label="Social media">
                    <h2 class="mb-3 font-display text-lg font-bold">Follow us</h2>
                    <div class="-ml-2 flex gap-1">
                        @include('partials.socials')
                    </div>
                </nav>
                @endif
            </div>

            <div class="border-t border-base-300">
                <div class="mx-auto flex max-w-screen-xl flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-5 text-sm text-base-content/60">
                    <p>&copy; {{ date('Y') }} {{ config('app.name', 'TripWise') }}. All rights reserved.</p>
                    <a href="#top" class="group flex items-center gap-1.5 font-medium transition-colors duration-150 hover:text-base-content focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        Back to top
                        <svg class="size-4 transition-transform duration-150 ease-out group-hover:-translate-y-0.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 7-7 7 7M12 5v14" />
                        </svg>
                    </a>
                </div>
            </div>
            {{-- The vinta stripes close the page --}}
            <div class="flex h-1.5" aria-hidden="true">
                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $colour)
                <span class="flex-1" style="background:{{ $colour }}"></span>
                @endforeach
            </div>
        </footer>

        <script>
            (() => {
                const footer = document.querySelector('[data-site-footer]');
                if (!matchMedia('(pointer: fine)').matches) return;
                let last = 0;
                footer.addEventListener('pointermove', (e) => {
                    const x = e.clientX - 26; // centre the 52px boat on the pointer
                    if (Math.abs(x - last) < 24) return;
                    footer.style.setProperty('--dir', x > last ? 1 : -1); // bow first
                    footer.style.setProperty('--x', `${x}px`);
                    last = x;
                });
            })();
        </script>
    </body>
</html>
