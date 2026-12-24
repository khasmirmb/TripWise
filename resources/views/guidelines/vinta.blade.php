{{-- The vinta: a boat of the Sulu Sea with a five-striped sail. Marks where you are on the guides and on the 404 page. Expects $class --}}
<svg class="{{ $class }}" aria-hidden="true" viewBox="0 0 48 40" xmlns="http://www.w3.org/2000/svg">
    <defs><clipPath id="vinta-sail"><path d="M25 2 45 28H25Z" /></clipPath></defs>
    <g clip-path="url(#vinta-sail)">
        @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $i => $stripe)
        <rect x="{{ 25 + $i * 4 }}" y="0" width="4" height="30" fill="{{ $stripe }}" />
        @endforeach
    </g>
    <path d="M23.5 3v26" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
    <path d="M23 6 9 28h14Z" fill="currentColor" opacity=".18" />
    <path d="M3 31h42l-6 7H10Z" fill="currentColor" />
</svg>
