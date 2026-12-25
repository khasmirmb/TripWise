{{-- The announcement above the public site's menu --}}
<p class="mb-3 font-display text-xl font-bold">Top of every public page</p>
<div class="overflow-hidden rounded-3xl border-2 border-base-content bg-base-100">
    <div x-show="f.notice_on && f.notice_text.trim()" class="bg-base-content px-5 py-3 text-sm font-semibold text-base-100">
        <span class="break-words" x-text="f.notice_text"></span>
        <span x-show="f.notice_link.trim()" class="ml-1 whitespace-nowrap underline underline-offset-4">Read more</span>
    </div>
    <div class="flex items-center gap-2 border-b border-base-300 px-5 py-4">
        <svg class="size-7" aria-hidden="true"><use href="#tripwise-mark" /></svg>
        <span class="font-display text-xl font-extrabold tracking-tight">{{ config('app.name', 'TripWise') }}</span>
    </div>
    <p class="px-5 py-8 text-base-content/70" x-text="! f.notice_on ? 'Switched off: visitors see no announcement.' : (f.notice_text.trim() ? 'The page starts here, under the announcement.' : 'Switched on, but it only appears once you write something.')"></p>
</div>
