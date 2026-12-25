@include('partials.header')

@include('components.navigation')

<main class="flex-1">
    @include('home.hero')
    {{-- The other sections are switched on and off under Settings --}}
    @foreach (['sailings', 'fleet', 'steps', 'manage'] as $section)
        @includeWhen(\App\Models\Setting::get('show_' . $section), 'home.' . $section)
    @endforeach
</main>

@include('partials.footer')
