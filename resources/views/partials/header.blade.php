<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <link rel="shortcut icon" href="{{ asset('logo/tripwise.png') }}">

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
        {{-- The TripWise mark: a vinta, the striped-sail boat of Zamboanga. Drawn once here; the navbar, the phone menu
             and the footer reuse it with <use href="#tripwise-mark"> --}}
        <svg class="absolute size-0" width="0" height="0" aria-hidden="true">
            <symbol id="tripwise-mark" viewBox="0 0 32 32">
                <clipPath id="tripwise-sail"><path d="M8.5 3 27 6.5 25.2 21H8.5Z" /></clipPath>
                <g clip-path="url(#tripwise-sail)">
                    @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $i => $colour)
                    <rect x="{{ 8.5 + $i * 3.7 }}" y="0" width="3.8" height="22" fill="{{ $colour }}" />
                    @endforeach
                </g>
                <path d="M6 2h1.6v22H6zM2.5 24h27l-4.2 5.5H6.7Z" fill="currentColor" />
            </symbol>
        </svg>
