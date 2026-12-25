{{-- Back-office skin, included once by admin.partials.header: the public site's controls for the daisyUI classes the pages use.
     Plain CSS over the theme variables (--b1 card, --b2 page, --b3 hairline, --bc ink, --p teal), scoped to body.bo. --}}
<style>
    /* Buttons. The primary is the public "Book a trip": teal on a hard ink edge that it sinks into when pressed */
    .bo .btn { height: 3rem; min-height: 3rem; padding: 0 1.25rem; border-radius: .75rem; font-size: 1rem; font-weight: 600; box-shadow: none; animation: none; transition: transform .15s ease-out, box-shadow .15s ease-out, background-color .15s ease-out, border-color .15s ease-out, color .15s ease-out; --btn-focus-scale: 1; }
    .bo .btn-sm { height: 2.75rem; min-height: 2.75rem; padding: 0 1rem; font-size: .9375rem; }
    .bo .btn-xs { height: 2.25rem; min-height: 2.25rem; padding: 0 .75rem; border-radius: .625rem; font-size: .875rem; }
    .bo :is(.btn-square, .btn-circle) { padding: 0; width: 3rem; }
    .bo :is(.btn-square, .btn-circle).btn-sm { width: 2.75rem; }
    .bo :is(.btn-square, .btn-circle).btn-xs { width: 2.25rem; }
    .bo :is(.btn-primary, .btn-accent):not(.btn-outline, :disabled, .btn-disabled) { border-color: transparent; background: oklch(var(--p)); color: oklch(var(--pc)); box-shadow: 3px 3px 0 0 oklch(var(--bc)); }
    .bo :is(.btn-primary, .btn-accent):not(.btn-outline, :disabled, .btn-disabled):hover { transform: translate(-2px, -2px); box-shadow: 5px 5px 0 0 oklch(var(--bc)); }
    .bo :is(.btn-primary, .btn-accent):not(.btn-outline, :disabled, .btn-disabled):active { transform: translate(3px, 3px); box-shadow: 0 0 0 0 oklch(var(--bc)); }
    .bo .btn-outline { border-width: 2px; }
    .bo .btn-outline:not(.btn-error, :disabled) { border-color: oklch(var(--b3)); background: oklch(var(--b1)); color: oklch(var(--bc)); }
    .bo .btn-outline:not(.btn-error, :disabled):hover { border-color: oklch(var(--bc)); background: oklch(var(--b1)); color: oklch(var(--bc)); }
    .bo .btn-error:not(:disabled) { border: 2px solid oklch(var(--er) / .5); background: transparent; color: oklch(var(--er)); }
    .bo .btn-error:not(:disabled):hover { border-color: oklch(var(--er)); background: oklch(var(--er) / .1); color: oklch(var(--er)); }
    .bo .btn-ghost:hover { background: oklch(var(--bc) / .06); }
    .bo .btn:not(.btn-primary, .btn-accent):active { transform: scale(.97); }
    .bo .btn:focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: 2px; }

    /* Fields: 48px, a 2px border that turns to ink, and a focus ring that cannot be missed */
    .bo :is(.input, .select, .textarea, .file-input) { border: 2px solid oklch(var(--b3)); border-radius: .75rem; background-color: oklch(var(--b1)); font-size: 1rem; transition: border-color .15s ease-out; }
    .bo :is(.input, .select, .file-input) { height: 3rem; min-height: 3rem; }
    .bo .select { line-height: 1.5; }
    .bo :is(.input-sm, .select-sm) { height: 2.75rem; min-height: 2.75rem; }
    .bo :is(.input, .select, .textarea, .file-input):hover { border-color: oklch(var(--bc) / .5); }
    .bo :is(.input, .select, .textarea, .file-input):focus, .bo .input:focus-within { border-color: oklch(var(--bc)); outline: 2px solid oklch(var(--p)); outline-offset: 2px; }
    .bo :is(.input-error, .select-error, .textarea-error, .file-input-error) { border-color: oklch(var(--er)); }
    .bo .file-input::file-selector-button { height: 100%; border: 0; border-right: 2px solid oklch(var(--b3)); border-radius: 0; background: oklch(var(--b2)); color: oklch(var(--bc)); font-weight: 600; text-transform: none; }
    .bo .label { padding: 0 0 .5rem; }
    .bo .label-text { font-size: 1rem; font-weight: 600; }
    .bo .label-text-alt { font-size: .875rem; color: oklch(var(--bc) / .7); }
    .bo .form-control > .label:last-child, .bo .form-control > :is(.input, .select, .file-input, .textarea) + .label { padding: .5rem 0 0; }

    /* Tables, for ledgers: a plain sentence-case head, roomy rows, hairlines */
    .bo .table { border-radius: 0; font-size: 1rem; }
    .bo .table :where(th, td) { padding: 1.125rem 1.25rem; }
    .bo .table :where(thead th) { position: sticky; top: 0; z-index: 1; background: oklch(var(--b1)); color: oklch(var(--bc) / .65); font-size: .875rem; font-weight: 600; white-space: nowrap; }
    .bo .table :where(thead tr) { border-bottom: 2px solid oklch(var(--bc)); }
    .bo .table :where(tbody tr:not(:last-child)) { border-bottom: 1px solid oklch(var(--b3)); }
    .bo .table tbody tr { transition: background-color .15s ease-out; }
    .bo .table tbody tr:hover { background: oklch(var(--bc) / .035); }

    /* .bo-stack on a <table class="table">: under 640px every row becomes a stacked card.
       Cells with data-label="Column" show that label on the left; cells without one span the row (name, actions). */
    @media (max-width: 639px) {
        .bo .bo-stack, .bo .bo-stack tbody { display: block; }
        .bo .bo-stack thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
        .bo .bo-stack tbody tr { display: flex; flex-direction: column; gap: .625rem; padding: 1.25rem 1rem; }
        .bo .bo-stack tbody :where(td, th) { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; padding: 0; text-align: right; white-space: normal; overflow-wrap: anywhere; }
        .bo .bo-stack tbody [data-label]::before { content: attr(data-label); flex-shrink: 0; color: oklch(var(--bc) / .65); font-family: Inter, ui-sans-serif, system-ui, sans-serif; font-size: .875rem; font-weight: 500; text-align: left; }
        .bo .bo-stack tbody :where(td, th):not([data-label]) { justify-content: flex-start; text-align: left; }
    }

    /* Segmented control: <div class="bo-seg"><button aria-pressed="true">…</button>…</div> (links use aria-current).
       The chosen one is an ink key */
    .bo-seg { display: inline-flex; max-width: 100%; gap: .25rem; overflow-x: auto; padding: .25rem; border: 2px solid oklch(var(--b3)); border-radius: 1rem; background: oklch(var(--b1)); scrollbar-width: none; }
    .bo-seg > * { display: inline-flex; height: 2.75rem; flex-shrink: 0; align-items: center; gap: .5rem; padding: 0 1rem; border-radius: .75rem; color: oklch(var(--bc) / .7); font-size: 1rem; font-weight: 600; white-space: nowrap; cursor: pointer; transition: background-color .15s ease-out, color .15s ease-out, transform .15s ease-out; }
    .bo-seg > :hover { background: oklch(var(--bc) / .06); color: oklch(var(--bc)); }
    .bo-seg > :active { transform: scale(.97); }
    .bo-seg > :is([aria-pressed="true"], [aria-current], [aria-selected="true"]) { background: oklch(var(--bc)); color: oklch(var(--b1)); }
    .bo-seg > :focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: -2px; }

    /* A list somebody works in all day: 52px rows of one or two lines, 15 of them on a 900px screen.
       <ul class="bo-rows" data-list><li><button class="bo-row grid-cols-[...]" aria-pressed="true">…</button></li></ul>
       (links use aria-current, rows that open something aria-expanded). Every row is its own card; the chosen one wears the hard ink edge */
    .bo-rows { display: grid; grid-template-columns: minmax(0, 1fr); gap: .5rem; }
    .bo-rows > li { border: 2px solid oklch(var(--b3)); border-radius: 1rem; background: oklch(var(--b1)); transition: border-color .15s ease-out, box-shadow .15s ease-out; }
    .bo-rows > li:has(.bo-row:hover) { border-color: oklch(var(--bc) / .5); }
    .bo-rows > li:has(.bo-row:is([aria-pressed="true"], [aria-expanded="true"], [aria-current])) { border-color: oklch(var(--bc)); box-shadow: 4px 4px 0 0 oklch(var(--bc)); }
    /* 1rem outside less the 2px border: the two curves stay parallel */
    .bo-row { position: relative; display: grid; width: 100%; min-height: 3.25rem; align-items: center; gap: .125rem 1rem; padding: .375rem 1rem; border-radius: .875rem; line-height: 1.25rem; text-align: left; transition: background-color .15s ease-out; }
    .bo-row > * { min-width: 0; }
    .bo-row:active { background: oklch(var(--bc) / .06); }
    .bo-row:focus-visible { outline: 2px solid oklch(var(--p)); outline-offset: 4px; }

    /* Search and pages stay in reach over a long list: <div class="bo-bar">…</div> right before it */
    .bo-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; padding-block: .625rem; background: oklch(var(--b2)); }
    @media (min-height: 600px) { .bo-bar { position: sticky; top: 4rem; z-index: 20; } }

    /* A panel beside a list. Taller than the screen it stops at its own end, so it needs no scroll bar of its own;
       --beside is its height: x-init="new ResizeObserver(() => document.documentElement.style.setProperty('--beside', $el.offsetHeight + 'px')).observe($el)" */
    @media (min-width: 1280px) { .bo-beside { position: sticky; top: min(5rem, calc(100vh - var(--beside, 0px) - 1rem)); } }

    /* A new page of a list starts under the top bar */
    .bo [data-list] { scroll-margin-top: 9rem; }

    /* Dialogs: an ink-edged card on a plain dimmed page */
    .bo .modal-box { border: 2px solid oklch(var(--bc)); border-radius: 1.5rem; padding: 1.75rem; background: oklch(var(--b1)); box-shadow: 8px 8px 0 0 oklch(var(--bc) / .25); }
    .bo .modal-box > :is(h2, h3):first-child, .bo .modal-box > form > :is(h2, h3):first-child { font-family: "Bricolage Grotesque", Inter, ui-sans-serif, system-ui, sans-serif; font-size: 1.75rem; font-weight: 800; letter-spacing: -.025em; line-height: 1.1; }
    .bo .modal-action { margin-top: 1.75rem; gap: .75rem; }
    .bo .modal-action > :not([hidden]) ~ :not([hidden]) { margin-left: 0; }

    /* A long menu on a wide screen: every entry fits at 900px high. On lower screens the headings go first, then the rows
       shrink to 32px; only then does it scroll, by whole rows, so none is ever cut */
    @media (min-width: 1024px) {
        .bo-side .bo-long a { min-height: clamp(2rem, (100dvh - 12.25rem) / var(--rows), 2.375rem); }
    }
    @media (min-width: 1024px) and (max-height: 899px) {
        .bo-side .bo-long p { display: none; }
    }
    @media (min-width: 1024px) and (max-height: 675px) {
        .bo-side .bo-long { flex: none; height: round(down, 100dvh - 9rem, 2rem); padding-block: 0; scroll-snap-type: y mandatory; }
        .bo-side .bo-long > div { margin-top: 0 !important; }
        .bo-side .bo-long li { scroll-snap-align: start; }
        .bo-side .bo-person { margin-top: auto; }
        [data-rail] .bo-side .bo-long { height: round(down, 100dvh - 12.5rem, 2rem); }
    }

    /* The menu as an icon rail.A label becomes a tooltip beside its icon; --tip-y is set by the script in admin.partials.footer */
    @media (min-width: 1024px) {
        [data-rail] .bo-side { width: 5.5rem; }
        [data-rail] .bo-side [data-full] { display: none; }
        [data-rail] .bo-side nav a { width: 3.5rem; min-height: clamp(2rem, (100dvh - 15.75rem) / var(--rows), 3.25rem); justify-content: center; padding: 0; }
        [data-rail] .bo-side nav a > :has(> .bo-tip) { position: absolute; }
        [data-rail] .bo-side .bo-tip { position: fixed; left: 5.25rem; top: var(--tip-y, 0); z-index: 50; padding: .625rem .875rem; border-radius: .75rem; background: oklch(var(--bc)); color: oklch(var(--b1)); font-size: 1rem; font-weight: 600; white-space: nowrap; transform: translateY(-50%); opacity: 0; pointer-events: none; transition: opacity .12s ease-out; }
        [data-rail] .bo-side nav a:is(:hover, :focus-visible) .bo-tip { opacity: 1; }
        [data-rail] .bo-side .bo-badge { position: absolute; right: -.375rem; top: -.375rem; }
        [data-rail] .bo-side .bo-person { flex-direction: column; }
    }

    /* Theme toggle: the icon that leaves sets below the horizon (same motion as the public navbar) */
    .bo #theme-toggle svg { transition: transform .5s cubic-bezier(.3, 1.3, .5, 1), opacity .2s ease-out; }
    .bo #theme-toggle svg.hidden { display: block; opacity: 0; }
    .bo #theme-toggle-dark-icon.hidden { transform: translate(-.9rem, 1.3rem) rotate(-70deg); }
    .bo #theme-toggle-light-icon.hidden { transform: translate(.9rem, 1.3rem) rotate(70deg); }

    @media (prefers-reduced-motion: reduce) {
        .bo *, .bo *::before, .bo *::after { animation-duration: 0s !important; transition-duration: 0s !important; }
    }
</style>
