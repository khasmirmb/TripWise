@include('partials.header')

@include('components.navigation')

<main class="flex-1">
    @include('home.hero')
    @include('home.sailings')
    @include('home.fleet')
    @include('home.steps')
    @include('home.manage')
</main>

@include('partials.footer')
