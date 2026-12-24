{{-- Shell of the staff sign-in and password pages: the form beside a photo of the strait. Staff only, so it stays calm --}}
@include('partials.header')

@include('components.navigation')

@livewireStyles

<main class="flex-1 bg-base-200">
    <div class="mx-auto grid max-w-screen-xl gap-10 px-4 py-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,27rem)] lg:gap-16 lg:py-16">

        <figure class="relative hidden min-h-[34rem] overflow-hidden rounded-3xl border border-base-300 lg:block">
            <img src="{{ asset('images/bg-booking.jpg') }}" alt="Great Santa Cruz Island and Zamboanga City, seen from the Basilan Strait" class="absolute inset-0 size-full object-cover">
            <figcaption class="absolute inset-x-0 bottom-0 bg-black/45 px-8 py-6 text-white">
                <p class="font-display text-3xl font-extrabold leading-tight tracking-tight">Crew entrance</p>
                <p class="mt-1 max-w-md">Passengers do not need an account. <a href="{{ route('booking.search.show') }}" class="font-semibold underline underline-offset-4">Book a trip</a> or <a href="{{ route('booking.manage.show') }}" class="font-semibold underline underline-offset-4">manage a booking</a> without signing in.</p>
            </figcaption>
        </figure>

        <div class="flex flex-col justify-center">
            <div class="flex h-1.5 w-20" aria-hidden="true">
                @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                <span class="flex-1" style="background:{{ $stripe }}"></span>
                @endforeach
            </div>
            <h1 class="mt-5 font-display text-4xl font-extrabold leading-none tracking-tight lg:text-5xl">@yield('title')</h1>

            <div class="mt-6 space-y-5">
                @include('partials.flash')
                @yield('content')
            </div>
        </div>
    </div>
</main>

@livewireScripts
@include('partials.footer')
