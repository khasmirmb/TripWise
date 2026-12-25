@include('partials.header')

    @include('components.navigation')

    <main class="flex-1 bg-base-200">
        {{-- Top band: the live harbour scene (resources/js/hero-scene.js mounts a canvas in [data-ferry-scene] and hides
             the fallback once WebGL runs). data-nav-over lets the navbar start clear over it. The scene's sky is the
             page colour and its horizon sits at 40% of the band, so the heading is kept short enough to stay in the sky. --}}
        <div data-ferry-scene data-nav-over class="relative isolate overflow-hidden border-b border-base-300 bg-base-200">
            {{-- Without WebGL the photo shows instead; the flat veil keeps the heading readable over it --}}
            <div data-ferry-scene-fallback class="absolute inset-0">
                <img src="{{ \App\Models\Setting::photo('booking_photo') }}" alt="" class="size-full object-cover">
                <div class="absolute inset-0 bg-base-200/70"></div>
            </div>
            <div class="pointer-events-none relative z-10 mx-auto max-w-6xl px-4 pb-52 pt-6 sm:pt-8 lg:pb-96">
                <h1 class="text-balance font-display text-4xl font-extrabold leading-none tracking-tight sm:text-5xl lg:whitespace-nowrap">Where are you sailing next?</h1>
                <p class="mt-3 max-w-xl text-base-content/80 sm:text-lg">Pick your ports and every sailing day shows its lowest fare.</p>
            </div>
        </div>

        <section class="relative z-10 mx-auto -mt-28 max-w-6xl px-4 pb-16 lg:-mt-[7.5rem] lg:pb-24" aria-label="Trip search">
            {{-- Flash messages come from the navigation; these are the search's own validation errors --}}
            @if ($errors->any())
                <ul role="alert" class="mb-4 space-y-1 rounded-2xl border border-error bg-base-100 px-4 py-3 text-sm font-medium text-error">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif

            {{-- Renders the whole form: it posts type, origin, destination, depart_date, return_date and passenger to booking.schedule.show --}}
            <livewire:trip-search />
        </section>
    </main>

{{-- three.js is paid for by this page only --}}
@vite('resources/js/hero-scene.js')

@include('partials.footer')
