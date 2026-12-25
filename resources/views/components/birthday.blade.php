{{-- Date of birth: day, month and year in one field; posts name = Y-m-d like the date input it replaces.
     <x-birthday name="birthday1" :value="$saved" :travel="$departsAt" autofill required />   (old() and @error are handled here)
     <x-birthday name="party.0.birthday" wire:model="party.0.birthday" />                     (Livewire: the property holds Y-m-d)
     :travel (Carbon or Y-m-d) lets the line below mention a birthday before the trip. autofill is for the visitor's own birthday only.
     Plain script, because the passenger page loads no Alpine; without scripting the native date input shows and works.
     shortcut: the script runs with the first page load, so in Livewire one birthday field must be there from the start; use @assets if that changes --}}
@props(['name', 'label' => 'Date of birth', 'value' => null, 'error' => null, 'travel' => null, 'required' => false, 'autofill' => false])
@php
    require resource_path('views/components/bo/setup.php');

    $value = is_string($value) ? $value : '';
    $id = \Illuminate\Support\Str::slug($dot, '-');
    $today = now('Asia/Manila')->toDateString();
    $travel = $travel ? \Carbon\Carbon::parse($travel)->toDateString() : '';
    $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    $segment = 'relative block min-w-0 cursor-text px-3 pb-2 pt-2 transition-colors duration-150 hover:bg-base-200 focus-within:!bg-primary/10 motion-reduce:transition-none sm:px-4';
    $caption = 'block text-xs font-medium text-base-content/60';
    $input = 'block h-7 w-full min-w-0 bg-transparent p-0 text-base font-medium tabular-nums outline-none placeholder:font-normal placeholder:text-base-content/40';
    $line = 'mt-1 min-h-5 text-sm font-medium leading-5';
@endphp
<div data-field data-birthday @if ($message) data-invalid @endif {{ $wrap->class('group/field min-w-0') }}
    @if ($model && isset($__livewire)) x-effect="tripBirthday($el, $wire.$get('{{ $model }}'))" @endif>
    <div wire:ignore>
        <div data-native>
            <label class="relative block rounded-2xl border border-base-300 bg-base-100 px-4 pb-2 pt-2">
                <span class="{{ $caption }}">{{ $label }} @if ($required)<span class="text-error" aria-hidden="true">*</span>@endif</span>
                <input type="date" name="{{ $name }}" value="{{ $value }}" min="1900-01-01" max="{{ $today }}" @required($required) autocomplete="{{ $autofill ? 'bday' : 'off' }}" {{ $rest->class($input) }}>
            </label>
        </div>

        <fieldset data-parts data-today="{{ $today }}" data-travel="{{ $travel }}" hidden class="group/birth min-w-0">
            <legend class="mb-1.5 text-xs font-medium text-base-content/60">{{ $label }} @if ($required)<span class="text-error" aria-hidden="true">*</span>@endif</legend>
            <div class="relative">
                <div class="grid min-h-[3.75rem] grid-cols-[minmax(0,.8fr)_minmax(0,1.6fr)_minmax(0,1.1fr)] divide-x divide-base-300 rounded-2xl border border-base-300 bg-base-100 transition-colors hover:border-base-content/50 focus-within:border-primary focus-within:ring-1 focus-within:ring-primary group-data-[invalid]/field:!border-error group-data-[invalid]/field:focus-within:!ring-error motion-reduce:transition-none">
                    <label class="{{ $segment }} rounded-l-2xl">
                        <span class="{{ $caption }}">Day</span>
                        <input type="text" data-part="day" inputmode="numeric" placeholder="DD" autocomplete="{{ $autofill ? 'bday-day' : 'off' }}" aria-describedby="{{ $id }}-note {{ $id }}-error" class="{{ $input }}">
                    </label>
                    <label class="{{ $segment }}">
                        <span class="{{ $caption }}">Month</span>
                        <input type="text" data-part="month" inputmode="numeric" placeholder="Choose" autocomplete="{{ $autofill ? 'bday-month' : 'off' }}" role="combobox" aria-expanded="false" aria-haspopup="listbox" aria-autocomplete="none" aria-controls="{{ $id }}-months" aria-describedby="{{ $id }}-note {{ $id }}-error" class="{{ $input }} sm:pr-6">
                        <svg class="pointer-events-none absolute right-3 top-1/2 hidden size-4 -translate-y-1/2 text-base-content/50 transition-transform duration-150 group-has-[[aria-expanded=true]]/birth:rotate-180 motion-reduce:transition-none sm:block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                    </label>
                    <label class="{{ $segment }} rounded-r-2xl">
                        <span class="{{ $caption }}">Year</span>
                        <input type="text" data-part="year" inputmode="numeric" placeholder="YYYY" autocomplete="{{ $autofill ? 'bday-year' : 'off' }}" aria-describedby="{{ $id }}-note {{ $id }}-error" class="{{ $input }}">
                        <svg data-tick class="pointer-events-none absolute right-3 top-1/2 hidden size-5 -translate-y-1/2 text-success group-data-[done]/birth:block group-data-[invalid]/field:!hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                    </label>
                </div>

                <div data-months hidden class="absolute left-0 top-full z-40 mt-2 w-full scroll-mb-28 rounded-2xl border border-base-content bg-base-100 p-2 [box-shadow:4px_4px_0_0_oklch(var(--bc))] sm:left-[23%] sm:w-80">
                    <div id="{{ $id }}-months" role="listbox" aria-label="Month" class="grid grid-cols-3 gap-1.5">
                        @foreach ($months as $i => $month)
                            <button type="button" id="{{ $id }}-month-{{ $i + 1 }}" role="option" aria-selected="false" aria-label="{{ $month }}" tabindex="-1"
                                class="group/month flex min-h-12 items-center justify-between gap-1 rounded-xl border border-base-300 px-3 font-display text-lg font-bold transition duration-150 ease-out hover:-translate-y-0.5 hover:border-base-content active:translate-y-0 active:scale-95 aria-selected:border-primary aria-selected:bg-primary aria-selected:text-primary-content motion-reduce:transform-none motion-reduce:transition-none">
                                {{ substr($month, 0, 3) }}
                                <span class="font-sans text-xs font-medium tabular-nums text-base-content/60 group-aria-selected/month:text-primary-content" aria-hidden="true">{{ $i + 1 }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
            <span data-age hidden></span>
        </fieldset>
        @once
        <script>
            /* birthday-script */
            window.tripBirthday = (() => {
                const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
                const two = (number) => String(number).padStart(2, '0');
                const daysIn = (year, month) => new Date(Date.UTC(year, month, 0)).getUTCDate();
                const named = (text) => text ? MONTHS.filter((month) => month.toLowerCase().startsWith(text.toLowerCase())) : [];
                // "4", "04", "apr" and "April" are 4; 0 while it can still become several months, or none
                const toMonth = (text) => /^\d+$/.test(text) ? (text > 0 && text < 13 ? Number(text) : 0) : named(text).length === 1 ? MONTHS.indexOf(named(text)[0]) + 1 : 0;

                // A whole date in one piece, pasted or filled in: [day, month, year]. 04/05/1993 is read month first, as on Philippine forms.
                const parse = (text) => {
                    const month = (text.match(/[a-z]{3,}/gi) || []).map(toMonth).find(Boolean);
                    const numbers = text.match(/\d+/g) || [];
                    if (month) {
                        const [day, year] = [numbers.find((n) => n.length < 3), numbers.find((n) => n.length === 4)];
                        return day && year ? [day, month, year] : null;
                    }
                    let found = text.trim().match(/^(\d{4})\D+(\d{1,2})\D+(\d{1,2})(?!\d)/) || text.trim().match(/^((?:19|20)\d\d)(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])$/);
                    if (found) return found[2] > 12 ? null : [found[3], Number(found[2]), found[1]];
                    found = text.trim().match(/^(\d{1,2})\D+(\d{1,2})\D+(\d{4})(?!\d)/) || text.trim().match(/^(\d\d)(\d\d)(\d{4})$/);
                    if (! found) return null;
                    const [first, second] = [Number(found[1]), Number(found[2])];
                    return first > 12 ? (second > 12 ? null : [first, second, found[3]]) : [second, first, found[3]];
                };

                // What the three parts say: a value, or the part that is wrong and why
                const read = (d, m, y, today, travel) => {
                    const [day, month, year, full] = [Number(d), toMonth(m), Number(y), y.length === 4];
                    const wrong = (part, text) => ({ value: '', part, text });
                    if (day > 31 || d === '00') return wrong('day', 'The day is a number from 1 to 31.');
                    if (/^\d+$/.test(m) ? m > 12 || m === '00' : m && ! named(m).length) return wrong('month', 'Choose a month, or type 1 to 12.');
                    if (full && year < 1900) return wrong('year', 'Check the year: 1900 is the earliest.');
                    if (full && year > today.slice(0, 4)) return wrong('year', 'This date is in the future.');
                    const last = month && daysIn(full ? year : 2000, month);
                    if (month && day > last) return wrong('day', `${MONTHS[month - 1]} has only ${last} days${month === 2 && full ? ` in ${year}` : ''}.`);
                    if (! day || ! month || ! full) return { value: '', text: '' };

                    const value = `${y}-${two(month)}-${two(day)}`;
                    if (value > today) return wrong('year', 'This date is in the future.');
                    if (value === today) return { value, age: 0, text: 'Born today. Welcome aboard!' };

                    // A 29 February birthday falls on 1 March in other years, as on the server
                    const on = (in_) => day > daysIn(in_, month) ? `${in_}-03-01` : `${in_}-${two(month)}-${two(day)}`;
                    let next = Number(today.slice(0, 4));
                    if (on(next) < today) next++;
                    const [date, turns] = [on(next), next - year];
                    const spelled = `${MONTHS[date.slice(5, 7) - 1]} ${Number(date.slice(8))}`;
                    return { value, age: date === today ? turns : turns - 1, text: date === today ? `Turns ${turns} today. Happy birthday!`
                        : date === travel ? `Turns ${turns} on the day of the trip!`
                        : date < travel ? `Turns ${turns} on ${spelled}, before the trip`
                        : `Turns ${turns} on ${spelled}, ${next}` };
                };

                const setUp = (root) => {
                    const find = (selector) => root.querySelector(selector);
                    const native = find('[data-native] input');
                    const box = find('[data-parts]');
                    const [day, month, year] = ['day', 'month', 'year'].map((part) => find(`[data-part=${part}]`));
                    const parts = [day, month, year];
                    const pop = find('[data-months]');
                    const tiles = [...pop.querySelectorAll('button')];
                    const calm = matchMedia('(prefers-reduced-motion: reduce)');
                    const move = (el, from) => { if (! calm.matches) el.animate([from, { opacity: 1, transform: 'none' }], { duration: 160, easing: 'ease-out' }); };
                    let last = null;

                    const say = (text, bad) => {
                        const note = find('[data-note]');
                        note.toggleAttribute('data-bad', bad);
                        if (note.textContent === text) return; // read aloud once, not on every key
                        note.textContent = text;
                        if (text) move(note, { opacity: 0, transform: 'translateY(4px)' });
                    };
                    const compose = (quiet) => {
                        const now = read(day.value, month.value, year.value, box.dataset.today, box.dataset.travel);
                        const chosen = toMonth(month.value);

                        day.setCustomValidity(now.part === 'day' ? now.text : '');
                        month.setCustomValidity(now.part === 'month' ? now.text : month.value && ! chosen ? 'Choose a month, or type 1 to 12.' : '');
                        year.setCustomValidity(now.part === 'year' ? now.text : year.value && year.value.length < 4 ? 'Use all four digits of the year, like 1990.' : '');
                        tiles.forEach((tile, i) => tile.setAttribute('aria-selected', i + 1 === chosen));
                        if (chosen && ! pop.hidden) month.setAttribute('aria-activedescendant', tiles[chosen - 1].id);
                        else month.removeAttribute('aria-activedescendant');
                        find('[data-age]').textContent = ! now.value ? '' : now.age < 1 ? 'Under 1 year old' : `${now.age} ${now.age === 1 ? 'year' : 'years'} old`;
                        if (now.value && ! box.hasAttribute('data-done')) move(find('[data-tick]'), { opacity: 0, transform: 'scale(.4)' });
                        box.toggleAttribute('data-done', Boolean(now.value));
                        say(now.text, Boolean(now.part));

                        if (now.value && ! quiet) { // the server's message about the previous value
                            root.removeAttribute('data-invalid');
                            find('[data-error]').textContent = '';
                        }
                        if (now.value === last) return;
                        last = native.value = now.value;
                        if (! quiet) ['input', 'change'].forEach((type) => native.dispatchEvent(new Event(type, { bubbles: true })));
                    };
                    const put = (date) => { [day.value, month.value, year.value] = date ? [two(date[0]), MONTHS[date[1] - 1], date[2]] : ['', '', '']; };
                    const show = (open) => {
                        if (pop.hidden !== open) return;
                        pop.hidden = ! open;
                        month.setAttribute('aria-expanded', open);
                        compose(true);
                        if (! open) return;
                        move(pop, { opacity: 0, transform: 'translateY(-6px)' });
                        pop.scrollIntoView({ block: 'nearest', behavior: calm.matches ? 'auto' : 'smooth' });
                    };
                    const pick = (number) => { month.value = MONTHS[number - 1]; compose(); };
                    const onward = () => (day.value ? year : day).focus();

                    find('[data-native]').hidden = true;
                    box.hidden = false;
                    parts.forEach((el) => { el.required = native.required; el.dataset.required = 'Enter the day, month and year of birth.'; });
                    native.required = false;

                    root.addEventListener('input', (e) => {
                        const el = e.target;
                        if (el === native) return native.value !== last && (put(parse(native.value)), compose());
                        if (! parts.includes(el)) return;

                        const here = document.activeElement === el; // a browser filling the form must not move the focus
                        const whole = parse(el.value);
                        if (whole) {
                            put(whole);
                            compose();
                            return here && year.focus();
                        }
                        const done = /[\d a-z][\/.,\- ]$/i.test(el.value); // "5/" or "apr " means: next part
                        const typed = ! e.inputType?.startsWith('delete');
                        el.value = el === month ? el.value.replace(/[^a-z\d]/gi, '') : el.value.replace(/\D/g, '').slice(0, el === day ? 2 : 4);

                        const ready = el === day ? el.value.length === 2 || el.value > 3 || (done && el.value)
                            : el === month ? toMonth(el.value) && (! here || done || (/\d/.test(el.value) ? el.value.length === 2 || el.value > 1 : el.value.length > 2)) : false;
                        const next = typed && ready && (el === month || (el.value > 0 && el.value < 32)); // 31 may go with a month still to be changed
                        if (next && el === month) month.value = MONTHS[toMonth(month.value) - 1];
                        compose();
                        if (next && here) (el === day ? month : year).focus();
                    });
                    root.addEventListener('focusin', (e) => {
                        if (parts.includes(e.target)) e.target.select();
                        if (e.target === month) show(true);
                    });
                    root.addEventListener('click', (e) => {
                        const tile = tiles.indexOf(e.target.closest('button'));
                        if (tile >= 0) { pick(tile + 1); show(false); onward(); }
                        else if (parts.includes(e.target)) { e.target.select(); if (e.target === month) show(true); }
                    });
                    pop.addEventListener('mousedown', (e) => e.preventDefault()); // the month keeps the focus
                    root.addEventListener('focusout', (e) => {
                        if (e.target === month) {
                            if (toMonth(month.value)) month.value = MONTHS[toMonth(month.value) - 1];
                            show(false);
                        }
                        if (e.target === day && day.value > 0) day.value = two(Number(day.value));
                        const bad = parts.find((el) => ! el.validity.valid);
                        if (parts.includes(e.relatedTarget) || ! bad || ! parts.some((el) => el.value)) return;
                        say(bad.validity.customError && bad.value ? bad.validationMessage : bad.dataset.required, true);
                    });
                    root.addEventListener('keydown', (e) => {
                        const at = parts.indexOf(e.target);
                        if (e.key === 'Backspace' && at > 0 && ! e.target.value) {
                            e.preventDefault();
                            return parts[at - 1].focus();
                        }
                        if (e.target !== month) return;
                        const step = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: 3, ArrowUp: -3 }[e.key];
                        if (pop.hidden) {
                            if (e.key !== 'ArrowDown') return;
                            e.preventDefault();
                            return show(true);
                        }
                        if (step) {
                            e.preventDefault();
                            const from = toMonth(month.value);
                            pick(from ? (from + step + 11) % 12 + 1 : 1);
                        } else if (e.key === 'Enter') {
                            e.preventDefault();
                            show(false);
                            if (toMonth(month.value)) onward();
                        } else if (e.key === 'Escape') {
                            e.stopPropagation();
                            show(false);
                        }
                    });
                    // Back button: the browser puts the old date back in the hidden input only
                    addEventListener('pageshow', () => { if (native.value !== last) { put(parse(native.value)); compose(); } });

                    put(parse(native.value));
                    compose(true);
                    return (value) => { if (value !== last) { put(parse(value)); compose(true); } };
                };

                const ready = new WeakMap();
                return Object.assign((root, value) => {
                    if (! ready.has(root)) ready.set(root, setUp(root));
                    if (value !== undefined) ready.get(root)(value ?? '');
                }, { read, parse, toMonth });
            })();
            /* end birthday-script */
        </script>
        @endonce
    </div>

    {{-- One line for the live words and the error, always there so nothing jumps --}}
    <div class="grid *:[grid-area:1/1]">
        <p id="{{ $id }}-note" data-note wire:ignore role="status" class="{{ $line }} text-base-content/80 data-[bad]:text-error group-data-[invalid]/field:invisible"></p>
        <p id="{{ $id }}-error" data-error class="{{ $line }} text-error">{{ $message }}</p>
    </div>
    <script>tripBirthday(document.currentScript.parentElement);</script>
</div>
