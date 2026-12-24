# TripWise UI spec (shared by all UI agents)

TripWise is a Laravel 10 ferry ticketing app (think airline booking site, for ships): public booking flow,
"manage my booking", and a back office for admin and staff. The owner's ask, verbatim: "For the front-end we can
use livewire and improve this much better so we can make the design much professional and real-time."

## Stack (already installed and building; do NOT touch package.json, tailwind.config.js, resources/js, composer.json)
- Tailwind 3 + **daisyUI 4**. Themes `light` / `dark` are defined in tailwind.config.js (teal primary, amber accent).
- **Livewire 3.8** (bundles Alpine: never add Alpine or other JS libraries yourself).
- Flowbite, tw-elements, Bootstrap JS and slick are REMOVED from the build. Every `data-modal-*`, `data-dropdown-*`,
  `data-collapse-*`, `data-drawer-*`, `data-carousel-*`, `data-tabs-*`, `data-accordion-*`, `data-tooltip-*`,
  `data-te-*` attribute and every Flowbite/tw-elements/slick `<script>`/`<link>` in your files must be gone when you finish.
- jQuery stays available as `$` (existing inline scripts use it). Keep inline JS behaviour unless you replace it with Livewire.

## Look and feel
Professional transport-booking product: calm, trustworthy, generous whitespace, clear hierarchy, one obvious primary
action per screen. No gradient soup, no emoji as icons, no lorem ipsum. Icons: inline Heroicons-outline SVGs
(`class="size-5"`, `aria-hidden="true"`). Font: Inter. Currency always `₱ 1,234.00`. Dates like `Dec 25, 2026 · 7:00 AM`.

## Design direction (added after the owner shared two reference landing pages: "This is some example on how it should look modern and professional")
Take the direction, do not copy any template. Theme was retuned to match: warm sand `bg-base-200`, deep-navy text,
teal `primary`, warm orange `accent`, larger radii. Headlines use the `font-display` class (Plus Jakarta Sans, loaded
with Inter from Google Fonts in each layout head: `family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800`).
- Marketing/public pages: big confident `font-display font-extrabold tracking-tight` headlines (hero `text-5xl lg:text-7xl`),
  a small uppercase accent-coloured eyebrow above each section heading, generous spacing (`py-16 lg:py-24`), sections
  alternating `bg-base-100` and `bg-base-200`, image cards with `rounded-3xl` photos, soft shadows and a hover lift,
  the main CTA as `btn btn-accent btn-lg shadow-lg shadow-accent/30`, small floating info cards overlapping hero imagery,
  a slim top utility bar (contact + socials) over a floating rounded navbar.
- Back office: same theme and fonts, but calm and data-dense. No marketing flourishes.
- Dark mode is a first-class theme (owner: "Make the dark mode also much better"), a deep "night sea" navy. In BOTH
  themes the roles are: page/section background `bg-base-200`, raised surface (card, navbar, modal, table) `bg-base-100`,
  borders/dividers/hover fills `base-300`. In dark, base-300 is the LIGHTEST of the three, so never use it as a large
  dark background. Never use `bg-white`, `bg-black`, `text-black`, `text-gray-*`, `border-gray-*` or hex colours.
  Text over photos: `text-white` on a `bg-gradient-to-t from-black/70` overlay (photos do not change with the theme).
  Shadows barely show on dark, so every card also needs its `border border-base-300`. Dark logo/illustration areas
  must not sit on a hard white box. Check each of your pages in both themes (`<html data-theme="dark">`).
- OVERRIDES everything above (owner, after seeing the first pass: "I don't like the gradient design please it looks
  very AI it should look natural like the modern websites"). Remove the tells of a generated template:
  NO gradients of any kind (backgrounds, text, borders, `bg-gradient-*`), NO coloured glows (`shadow-accent/30`,
  `shadow-primary/*` are banned; the CTA is a flat `btn btn-accent btn-lg`), no glassmorphism/backdrop blur, no blurred
  colour blobs, no neon-on-navy, no uppercase teal eyebrow on every section (at most one, on the hero, in
  `text-base-content/60`), no pill badges as decoration, no identical three-card rows repeated down the page.
  The dark theme is now a NEUTRAL near-black (no blue tint); light stays warm off-white.
  What "natural" means here: real photography doing the visual work, large confident type with tight leading, a strict
  grid with deliberate asymmetry, hairline `border-base-300` borders instead of shadows (one soft neutral `shadow-sm`
  at most), colour used sparingly (teal for links/selected state, orange only on the single primary action), plain
  language. Text over a photo sits on a flat `bg-black/45` scrim, not a gradient.
- Real data only: no testimonials, ratings, review counts or invented statistics anywhere.

## Rules
1. Semantic daisyUI colours only: `bg-base-100/200/300`, `text-base-content`, `text-base-content/70` (muted),
   `btn-primary`, `text-error`... No hardcoded palette classes (`bg-gray-50`, `text-teal-700`) and no `dark:` variants;
   the theme handles dark mode.
2. Components:
   - Buttons `btn btn-primary | btn-outline | btn-ghost | btn-error` (+ `btn-sm`). Amber `btn-accent` only for the main "Search trips"/"Pay" CTA.
   - Forms: `<label class="form-control w-full"><div class="label"><span class="label-text">Name</span></div><input class="input input-bordered w-full" /></label>`;
     `select select-bordered`, `textarea textarea-bordered`, `file-input file-input-bordered`, `checkbox`, `radio`, `toggle`.
     Field errors: `@error('x') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror` and add `input-error`.
   - Cards `card bg-base-100 border border-base-300` + `card-body`. Page sections sit on `bg-base-200`.
   - Tables: `<div class="overflow-x-auto"><table class="table">`; empty state row when there is no data.
   - Status: `badge badge-success` Paid, `badge-warning` Pending, `badge-error` Cancelled, `badge-ghost` other.
   - Flash messages: every page that can receive `session('success'|'error'|'status')` or `$errors` shows them as
     `<div role="alert" class="alert alert-success|alert-error">`.
   - Modals: native `<dialog id="x" class="modal"><div class="modal-box">…</div><form method="dialog" class="modal-backdrop"><button>close</button></form></dialog>`
     opened with `onclick="x.showModal()"`. Destructive Livewire actions: `wire:confirm="…"`.
   - Dropdown `<details class="dropdown">`, accordion `collapse collapse-arrow`, tabs `tabs tabs-bordered`,
     tooltip `tooltip` + `data-tip`, steps `steps`, KPIs `stats`/`stat`, pagination `join` + `btn btn-sm`,
     carousels: a plain `flex gap-2 overflow-x-auto snap-x` row.
   - Dates: native `<input type="date">` (use `min` to block the past). It submits `Y-m-d`; if the receiving controller
     parses another format, make the minimal change there.
3. Responsive from 360px wide. Tables scroll horizontally; forms stack on mobile.
4. Accessibility: every input labelled, images have `alt`, icon-only buttons have `aria-label`, headings in order.
5. Keep ALL Blade logic, route names, form field names, and every variable a controller passes. Do not invent data.
   Delete dead markup rather than hiding it. Never use the ferry name "MV Aireen" anywhere.

## Page shells (contracts between agents; do not change them)
- Public: `@include('partials.header')` … `@include('components.navigation')` … content … `@include('partials.footer')`.
  Header opens `<html>`/`<body class="min-h-screen flex flex-col bg-base-100 text-base-content">`; footer closes them.
- Back office: a page is exactly `@include('admin.partials.header')` … content … `@include('admin.partials.footer')`
  (same with `staff.`). The header renders `<head>`, the daisyUI drawer, the top navbar and opens
  `<main class="p-4 lg:p-6 space-y-6">`; the footer closes it and renders the sidebar. Pages contain NO outer wrapper,
  margin offsets, or includes of `*.components.navigation` / `*.components.sidebar` (remove those includes from your pages).
  Page header pattern: `<div class="flex flex-wrap items-center justify-between gap-3"><h1 class="text-2xl font-bold">Title</h1><div>actions</div></div>`.
- Every `<head>` sets the theme before paint:
  `<script>document.documentElement.dataset.theme = localStorage.getItem('color-theme') ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>`
  and each navbar has `<button id="theme-toggle" aria-label="Toggle dark mode">` containing two SVGs with ids
  `theme-toggle-dark-icon` and `theme-toggle-light-icon` (both `class="hidden"`; resources/js/darkmode.js shows the right one).

## Livewire
- Classes in `app/Livewire`, views in `resources/views/livewire`. Embed in the existing Blade pages
  (`<livewire:bookings-table scope="admin" />`); keep the existing controllers/routes that render those pages.
  Livewire injects its own scripts; add nothing to the layouts for it.
- Use it where live behaviour matters: live search (`wire:model.live.debounce.300ms`), filters, `WithPagination`,
  `#[Url]` for search/filter state, `wire:poll.5s` for data other people change (seat availability, new messages,
  dashboard numbers), `wire:loading` feedback. Static content pages stay plain Blade.
- SECURITY: public properties are client-tamperable. Mark ids/scope with `#[Locked]`, validate every input, and
  re-check authorisation inside `mount()` AND every action (back office: `abort_unless(in_array(auth()->user()?->type, [...]), 403)`;
  `User::type` is the string 'admin' or 'staff').
- When a Livewire component replaces a controller search/list/AJAX endpoint, delete the now-dead controller method,
  its route and its view. Admin and staff pages that were copy-pasted twins should share ONE component with a `scope` prop.

## Working rules
- Other agents are editing other files right now. Edit only the files your brief gives you. `routes/web.php` is shared:
  touch only the lines for your own pages, re-read the file immediately before each edit, never reorder or reformat it.
- Hooks: a "Fact-Forcing Gate" denies the first edit/creation of each file. When denied, reply with the facts it asks
  for (callers, affected API, data shapes, and the owner's instruction quoted above), then retry the same call.
  If a "Blast Radius" hook holds a command, do NOT retry it; carry on without it and say so in your report.
- Do not run `npm run build`, migrations against MySQL, or `php artisan serve`. The MySQL database is NOT migrated yet.
- Verify before reporting:
  1. `php -l` on every PHP file you changed.
  2. Render your pages for real with a temporary feature test at `tests/Feature/Tmp<YourArea>Test.php`
     (`use RefreshDatabase;`, `$this->seed();`, `actingAs(User::where('email','admin@gmail.com')->first())` for back office,
     GET each page, `assertOk()`; use `Livewire::test(Component::class)` for components) run with
     `php artisan test --filter=Tmp<YourArea>Test` (SQLite in-memory). DELETE that file before you finish.
  3. Grep your files for leftover `data-modal-`, `data-dropdown-`, `flowbite`, `tw-elements`, `slick`, ` dark:`.
- Report (under 350 words): what you built (Livewire components + what is live about them), files deleted,
  what you verified and how, anything not done or not verified.

## ART DIRECTION v2 for the PUBLIC site (supersedes earlier look-and-feel notes where they conflict)
The owner's verdicts so far, verbatim: "The UI is very lacking in my opinion"; "I don't like the gradient design please it
looks very AI it should look natural like the modern websites"; "it has like a backlight color make it natural";
"the next sailing is so plain I really don't like it"; "the date picker in here should be the best UI in here instead of
entering a number it should be a visualization"; "Verything on the public page should be fun and interactable."
So the target is NOT minimal and NOT a component-kit look. It is a crafted, playful, tactile ferry product.
- daisyUI is only a base (theme tokens, a few resets). On public pages build the visible components yourself in Tailwind:
  custom segmented controls, steppers (− 1 +) instead of number inputs, chips, big tap targets, custom selects where a
  native one looks poor. Do not ship a default-looking `input`, `select`, `table` or `card` on a public page.
- Fun and interactable: every section gives the visitor something to do or something that responds: hover and press
  states with real feedback (scale .98 on press, 150ms ease-out), things that move when touched (tilt, slide, flip,
  count), live data that updates (Livewire `wire:poll`, countdowns), skeletons / `wire:loading` feedback, keyboard
  support. One orchestrated entrance per page at most; no fade-up on every section. Always respect
  `prefers-reduced-motion` and never block the task behind an animation.
- Still banned: gradients as decoration, coloured glows/backlights, glassmorphism, neon-on-navy, floating pill
  containers with glow, uppercase eyebrow labels on every heading, rows of identical cards, emoji icons, invented
  numbers/testimonials. Depth comes from real 3D (transforms, the WebGL hero), hard-edged offset shadows or hairline
  borders, layered imagery; colour from the theme (teal primary, orange accent for THE action) plus the brand motif:
  the five flat vinta-sail stripes (#d7263d #f2b705 #1b9e5a #1769c2 #e8590c) used sparingly as a signature.
- Type: `font-display` (Bricolage Grotesque) for headings and big numerals, Inter for text. Themes: light = paper/ink
  neutral, dark = neutral near-black; check both, plus ~380px width.
- Verify like a designer: the app is RUNNING at http://127.0.0.1:8000 on a seeded MySQL database. After changing classes
  run `npm run build` (allowed now, takes 2s), open your real page in the Browser pane, take screenshots, critique them
  honestly against the verdicts above, and iterate at least three rounds. Exercise the interactions for real (click,
  type, keyboard). Report what you saw, not what you intended. Do not run `php artisan serve` or migrations on MySQL.

## BACK OFFICE v2 (admin and staff). Supersedes earlier back-office look notes where they conflict
The owner's verdict, verbatim, on the current admin dashboard: "I don't like the UI right now on the admin side or back
office side please redesign and make it better". What they were looking at: a white sidebar with plain links, four
identical white stat cards, an empty bar chart, a small "recent bookings" table, a lot of dead space. It reads as a
default admin template. Their taste from the public site applies here too: no decorative gradients, no glows, no blur;
but also not bare, not default-looking controls, nothing cramped, and it must work on a phone.
Concept: the harbour office console of a small ferry line. A working tool: denser than the public site, calm, quick to
scan, with the same brand (Bricolage Grotesque for headings and big numerals, Inter for text, teal primary, orange only
for a warning/attention accent, the five vinta stripes #d7263d #f2b705 #1b9e5a #1769c2 #e8590c as a small signature).
Shared recipes. Everyone uses these exact patterns so the two halves match:
- Shell: sidebar is ink in BOTH themes (`bg-neutral text-neutral-content`), 16rem wide, with the same wordmark lockup the
  public navbar now uses (resources/views/components/navigation.blade.php), nav grouped under quiet sentence-case group
  labels, active item = a `bg-neutral-content text-neutral` chip with a 3px vinta-stripe tick on its left edge, hover =
  `bg-neutral-content/10`. At the bottom: the signed-in user's name and role with a sign-out button. Below 1024px it
  becomes an off-canvas drawer (native dialog or the existing drawer), opened from the top bar. Top bar: `bg-base-100`
  hairline bottom border, breadcrumb + page title left; right: quick-find field (submits to the bookings list with its
  existing search query parameter), Manila date and time, theme toggle (`#theme-toggle` contract unchanged).
- Page: `bg-base-200` canvas, content max-width 96rem, page header = `font-display text-3xl font-bold` title, one line of
  muted description, primary action right-aligned (wraps under the title on phones).
- Panel: `rounded-2xl border border-base-300 bg-base-100`, header row inside with `font-display text-lg font-semibold`
  title and optional right-side control. No drop shadows on panels.
- Buttons: primary = `btn btn-primary` re-skinned to the site's button language (solid, 2px hard offset shadow in ink,
  translates down on press, no blur shadow); secondary = quiet outline; destructive = text-error outline, always behind a
  confirm dialog. One primary action per view.
- Status pill: small rounded-full pill with a leading dot: Paid/Completed = success, Pending/In Progress = warning,
  Cancelled/Refunded = error, others neutral. One Blade partial/component for it (admin/components/status.blade.php
  exists: restyle it, keep its interface).
- Table recipe: inside a Panel; toolbar row (search field with icon, filter chips or segmented control rather than bare
  selects where the options are few, result count); `thead` sticky, sentence-case column labels in `text-xs
  text-base-content/60`; rows 56-64px with hover `bg-base-200`; primary identifier in `font-semibold`, secondary line
  muted; numbers right-aligned `tabular-nums`; row actions as icon buttons with tooltips/aria-labels plus one text
  action; on phones each row becomes a stacked card (no horizontal page scroll); skeleton or opacity on `wire:loading`;
  a designed empty state (icon, one sentence, the action that fixes it); pagination partial livewire/fleet/pagination
  restyled to match.
- Forms: grouped into titled sections with helper text, labels above fields, custom-looking inputs (not daisyUI
  defaults: 44px height, `rounded-xl`, hairline border, strong focus ring), segmented controls for short fixed choices,
  inline `@error` text, sticky action bar (Cancel + primary) at the bottom on long forms. Keep every field name, route,
  method and validation exactly as is.
- Dialogs: native `<dialog>` as now, restyled: rounded-2xl, hairline border, title in font-display, actions right.
- Motion: only feedback (press, expand, row enter). `prefers-reduced-motion` respected. Dark mode first-class.
Rules: keep all behaviour, Livewire component public API, `#[Locked]`/role checks, polling intervals, route names, field
names and validation. Do not remove anything another agent added today: Settings has a "Vehicle and cargo rates"
section, the ferry form has a vehicle deck capacity field, the booking preview lists cargo (all guarded so they render
nothing until the owner runs a pending migration; `Schema::hasTable('cargo_rates')`). Never run migrations/seeders on
MySQL. Never use the name "MV Aireen".
BROWSER for back-office work: do NOT sign in inside the shared Browser pane (mcp__Claude_Browser__*): while a session is
signed in there, every public page redirects to /admin and breaks the agents working on the public site. Use the separate
Chrome driven by the chrome-devtools tools instead (ToolSearch "chrome-devtools" to load mcp__plugin_ecc_chrome-devtools__*:
new_page, navigate_page, fill, click, take_screenshot, resize_page, evaluate_script, list_console_messages); it has its
own cookies. Sign in there at http://127.0.0.1:8000/login with the seeded admin from database/seeders/UsersSeeder.php
(staff account is there too; check the staff role once). Another back-office agent shares that Chrome: open your own
page with new_page, and call select_page for YOUR page immediately before every action or screenshot, then check the URL
in the result is yours; if it is not, select and redo. Set `document.documentElement.dataset.theme` yourself before each
screenshot (the stored theme is shared). Look at 1440, 1024 and 390 wide, light and dark.
