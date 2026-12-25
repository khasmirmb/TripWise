{{-- Styles for sailing-day, once per page --}}
<style>
    .ts-day {
        position: relative; display: flex; flex-direction: column; align-items: flex-start; justify-content: space-between;
        width: 100%; height: 3.25rem; padding: .35rem .4rem; border-radius: .75rem; text-align: left; cursor: default;
        color: oklch(var(--bc) / .38);
        transition: transform .15s ease-out, background-color .15s ease-out, box-shadow .15s ease-out;
    }
    /* A day that sails is a raised key; a day that does not is only a number */
    .ts-day[data-sails] { color: oklch(var(--bc)); background: oklch(var(--bc) / .06); box-shadow: 0 2px 0 oklch(var(--bc) / .14); }
    .ts-day[data-open] { cursor: pointer; }
    .ts-day[data-open]:hover { transform: translateY(-2px); box-shadow: 0 4px 0 oklch(var(--bc) / .2); }
    .ts-day[data-open]:active { transform: translateY(2px); box-shadow: 0 0 0 oklch(var(--bc) / .2); }
    .ts-day[aria-pressed="true"], .ts-day.ts-picking { color: oklch(var(--pc)); background: oklch(var(--p)); box-shadow: 0 2px 0 oklch(var(--bc) / .45); }
    .ts-day:focus-visible { outline: 2px solid oklch(var(--bc)); outline-offset: 2px; }
    .ts-num { font-weight: 700; font-size: .9375rem; line-height: 1.25rem; min-width: 1.25rem; text-align: center; }
    .ts-day[data-today] .ts-num { margin: 0 -.25rem; padding: 0 .25rem; border-radius: 999px; box-shadow: 0 0 0 1.5px currentColor; }
    .ts-fare { font-size: .625rem; line-height: 1; font-variant-numeric: tabular-nums; white-space: nowrap; opacity: .7; }
    .ts-day[data-low] .ts-fare { opacity: 1; font-weight: 700; color: oklch(var(--p)); }
    .ts-day[aria-pressed="true"] .ts-fare, .ts-day.ts-picking .ts-fare { opacity: .9; color: inherit; }
    /* The day from midnight to midnight, with a mark where each sailing leaves */
    .ts-track { position: relative; align-self: stretch; height: 6px; border-bottom: 1px solid oklch(var(--bc) / .2); }
    .ts-track i { position: absolute; bottom: 0; width: 2px; margin-left: -1px; height: 6px; border-radius: 1px 1px 0 0; background: currentColor; }
    .ts-day[aria-pressed="true"] .ts-track, .ts-day.ts-picking .ts-track { border-color: oklch(var(--pc) / .4); }
    @media (min-width: 640px) {
        .ts-day { height: 4.5rem; padding: .5rem .6rem; border-radius: 1rem; }
        .ts-num { font-size: 1.125rem; }
        .ts-fare { font-size: .8125rem; }
        .ts-track, .ts-track i { height: 8px; }
        .ts-track i { width: 3px; }
    }
    @media (prefers-reduced-motion: reduce) {
        .ts-day { transition: none; }
        .ts-day[data-open]:hover, .ts-day[data-open]:active { transform: none; }
    }
</style>
