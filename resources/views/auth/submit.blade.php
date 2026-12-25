{{-- The one button of a staff form. Expects $label and $busy (shown while the form is sent); the form holds x-data="{ sending: false }" --}}
<button type="submit" :disabled="sending"
    class="flex h-14 w-full items-center justify-center gap-3 rounded-xl bg-primary px-6 text-lg font-semibold text-primary-content shadow-[4px_4px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--bc))] active:translate-x-1 active:translate-y-1 active:shadow-none disabled:translate-x-1 disabled:translate-y-1 disabled:shadow-none motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">
    <span x-text="sending ? @js($busy) : @js($label)">{{ $label }}</span>
    <span x-cloak x-show="sending" class="size-5 rounded-full border-2 border-primary-content/40 border-t-primary-content motion-safe:animate-spin" aria-hidden="true"></span>
</button>
