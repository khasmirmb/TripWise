{{-- One shape for every error page: a ticket that was not accepted. Expects $code, $title and $text.
     Stands alone on purpose (no navigation, no footer, no Alpine): it must still render when the database or the assets are what failed. --}}
@php
    $user = rescue(fn () => auth()->user(), null, false);
    [$back, $backLabel] = $user?->role() ? [route('admin.home'), 'Back to the dashboard'] : [url('/'), 'Back to the home page'];
    $app = config('app.name', 'TripWise');
    $button = 'mt-9 inline-flex h-14 items-center rounded-xl bg-primary px-6 text-lg font-semibold text-primary-content shadow-[4px_4px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--bc))] active:translate-x-1 active:translate-y-1 active:shadow-none motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }} · {{ $app }}</title>
        <link rel="icon" type="image/png" href="{{ \App\Models\Setting::logoUrl() }}">
        <script>document.documentElement.dataset.theme = localStorage.getItem('color-theme') ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600..800&family=Inter:wght@400;500;600;700&display=swap">
        {!! rescue(fn () => app(\Illuminate\Foundation\Vite::class)(['resources/css/app.css'])->toHtml(), '', false) !!}
    </head>
    <body class="flex min-h-screen flex-col bg-base-200 font-sans text-base-content antialiased">
        <header class="mx-auto flex h-20 w-full max-w-screen-xl items-center gap-2.5 px-4">
            <img src="{{ \App\Models\Setting::logoUrl() }}" alt="" width="44" height="44" class="size-11 object-contain">
            <span class="font-display text-[1.45rem] font-extrabold leading-none tracking-tight">{{ $app }}</span>
        </header>

        <main class="mx-auto flex w-full max-w-screen-xl flex-1 items-center px-4 pb-24 pt-6">
            <article class="group relative grid w-full overflow-hidden rounded-3xl border-2 border-base-content bg-base-100 lg:grid-cols-[minmax(0,1fr)_24rem]">
                <div class="relative p-7 pl-10 sm:p-12 sm:pl-16 lg:py-20">
                    <div class="absolute inset-y-0 left-0 flex w-3 flex-col sm:w-4" aria-hidden="true">
                        @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $colour)
                        <span class="flex-1" style="background:{{ $colour }}"></span>
                        @endforeach
                    </div>
                    <h1 class="max-w-2xl font-display text-4xl font-extrabold leading-none tracking-tight sm:text-5xl lg:text-6xl">{{ $title }}</h1>
                    <p class="mt-5 max-w-xl text-lg text-base-content/70">{{ $text }}</p>
                    @if ($user && ! $user->role())
                    {{-- The home page sends signed-in people to the back office, which this account may not enter: signing out is the only way on --}}
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="{{ $button }}">Sign out</button>
                    </form>
                    @else
                    <a href="{{ $back }}" class="{{ $button }}">{{ $backLabel }}</a>
                    @endif
                </div>

                {{-- The stub: it tears a little further when the ticket is pointed at --}}
                <div class="relative grid origin-bottom-left place-items-center border-t-2 border-dashed border-base-content/40 bg-base-100 p-8 transition-transform duration-300 ease-out motion-reduce:transition-none lg:border-l-2 lg:border-t-0 lg:group-hover:rotate-2">
                    <p class="font-display text-[6rem] font-extrabold leading-none tracking-tighter tabular-nums lg:text-[9rem]">{{ $code }}</p>
                </div>
            </article>
        </main>
    </body>
</html>
