{{-- The one button of a staff form. Expects $label and $busy (shown while the form is sent); the form holds x-data="{ sending: false }" --}}
<button type="submit" :disabled="sending"
    class="flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-base-content px-6 text-lg font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-[.98] disabled:opacity-60 disabled:hover:translate-y-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
    <span x-text="sending ? @js($busy) : @js($label)">{{ $label }}</span>
    <span x-cloak x-show="sending" class="size-5 rounded-full border-2 border-base-100/40 border-t-base-100 motion-safe:animate-spin" aria-hidden="true"></span>
</button>
