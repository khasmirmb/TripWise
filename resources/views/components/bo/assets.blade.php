{{-- Styles and behaviour of the bo controls. Every control includes this; Livewire puts it in <head> once per page,
     also when a control first appears in a later Livewire update. --}}
@php app('livewire')->forceAssetInjection(); @endphp
@assets
<style>
    .bo-field { position: relative; min-width: 0; }
    .bo-label { display: block; width: fit-content; margin-bottom: .375rem; font-size: .8125rem; font-weight: 600; line-height: 1.25rem; cursor: default; }
    .bo-label i { font-style: normal; color: oklch(var(--er)); }
    .bo-hint, .bo-error { margin-top: .375rem; font-size: .8125rem; line-height: 1.25rem; }
    .bo-hint { color: oklch(var(--bc) / .65); }
    .bo-error { font-weight: 500; color: oklch(var(--er)); }
    .bo-control { position: relative; }

    /* The real field lies unseen under the crafted one: it validates, posts and carries wire:model */
    .bo-native { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; pointer-events: none; }

    .bo-trigger, .bo-number {
        position: relative; display: flex; align-items: center; width: 100%; min-height: 2.75rem;
        border: 1px solid oklch(var(--bc) / .22); border-radius: .75rem; background: oklch(var(--b1)); color: oklch(var(--bc));
        font-size: .9375rem; text-align: left; transition: border-color .15s ease-out, box-shadow .15s ease-out;
    }
    .bo-trigger { gap: .625rem; padding: .375rem .75rem .375rem .875rem; cursor: pointer; }
    .bo-trigger > svg { flex: none; width: 1.25rem; height: 1.25rem; color: oklch(var(--bc) / .6); transition: transform .15s ease-out; }
    .bo-trigger:hover:not(:disabled), .bo-number:hover { border-color: oklch(var(--bc) / .55); }
    .bo-trigger[aria-expanded="true"] { border-color: oklch(var(--bc)); box-shadow: 3px 3px 0 0 oklch(var(--bc)); }
    .bo-trigger[aria-expanded="true"] > .bo-chevron { transform: rotate(180deg); }
    .bo-trigger:disabled, .bo-number:has(input:disabled) { background: oklch(var(--b2)); color: oklch(var(--bc) / .5); cursor: not-allowed; }
    .bo-trigger[aria-invalid="true"], .bo-number:has([aria-invalid="true"]) { border-color: oklch(var(--er)); }
    .bo-trigger:focus-visible, .bo-pop :is(button, [tabindex]):focus-visible, .bo-number:focus-within, .bo-photo-in:focus-visible + div .bo-photo { outline: 2px solid oklch(var(--bc)); outline-offset: 2px; }
    .bo-value { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 500; }
    .bo-value[data-empty] { font-weight: 400; color: oklch(var(--bc) / .6); }
    .bo-value small { margin-left: .375rem; font-size: .8125rem; font-weight: 400; color: oklch(var(--bc) / .6); }
    .bo-thumb { flex: none; width: 2.5rem; height: 1.75rem; border-radius: .375rem; object-fit: cover; background: oklch(var(--b2)); }

    /* Popovers live in the browser's top layer, so no parent can clip them */
    .bo-pop {
        position: fixed; inset: auto; margin: 0; padding: 0; overflow: hidden; color: oklch(var(--bc)); background: oklch(var(--b1));
        border: 1px solid oklch(var(--bc)); border-radius: 1rem; box-shadow: 4px 4px 0 0 oklch(var(--bc));
    }
    .bo-pop:popover-open { display: flex; flex-direction: column; animation: bo-pop .14s ease-out; }
    @keyframes bo-pop { from { opacity: 0; transform: translateY(-4px); } }

    .bo-find { position: relative; flex: none; border-bottom: 1px solid oklch(var(--b3)); }
    .bo-find svg { position: absolute; left: .875rem; top: .875rem; width: 1rem; height: 1rem; color: oklch(var(--bc) / .5); pointer-events: none; }
    .bo-find input { width: 100%; height: 2.75rem; padding: 0 .875rem 0 2.375rem; border: 0; background: transparent; font-size: 1rem; outline: none; }
    .bo-find[data-quiet] { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); border: 0; }
    .bo-list { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: .375rem; outline: none !important; }
    .bo-option { display: flex; align-items: center; gap: .75rem; min-height: 2.75rem; padding: .375rem .625rem; border-radius: .625rem; font-size: .9375rem; line-height: 1.25rem; cursor: pointer; }
    .bo-option[data-at] { background: oklch(var(--bc) / .08); }
    .bo-option:active { background: oklch(var(--bc) / .14); }
    .bo-option[aria-selected="true"] { font-weight: 600; }
    .bo-option > span { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .bo-option small { display: block; font-size: .8125rem; font-weight: 400; color: oklch(var(--bc) / .65); }
    .bo-option svg { flex: none; width: 1.25rem; height: 1.25rem; color: oklch(var(--p)); }
    .bo-option .bo-thumb { width: 3.5rem; height: 2.375rem; }
    .bo-none { padding: .75rem .625rem; font-size: .875rem; color: oklch(var(--bc) / .65); }

    /* Calendar and clock keys: raised when they can be pressed, as on the public trip search */
    .bo-cal { padding: .75rem; overflow-y: auto; }
    .bo-head { display: flex; align-items: center; justify-content: space-between; gap: .25rem; margin-bottom: .375rem; }
    .bo-round { display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border: 1px solid oklch(var(--b3)); border-radius: 999px; transition: border-color .15s ease-out, transform .15s ease-out; }
    .bo-round:hover:not(:disabled) { border-color: oklch(var(--bc) / .5); }
    .bo-round:active:not(:disabled) { transform: scale(.9); }
    .bo-round:focus-visible { outline: 2px solid oklch(var(--bc)); outline-offset: 2px; }
    .bo-round:disabled { opacity: .3; cursor: not-allowed; }
    .bo-round svg { width: 1.25rem; height: 1.25rem; }
    .bo-title { display: inline-flex; align-items: center; gap: .25rem; min-height: 2.75rem; padding: 0 .625rem; border-radius: .75rem; font-family: "Bricolage Grotesque", Inter, sans-serif; font-size: 1.125rem; font-weight: 700; }
    .bo-title:hover { background: oklch(var(--bc) / .06); }
    .bo-title svg { width: 1rem; height: 1rem; transition: transform .15s ease-out; }
    .bo-title[aria-expanded="true"] svg { transform: rotate(180deg); }
    .bo-week { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); }
    .bo-week > * { padding: 2px; }
    .bo-week > [role="columnheader"] { padding-block: .25rem; text-align: center; font-size: .75rem; color: oklch(var(--bc) / .6); }
    .bo-key {
        display: grid; place-items: center; width: 100%; height: 2.75rem; border-radius: .75rem; background: oklch(var(--bc) / .06); box-shadow: 0 2px 0 oklch(var(--bc) / .14);
        font-family: "Bricolage Grotesque", Inter, sans-serif; font-size: .9375rem; font-weight: 700; font-variant-numeric: tabular-nums;
        transition: transform .12s ease-out, box-shadow .12s ease-out, background-color .12s ease-out;
    }
    .bo-key:hover:not([aria-disabled="true"]) { transform: translateY(-1px); box-shadow: 0 3px 0 oklch(var(--bc) / .22); }
    .bo-key:active:not([aria-disabled="true"]) { transform: translateY(2px); box-shadow: none; }
    .bo-key[aria-pressed="true"] { color: oklch(var(--pc)); background: oklch(var(--p)); box-shadow: 0 2px 0 oklch(var(--bc) / .5); }
    .bo-key[aria-disabled="true"] { color: oklch(var(--bc) / .35); background: none; box-shadow: none; cursor: not-allowed; }
    .bo-key[data-today] span { padding: 0 .375rem; border-radius: 999px; box-shadow: 0 0 0 1.5px currentColor; }
    .bo-years { display: grid; grid-template-columns: repeat(4, 1fr); gap: .5rem .375rem; max-height: 19.5rem; overflow-y: auto; padding: .25rem .25rem .5rem; }
    .bo-foot { display: flex; justify-content: space-between; margin-top: .5rem; padding-top: .375rem; border-top: 1px solid oklch(var(--b3)); }
    .bo-text { min-height: 2.75rem; padding: 0 .625rem; border-radius: .625rem; font-size: .875rem; font-weight: 600; }
    .bo-text:hover:not(:disabled) { background: oklch(var(--bc) / .06); }
    .bo-text:focus-visible { outline: 2px solid oklch(var(--bc)); outline-offset: 2px; }
    .bo-text:disabled { opacity: .4; }
    .bo-month { animation: bo-right .22s cubic-bezier(.2, .8, .2, 1); }
    [data-dir="-1"] > .bo-month { animation-name: bo-left; }
    @keyframes bo-right { from { opacity: 0; transform: translateX(20px); } }
    @keyframes bo-left { from { opacity: 0; transform: translateX(-20px); } }
    .bo-clock { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: .5rem .375rem; }
    .bo-clock-name { margin: .875rem 0 .375rem; font-size: .8125rem; font-weight: 600; color: oklch(var(--bc) / .65); }
    .bo-type { width: 100%; height: 2.75rem; padding: 0 .75rem; border: 1px solid oklch(var(--bc) / .22); border-radius: .75rem; background: oklch(var(--b1)); font-size: 1rem; }
    .bo-type:focus { outline: 2px solid oklch(var(--bc)); outline-offset: 1px; }

    /* Number: a stepper, or a money field when it has a prefix */
    .bo-number input { flex: 1; min-width: 0; width: 100%; height: 2.625rem; padding: 0 .875rem; border: 0; background: transparent; font-size: 1rem; font-weight: 600; font-variant-numeric: tabular-nums; outline: none; appearance: textfield; -moz-appearance: textfield; }
    .bo-number input::-webkit-inner-spin-button, .bo-number input::-webkit-outer-spin-button { margin: 0; appearance: none; -webkit-appearance: none; }
    .bo-number[data-stepper] input { padding: 0 .25rem; text-align: center; }
    .bo-number b { padding-left: .875rem; font-weight: 600; color: oklch(var(--bc) / .6); }
    .bo-number b + input { padding-left: .5rem; }
    .bo-step { display: grid; place-items: center; flex: none; width: 2.75rem; height: 2.625rem; border-radius: .6875rem; transition: background-color .15s ease-out, transform .15s ease-out; }
    .bo-step:hover:not(:disabled) { background: oklch(var(--bc) / .08); }
    .bo-step:active:not(:disabled) { transform: scale(.88); }
    .bo-step:focus-visible { outline: 2px solid oklch(var(--bc)); outline-offset: -3px; }
    .bo-step:disabled { opacity: .3; cursor: not-allowed; }
    .bo-step svg { width: 1.125rem; height: 1.125rem; }

    /* Segmented: the chosen one is a raised card on a hard ink edge */
    .bo-choices { display: flex; flex-wrap: wrap; gap: .5rem; }
    .bo-choices label { position: relative; flex: 1 1 auto; min-width: 0; }
    .bo-choices input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
    .bo-choices label > span {
        display: flex; flex-direction: column; justify-content: center; min-height: 2.75rem; height: 100%; padding: .5rem 1rem; border: 1px solid oklch(var(--bc) / .22); border-radius: .75rem;
        background: oklch(var(--b1)); font-size: .9375rem; font-weight: 500; line-height: 1.25rem; text-align: center; transition: transform .12s ease-out, box-shadow .12s ease-out, border-color .12s ease-out;
    }
    .bo-choices small { font-size: .8125rem; font-weight: 400; color: oklch(var(--bc) / .65); }
    .bo-choices input:hover + span { border-color: oklch(var(--bc) / .55); }
    .bo-choices input:active + span { transform: scale(.98); }
    .bo-choices input:checked + span { border-color: oklch(var(--bc)); box-shadow: 3px 3px 0 0 oklch(var(--bc)); font-weight: 700; }
    .bo-choices input:focus-visible + span { outline: 2px solid oklch(var(--bc)); outline-offset: 2px; }
    .bo-choices input:disabled { cursor: not-allowed; }
    .bo-choices input:disabled + span { opacity: .45; }
    .bo-choices[data-bad] label > span { border-color: oklch(var(--er)); }

    /* Photo: the real file input covers the drop zone, so click, keyboard and drop are the browser's own */
    .bo-photo-in { position: absolute; inset: 0; z-index: 1; width: 100%; height: 100%; opacity: 0; cursor: pointer; font-size: 0; }
    .bo-photo { position: relative; display: grid; place-items: center; aspect-ratio: 3 / 2; max-height: 18rem; width: 100%; overflow: hidden; border: 2px dashed oklch(var(--bc) / .3); border-radius: 1rem; background: oklch(var(--b1)); text-align: center; transition: border-color .15s ease-out, background-color .15s ease-out, box-shadow .15s ease-out; }
    .bo-control:hover > div > .bo-photo { border-color: oklch(var(--bc) / .6); }
    .bo-photo[data-full] { border: 1px solid oklch(var(--bc) / .22); background: oklch(var(--b2)); }
    .bo-photo[data-over] { border: 2px solid oklch(var(--bc)); box-shadow: 4px 4px 0 0 oklch(var(--bc)); }
    .bo-photo[data-bad] { border-color: oklch(var(--er)); }
    .bo-photo img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; }
    .bo-photo-ask { padding: 1rem; font-size: .9375rem; }
    .bo-photo-ask svg { width: 1.75rem; height: 1.75rem; margin: 0 auto .5rem; color: oklch(var(--bc) / .6); }
    .bo-photo-ask strong { display: block; font-weight: 600; }
    .bo-photo-ask small { font-size: .8125rem; color: oklch(var(--bc) / .65); }
    .bo-photo-bar { position: relative; display: flex; align-items: center; gap: .75rem; min-height: 2.75rem; margin-top: .375rem; font-size: .8125rem; }
    .bo-photo-bar span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: oklch(var(--bc) / .7); }
    .bo-photo-bar button { position: relative; z-index: 2; }

    .bo-dialog { width: min(100% - 2rem, var(--bo-dialog, 34rem)); max-width: none; max-height: min(100dvh - 2rem, 52rem); margin: auto; padding: 0; overflow: hidden; border: 1px solid oklch(var(--bc)); border-radius: 1.5rem; background: oklch(var(--b1)); color: oklch(var(--bc)); box-shadow: 6px 6px 0 0 oklch(var(--bc)); }
    .bo-dialog[open] { display: flex; flex-direction: column; animation: bo-dialog .18s ease-out; }
    .bo-dialog::backdrop { background: rgb(0 0 0 / .5); }
    @keyframes bo-dialog { from { opacity: 0; transform: translateY(12px); } }

    @media (prefers-reduced-motion: reduce) {
        .bo-field *, .bo-dialog, .bo-dialog * { animation: none !important; transition: none !important; }
    }
</style>
<script>
    (() => {
        let count = 0;
        const pad = (n) => String(n).padStart(2, '0');
        const iso = (d) => d.toISOString().slice(0, 10);
        const utc = (date) => new Date(date + 'T00:00:00Z');
        const say = (date, options) => utc(date).toLocaleDateString('en-US', { timeZone: 'UTC', ...options });
        const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });

        // What every control shares: it mirrors one real field and never holds a value of its own
        const base = {
            uid: '', open: false, value: '', off: false, bad: false, problem: '', min: '', max: '',

            start(root) {
                this.uid = 'bo' + ++count;
                this.root = root;
                this.field = root.querySelector('[data-bo-field]');
                this.trigger = root.querySelector('[data-bo-trigger]') ?? this.field;
                this.pop = root.querySelector('[popover]');

                // Livewire may swap options, limits or the error state at any time
                this.seen = new MutationObserver(() => {
                    if (this.field._x_model && this.field.tagName === 'SELECT') this.field._x_forceModelUpdate(this.field._x_model.get());
                    this.sync();
                });
                this.seen.observe(this.field, {
                    childList: true, subtree: true, characterData: true, attributes: true,
                    attributeFilter: ['value', 'disabled', 'required', 'min', 'max', 'step', 'aria-invalid', 'aria-describedby', 'data-hint', 'data-image', 'data-current'],
                });
                this.field.addEventListener('input', () => this.sync());
                this.field.addEventListener('change', () => this.sync());
                this.field.addEventListener('invalid', (event) => this.refuse(event));
                if (this.trigger !== this.field) this.field.addEventListener('focus', () => this.trigger.focus());
                this.begin?.();
                this.sync();
            },

            sync() {
                const field = this.field;
                if (this.value !== field.value) this.problem = '';
                this.value = field.value;
                this.off = field.matches(':disabled');
                this.bad = field.getAttribute('aria-invalid') === 'true';
                this.min = field.min || '';
                this.max = field.max || '';
                this.read?.();
                // Element references, not ids: rows cloned from a template would repeat the ids.
                // Only when needed, because setting them is itself an attribute change that calls sync() again
                const notes = [...this.root.querySelectorAll('[data-bo-note]')];
                const told = this.trigger.ariaDescribedByElements ?? [];
                if (! this.trigger.hasAttribute('aria-describedby') || notes.length !== told.length || notes.some((note, i) => note !== told[i])) this.trigger.ariaDescribedByElements = notes;
            },

            set(value) {
                if (String(value) === this.field.value) return;
                this.field.value = value;
                this.tell();
            },

            tell() {
                ['input', 'change', 'blur'].forEach((type) => this.field.dispatchEvent(new Event(type, { bubbles: type !== 'blur' })));
            },

            // The browser's own bubble would point at the unseen field, so the reason is written under the control
            refuse(event) {
                event.preventDefault();
                this.problem = this.field.validity.valueMissing ? 'This is required.' : this.field.validationMessage;
                const first = [...(this.field.form?.elements ?? [])].find((el) => el.willValidate && ! el.validity.valid);
                if (first === this.field) setTimeout(() => {
                    this.trigger.focus();
                    this.trigger.scrollIntoView({ block: 'nearest' });
                });
            },

            show() {
                if (this.open || this.off) return;
                this.open = true;
                this.pop.showPopover();
                this.enter();
                this.place();
                // The list and the calendar draw themselves on the next tick, and only then have a height
                Alpine.nextTick(() => this.place());
            },

            hide(back = true) {
                if (! this.open) return;
                this.open = false;
                if (this.pop.isConnected) this.pop.hidePopover();
                if (back) this.trigger.focus({ preventScroll: true });
            },

            leave(event) {
                const to = event.type === 'focusout' ? event.relatedTarget : event.target;
                if (! this.open || ! to || this.trigger.contains(to) || this.pop.contains(to)) return;
                this.commit?.();
                this.hide(false);
            },

            // Under the trigger, or above it when there is more room there
            place(event) {
                if (! this.open || (event?.target instanceof Node && this.pop.contains(event.target))) return;
                const at = this.trigger.getBoundingClientRect();
                if (event && (at.bottom < 0 || at.top > innerHeight)) return this.hide(false);
                const style = this.pop.style;
                style.maxHeight = '';
                style.width = Math.min(innerWidth - 20, Math.max(at.width, this.wide)) + 'px';
                const height = this.shrinks ? Math.min(380, this.pop.offsetHeight) : this.pop.offsetHeight;
                const below = innerHeight - at.bottom - 16;
                const above = at.top - 16;
                const up = height > below && above > below;
                const room = up ? above : below;
                style.left = Math.max(8, Math.min(at.left, innerWidth - this.pop.offsetWidth - 12)) + 'px';
                if (height > room && ! this.shrinks) {
                    style.top = Math.max(8, innerHeight - height - 12) + 'px';
                    style.bottom = 'auto';
                    style.maxHeight = innerHeight - 20 + 'px';
                } else {
                    style.top = up ? 'auto' : at.bottom + 6 + 'px';
                    style.bottom = up ? innerHeight - at.top + 8 + 'px' : 'auto';
                    style.maxHeight = Math.max(120, this.shrinks ? Math.min(room, 380) : room) + 'px';
                }
            },

            // Focus moves inside a group of keys with the arrows; the group is one Tab stop
            roam(event, columns) {
                const keys = [...event.currentTarget.querySelectorAll('button')];
                const at = keys.indexOf(event.target);
                const to = { ArrowLeft: at - 1, ArrowRight: at + 1, ArrowUp: at - columns, ArrowDown: at + columns, Home: 0, End: keys.length - 1 }[event.key];
                if (at < 0 || to === undefined) return;
                event.preventDefault();
                keys[to]?.focus();
            },
        };

        const kinds = {
            select: {
                wide: 240, shrinks: true, list: [], now: null, find: '', at: 0,

                read() {
                    const known = (o) => ({ value: o.value, label: o.textContent.trim(), hint: o.dataset.hint ?? '', image: o.dataset.image ?? '' });
                    this.list = [...this.field.options].filter((o) => o.value !== '' || ! this.field.required).map(known);
                    const chosen = this.field.selectedOptions[0];
                    this.now = chosen ? known(chosen) : null;
                },

                // "binan" finds Biñan
                plain(text) { return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim() },

                found() {
                    const words = this.plain(this.find).split(/\s+/).filter(Boolean);
                    return this.list.filter((o) => words.every((word) => this.plain(o.label + ' ' + o.hint).includes(word)));
                },

                // At most 50 are drawn, so a list of hundreds stays quick; the chosen one is always among them
                shown() {
                    const found = this.found();
                    const chosen = found.findIndex((o) => o.value === this.value);
                    const some = chosen < 50 ? found.slice(0, 50) : [found[chosen], ...found.slice(0, 49)];
                    const typed = this.find.trim();
                    const known = found.some((o) => [o.label, o.value].some((text) => this.plain(text) === this.plain(typed)));
                    return typed && ! known && 'add' in this.field.dataset ? [...some, { value: typed, label: `Add “${typed}”`, hint: 'Not in the list', add: true }] : some;
                },

                enter() {
                    this.find = '';
                    this.at = Math.max(0, this.shown().findIndex((o) => o.value === this.value));
                    const search = this.pop.querySelector('input');
                    // Touch: no on-screen keyboard until the search box is tapped
                    (matchMedia('(pointer: coarse)').matches ? this.pop.querySelector('[role=listbox]') : search).focus({ preventScroll: true });
                    this.reveal();
                },

                reveal() {
                    Alpine.nextTick(() => this.pop.querySelector('[data-at]')?.scrollIntoView({ block: 'nearest' }));
                },

                choose(option) {
                    if (! option) return;
                    if (option.add) this.field.add(new Option(option.value, option.value));
                    this.hide();
                    this.set(option.value);
                },

                // On the closed control: arrows open it, a letter opens it and starts the filter
                press(event) {
                    const letter = event.key.length === 1 && event.key !== ' ' && ! event.ctrlKey && ! event.metaKey && ! event.altKey;
                    if (! letter && ! ['ArrowDown', 'ArrowUp'].includes(event.key)) return;
                    if (! letter) event.preventDefault();
                    this.show();
                    if (letter) this.pop.querySelector('input').focus();
                },

                key(event) {
                    const last = this.shown().length - 1;
                    const to = { ArrowDown: this.at >= last ? 0 : this.at + 1, ArrowUp: this.at <= 0 ? last : this.at - 1, Home: 0, End: last }[event.key];
                    if (to !== undefined) {
                        this.at = Math.max(0, to);
                        this.reveal();
                    } else if (event.key === 'Enter') {
                        this.choose(this.shown()[this.at]);
                    } else if (event.key === 'Escape') {
                        this.hide();
                    } else {
                        if (event.key.length === 1 && ! event.ctrlKey && ! event.metaKey) this.pop.querySelector('input').focus();
                        return;
                    }
                    event.preventDefault();
                    event.stopPropagation();
                },
            },

            date: {
                wide: 372, cursor: today(), view: 'days', dir: 1,

                today,
                text() {
                    return say(this.value, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
                },
                title() {
                    return say(this.cursor, { month: 'long', year: 'numeric' });
                },
                full(date) {
                    return say(date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
                },
                may(date) {
                    return (! this.min || date >= this.min) && (! this.max || date <= this.max);
                },
                clamp(date) {
                    return this.min && date < this.min ? this.min : this.max && date > this.max ? this.max : date;
                },

                enter() {
                    this.view = 'days';
                    this.cursor = this.clamp(this.value || today());
                    this.land();
                },

                // The weeks of the month in front; null is a day of another month
                weeks() {
                    const month = this.cursor.slice(0, 7);
                    const first = utc(month + '-01');
                    const days = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();
                    const cells = [...Array(first.getUTCDay()).fill(null), ...Array.from({ length: days }, (_, i) => month + '-' + pad(i + 1))];
                    while (cells.length % 7) cells.push(null);
                    return Array.from({ length: cells.length / 7 }, (_, i) => cells.slice(i * 7, i * 7 + 7));
                },

                years() {
                    const year = Number(today().slice(0, 4));
                    const from = this.min ? Number(this.min.slice(0, 4)) : year - 100;
                    const to = this.max ? Number(this.max.slice(0, 4)) : year + 10;
                    return Array.from({ length: Math.max(1, to - from + 1) }, (_, i) => to - i);
                },

                land() {
                    Alpine.nextTick(() => {
                        const el = this.pop.querySelector(this.view === 'days' ? `[data-date="${this.cursor}"]` : `[data-year="${Number(this.cursor.slice(0, 4))}"]`);
                        el?.focus({ preventScroll: true });
                        if (this.view === 'years') el?.scrollIntoView({ block: 'nearest' });
                    });
                },

                move(date, focus = true) {
                    date = this.clamp(date);
                    this.dir = date < this.cursor ? -1 : 1;
                    this.cursor = date;
                    if (focus) this.land();
                },

                // Same day of another month, or that month's last day
                shift(months) {
                    const d = utc(this.cursor);
                    const day = d.getUTCDate();
                    d.setUTCDate(1);
                    d.setUTCMonth(d.getUTCMonth() + months);
                    d.setUTCDate(Math.min(day, new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)).getUTCDate()));
                    return iso(d);
                },
                stuck(by) {
                    const month = this.cursor.slice(0, 7);
                    return !! (by < 0 ? this.min && this.min.slice(0, 7) >= month : this.max && this.max.slice(0, 7) <= month);
                },

                pick(date) {
                    if (! this.may(date)) return;
                    this.hide();
                    this.set(date);
                },

                pickYear(year) {
                    this.view = 'days';
                    this.move(this.shift((year - Number(this.cursor.slice(0, 4))) * 12));
                },

                key(event) {
                    if (event.key === 'Escape') {
                        event.preventDefault();
                        event.stopPropagation();
                        return this.hide();
                    }
                    const by = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
                    let to;
                    if (event.target.dataset.year) {
                        const years = { ArrowLeft: 1, ArrowRight: -1, ArrowUp: 4, ArrowDown: -4 }[event.key];
                        if (! years) return;
                        to = this.shift(years * 12);
                    } else if (! event.target.dataset.date) {
                        return;
                    } else if (by || event.key === 'Home' || event.key === 'End') {
                        const d = utc(this.cursor);
                        d.setUTCDate(d.getUTCDate() + (by ?? (event.key === 'Home' ? -d.getUTCDay() : 6 - d.getUTCDay())));
                        to = iso(d);
                    } else if (event.key === 'PageUp' || event.key === 'PageDown') {
                        to = this.shift((event.key === 'PageUp' ? -1 : 1) * (event.shiftKey ? 12 : 1));
                    } else {
                        return;
                    }
                    event.preventDefault();
                    this.move(to);
                },
            },

            time: {
                wide: 372, typed: '',

                part() {
                    if (! this.value) return { h: null, m: null, pm: null };
                    const [h, m] = this.value.split(':').map(Number);
                    return { h: h % 12 || 12, m, pm: h >= 12 };
                },
                text() {
                    const { h, m, pm } = this.part();
                    return h === null ? '' : `${h}:${pad(m)} ${pm ? 'PM' : 'AM'}`;
                },

                enter() {
                    this.typed = '';
                    (matchMedia('(pointer: coarse)').matches ? this.pop.querySelector('.bo-key[tabindex="0"]') : this.pop.querySelector('input')).focus({ preventScroll: true });
                },

                // A key changes one part; an empty time starts at 8:00 AM
                turn(change) {
                    const now = this.part();
                    const { h, m, pm } = { ...(now.h === null ? { h: 8, m: 0, pm: false } : now), ...change };
                    this.typed = '';
                    this.set(pad(h % 12 + (pm ? 12 : 0)) + ':' + pad(m));
                },

                // "8:30", "0830", "8pm", "20:15"
                commit() {
                    if (this.typed.trim() === '') return true;
                    const found = this.typed.trim().match(/^(\d{1,2})(?:[:. ]?(\d{2}))?\s*(?:([ap])\.?m?\.?)?$/i);
                    let h = Number(found?.[1]);
                    const m = Number(found?.[2] ?? 0);
                    if (! found || h > 23 || m > 59) {
                        this.problem = 'Type a time like 8:30 AM.';
                        return false;
                    }
                    const half = found[3]?.toLowerCase();
                    if (half && h <= 12) h = h % 12 + (half === 'p' ? 12 : 0);
                    this.typed = '';
                    this.problem = '';
                    this.set(pad(h) + ':' + pad(m));
                    return true;
                },

                key(event) {
                    const typing = event.target.matches('input');
                    if (event.key !== 'Escape' && ! (typing && event.key === 'Enter')) return;
                    event.preventDefault();
                    event.stopPropagation();
                    if (event.key === 'Escape') this.typed = '';
                    if (this.commit()) this.hide();
                },
            },

            number: {
                begin() {
                    // Scrolling the page must not change a number
                    this.field.addEventListener('wheel', () => this.field.blur(), { passive: true });
                },
                stuck(by) {
                    const limit = by < 0 ? this.min : this.max;
                    return this.off || (this.value !== '' && limit !== '' && (by < 0 ? Number(this.value) <= Number(limit) : Number(this.value) >= Number(limit)));
                },
                bump(by) {
                    const was = this.field.value;
                    by < 0 ? this.field.stepDown() : this.field.stepUp();
                    if (this.field.value !== was) this.tell();
                },
            },

            photo: {
                current: '', preview: '', name: '', over: false, sent: 0,

                begin() {
                    this.model = [...this.field.attributes].find((a) => a.name.startsWith('wire:model'))?.value;
                    // Capture on the wrapper: a file that is refused never reaches Livewire's uploader
                    this.root.addEventListener('change', (event) => this.take(event), true);
                    this.root.addEventListener('livewire-upload-progress', (event) => this.sent = event.detail.progress);
                    this.root.addEventListener('livewire-upload-finish', () => this.sent = 0);
                    this.root.addEventListener('livewire-upload-error', () => {
                        this.sent = 0;
                        this.problem = 'The upload did not finish. Try again.';
                    });
                },

                read() {
                    this.current = this.field.dataset.current ?? '';
                    // A form reset empties the field; a Livewire upload outlives it, and init() watches that property instead
                    if (! this.model && ! this.field.files.length) this.drop();
                },

                take(event) {
                    this.over = false;
                    const file = this.field.files[0];
                    if (! file) return;
                    const types = this.field.accept.toLowerCase().split(',').map((type) => type.trim()).filter(Boolean);
                    const fits = ! types.length || types.some((type) => type.startsWith('.') ? file.name.toLowerCase().endsWith(type) : type.endsWith('/*') ? file.type.startsWith(type.slice(0, -1)) : file.type === type);
                    const max = Number(this.field.dataset.max);
                    const why = ! fits ? 'That file type is not accepted.' : max && file.size > max ? `That file is ${this.size(file.size)}. The limit is ${this.size(max)}.` : '';
                    if (why) {
                        event.stopImmediatePropagation();
                        this.field.value = '';
                        this.problem = why;
                        if (! this.model) this.drop();
                        return;
                    }
                    this.drop();
                    this.problem = '';
                    this.preview = URL.createObjectURL(file);
                    this.name = `${file.name}, ${this.size(file.size)}`;
                },

                size(bytes) {
                    return bytes < 1048576 ? Math.max(1, Math.round(bytes / 1024)) + ' KB' : (bytes / 1048576).toFixed(1).replace('.0', '') + ' MB';
                },

                drop() {
                    if (this.preview) URL.revokeObjectURL(this.preview);
                    this.preview = this.name = '';
                },

                clear() {
                    this.field.value = '';
                    this.drop();
                    if (this.model) Livewire.find(this.root.closest('[wire\\:id]').getAttribute('wire:id')).set(this.model, null);
                    else this.tell();
                    this.field.focus();
                },
            },
        };

        const install = () => Alpine.data('boField', (kind) => ({
            // One name only: x-model and @change on a control are evaluated in this scope too, and must reach the page's own data
            bo: { ...base, ...kinds[kind] },

            init() {
                this.bo.start(this.$el);
                this.$nextTick(() => {
                    const { field, model } = this.bo;
                    if (field._x_model) this.$watch(() => field._x_model.get(), () => this.$nextTick(() => this.bo.sync()));
                    if (kind === 'photo' && model) this.$watch(() => this.$wire.$get(model), (file) => file || this.bo.drop());
                });
            },

            destroy() {
                this.bo.seen.disconnect();
            },
        }));

        window.Alpine ? install() : document.addEventListener('alpine:init', install);
    })();
</script>
@endassets
