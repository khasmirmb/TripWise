{{-- The footer and a search result, with the name and texts as they are typed --}}
<div class="space-y-8">
    <div>
        <p class="mb-3 font-display text-xl font-bold">In the footer</p>
        <div class="rounded-3xl border-2 border-base-content bg-base-200 p-6">
            <div class="flex items-center gap-3">
                <svg class="size-10 shrink-0" aria-hidden="true"><use href="#tripwise-mark" /></svg>
                <span class="min-w-0 break-words font-display text-3xl font-extrabold leading-none tracking-tight" x-text="f.site_name || 'Your name'"></span>
            </div>
            <p class="mt-5 break-words text-base-content/70" x-text="f.tagline"></p>
        </div>
    </div>
    <div>
        <p class="mb-3 font-display text-xl font-bold">In a search engine</p>
        <div class="rounded-3xl border-2 border-base-content bg-base-100 p-6">
            <p class="truncate text-sm text-base-content/60">{{ parse_url(url('/'), PHP_URL_HOST) }}</p>
            <p class="break-words text-xl font-medium text-secondary" x-text="f.site_name || 'Your name'"></p>
            <p class="mt-1 break-words text-sm text-base-content/70" x-text="f.meta_description"></p>
        </div>
    </div>
</div>
