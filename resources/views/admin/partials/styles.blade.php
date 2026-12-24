{{-- Back-office skin, included once by admin.partials.header. Plain CSS over daisyUI's theme variables
     (--b1 surface, --b2 canvas, --b3 hairline, --bc ink, --p teal), scoped to body.bo so the public site is untouched. --}}
<style>
    /* Buttons: 44px, solid; the primary sits on a 2px hard ink edge and sinks into it when pressed */
    .bo .btn { height: 2.75rem; min-height: 2.75rem; border-radius: .75rem; font-weight: 600; box-shadow: none; animation: none; --btn-focus-scale: 1; }
    .bo .btn-sm { height: 2.25rem; min-height: 2.25rem; border-radius: .625rem; }
    .bo .btn-xs { height: 1.75rem; min-height: 1.75rem; border-radius: .5rem; }
    .bo .btn-primary:not(.btn-outline):not(:disabled) { border: 1px solid oklch(var(--bc)); box-shadow: 0 2px 0 0 oklch(var(--bc)); transition: transform .12s ease-out, box-shadow .12s ease-out, background-color .12s ease-out; }
    .bo .btn-primary:not(.btn-outline):not(:disabled):active { transform: translateY(2px); box-shadow: 0 0 0 0 oklch(var(--bc)); }
    .bo .btn-outline:not(.btn-error) { border-color: oklch(var(--bc) / .18); background: oklch(var(--b1)); color: oklch(var(--bc)); }
    .bo .btn-outline:not(.btn-error):hover { border-color: oklch(var(--bc) / .4); background: oklch(var(--b2)); color: oklch(var(--bc)); }
    .bo .btn-outline.btn-error { border-color: oklch(var(--er) / .4); background: transparent; color: oklch(var(--er)); }
    .bo .btn-outline.btn-error:hover { border-color: oklch(var(--er)); background: oklch(var(--er) / .1); color: oklch(var(--er)); }
    .bo .btn:focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: 2px; }

    /* Fields: 44px, hairline border, a focus ring that cannot be missed */
    .bo .input, .bo .select, .bo .textarea, .bo .file-input { border: 1px solid oklch(var(--bc) / .2); border-radius: .75rem; background-color: oklch(var(--b1)); font-size: .9375rem; }
    .bo .input, .bo .select, .bo .file-input { height: 2.75rem; min-height: 2.75rem; }
    .bo .select { line-height: 1.5; }
    .bo .input-sm, .bo .select-sm { height: 2.25rem; min-height: 2.25rem; font-size: .875rem; }
    .bo .input:hover, .bo .select:hover, .bo .textarea:hover { border-color: oklch(var(--bc) / .4); }
    .bo .input:focus, .bo .input:focus-within, .bo .select:focus, .bo .textarea:focus, .bo .file-input:focus { border-color: oklch(var(--p)); outline: 3px solid oklch(var(--p) / .25); outline-offset: 0; }
    .bo .input-error, .bo .select-error, .bo .textarea-error, .bo .file-input-error { border-color: oklch(var(--er)); }
    .bo .file-input::file-selector-button { height: 100%; border-radius: 0; background: oklch(var(--b2)); color: oklch(var(--bc)); border: 0; border-right: 1px solid oklch(var(--bc) / .2); font-weight: 600; text-transform: none; }
    .bo .label { padding: 0 0 .375rem; }
    .bo .label-text { font-size: .8125rem; font-weight: 600; }
    .bo .label-text-alt { font-size: .75rem; color: oklch(var(--bc) / .6); }
    .bo .form-control > .label:last-child, .bo .form-control > .input + .label, .bo .form-control > .select + .label, .bo .form-control > .file-input + .label { padding: .375rem 0 0; }

    /* Tables: quiet sentence-case head, roomy rows, hairlines */
    .bo .table { border-radius: 0; }
    .bo .table :where(th, td) { padding: .875rem 1rem; }
    .bo .table :where(thead th) { position: sticky; top: 0; z-index: 1; background: oklch(var(--b1)); color: oklch(var(--bc) / .6); font-size: .75rem; font-weight: 500; white-space: nowrap; }
    .bo .table :where(thead tr, tbody tr:not(:last-child)) { border-bottom: 1px solid oklch(var(--b3)); }
    .bo .table tbody tr { transition: background-color .12s ease-out; }
    .bo .table tbody tr:hover { background: oklch(var(--b2)); }

    /* .bo-stack on a <table class="table">: under 640px every row becomes a stacked card.
       Cells with data-label="Column" show that label on the left; cells without one span the row (name, actions). */
    @media (max-width: 639px) {
        .bo .bo-stack, .bo .bo-stack tbody { display: block; }
        .bo .bo-stack thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
        .bo .bo-stack tbody tr { display: flex; flex-direction: column; gap: .5rem; padding: 1rem; }
        .bo .bo-stack tbody :where(td, th) { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; padding: 0; text-align: right; white-space: normal; overflow-wrap: anywhere; }
        .bo .bo-stack tbody [data-label]::before { content: attr(data-label); flex-shrink: 0; color: oklch(var(--bc) / .6); font-family: Inter, ui-sans-serif, system-ui, sans-serif; font-size: .75rem; font-weight: 500; text-align: left; }
        .bo .bo-stack tbody :where(td, th):not([data-label]) { justify-content: flex-start; text-align: left; }
    }

    /* Segmented control: <div class="bo-seg"><button aria-pressed="true">…</button>…</div> (links use aria-current) */
    .bo-seg { display: inline-flex; max-width: 100%; gap: 2px; overflow-x: auto; padding: 3px; border: 1px solid oklch(var(--b3)); border-radius: .75rem; background: oklch(var(--b2)); }
    .bo-seg > * { display: inline-flex; height: 2.25rem; flex-shrink: 0; align-items: center; gap: .375rem; padding: 0 .875rem; border-radius: .5rem; color: oklch(var(--bc) / .7); font-size: .875rem; font-weight: 500; white-space: nowrap; cursor: pointer; transition: background-color .12s ease-out, color .12s ease-out; }
    .bo-seg > :hover { color: oklch(var(--bc)); }
    .bo-seg > :is([aria-pressed="true"], [aria-current], [aria-selected="true"]) { background: oklch(var(--b1)); box-shadow: 0 0 0 1px oklch(var(--bc) / .14); color: oklch(var(--bc)); font-weight: 600; }
    .bo-seg > :focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: 1px; }

    /* Dialogs */
    .bo .modal-box { border: 1px solid oklch(var(--b3)); border-radius: 1rem; padding: 1.5rem; box-shadow: 0 24px 48px -24px rgb(0 0 0 / .35); }
    .bo .modal-box > :is(h2, h3):first-child, .bo .modal-box > form > :is(h2, h3):first-child { font-family: "Bricolage Grotesque", Inter, ui-sans-serif, system-ui, sans-serif; font-size: 1.25rem; font-weight: 700; line-height: 1.2; }
    .bo .modal-action { margin-top: 1.5rem; gap: .5rem; }
    .bo .modal-action > :not([hidden]) ~ :not([hidden]) { margin-left: 0; }

    /* Theme toggle: the icon that leaves sets below the horizon (same motion as the public navbar) */
    .bo #theme-toggle svg { transition: transform .5s cubic-bezier(.3, 1.3, .5, 1), opacity .2s ease-out; }
    .bo #theme-toggle svg.hidden { display: block; opacity: 0; }
    .bo #theme-toggle-dark-icon.hidden { transform: translate(-.9rem, 1.3rem) rotate(-70deg); }
    .bo #theme-toggle-light-icon.hidden { transform: translate(.9rem, 1.3rem) rotate(70deg); }

    @media (prefers-reduced-motion: reduce) {
        .bo *, .bo *::before, .bo *::after { animation-duration: 0s !important; transition-duration: 0s !important; }
    }
</style>
