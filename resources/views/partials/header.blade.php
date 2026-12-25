<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <meta name="csrf-token" content="{{ csrf_token() }}">

        @php
            // Browser tab and history name of each public page; a view can also pass its own $title
            $pageTitle = $title ?? [
                'accommodation' => 'Our ferries', 'contact' => 'Contact', 'credits' => 'Photo credits',
                'booking.search.show' => 'Book a trip', 'booking.schedule.show' => 'Choose a sailing', 'booking.passenger.show' => 'Passenger details',
                'booking.payment.show' => 'Payment', 'gateway.show' => 'Pay online', 'booking.otc' => 'Booking confirmation',
                'booking.success' => 'Booking confirmation', 'booking.online' => 'Booking confirmation',
                'booking.manage.show' => 'My booking', 'booking.manage.find' => 'My booking', 'booking.seats' => 'Choose seats',
                'booking.rebook' => 'Rebook', 'booking.rebook.payment' => 'Rebooking payment', 'login' => 'Staff sign in',
            ][Route::currentRouteName()] ?? null;
        @endphp
        <title>{{ $pageTitle ? $pageTitle . ' · ' : '' }}{{ config('app.name', 'TripWise') }}</title>

        @if ($description = \App\Models\Setting::get('meta_description'))
        <meta name="description" content="{{ $description }}">
        @endif

        <link rel="icon" type="image/png" href="{{ \App\Models\Setting::logoUrl() }}">

        {{-- Set the theme before paint so the page never flashes the wrong one --}}
        <script>document.documentElement.dataset.theme = localStorage.getItem('color-theme') ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600..800&family=Inter:wght@400;500;600;700&display=swap">

        {{-- In the head, not deferred: inline page scripts call $ while the body is parsed --}}
        <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>

        @vite(['resources/css/app.css','resources/js/app.js'])
    </head>
    <body class="min-h-screen flex flex-col bg-base-100 text-base-content">
        @include('partials.logo-mark')

        {{-- The announcement from Settings. Hidden for the rest of the visit once closed; a new text shows again --}}
        @php
            $notice = \App\Models\Setting::get('notice_on') ? trim(\App\Models\Setting::get('notice_text')) : '';
            $noticeLink = \App\Models\Setting::get('notice_link');
        @endphp
        @if ($notice !== '')
        <section data-notice="{{ md5($notice . $noticeLink) }}" aria-label="Announcement" class="bg-base-content text-base-100">
            <div class="mx-auto flex max-w-screen-xl items-center gap-3 py-1 pl-4 pr-2">
                <p class="min-w-0 flex-1 py-2 font-medium [overflow-wrap:anywhere]">
                    {{ $notice }}
                    @if (Str::startsWith($noticeLink, ['http://', 'https://']))
                    <a href="{{ $noticeLink }}" class="whitespace-nowrap font-semibold underline decoration-2 underline-offset-4 hover:no-underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-100">Read more</a>
                    @endif
                </p>
                <button type="button" aria-label="Close the announcement" class="grid size-11 shrink-0 place-items-center rounded-xl transition duration-150 ease-out hover:bg-base-100/15 active:scale-90 motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-base-100">
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" /></svg>
                </button>
            </div>
        </section>
        <script>
            (() => {
                const bar = document.currentScript.previousElementSibling;
                if (sessionStorage.getItem('notice-closed') === bar.dataset.notice) return bar.remove();
                bar.querySelector('button').addEventListener('click', () => {
                    sessionStorage.setItem('notice-closed', bar.dataset.notice);
                    bar.remove();
                });
            })();
        </script>
        @endif
