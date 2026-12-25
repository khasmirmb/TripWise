{{-- The logo uploaded under Settings, loaded once per page; the menus and the footer reuse it with <use href="#tripwise-mark"> --}}
<svg class="absolute size-0" width="0" height="0" aria-hidden="true">
    <symbol id="tripwise-mark" viewBox="0 0 512 512">
        <image href="{{ \App\Models\Setting::logoUrl() }}" width="512" height="512" />
    </symbol>
</svg>
