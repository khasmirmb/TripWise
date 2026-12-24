@include('partials.header')

    @include('components.navigation')

    @include('layouts.itinerary')

    @include('layouts.progress', ['step' => 2])

    @php
        // The look of every field on this step, shared with layouts/contact-info and layouts/passenger-info:
        // one bordered box that holds its own small label, so the whole box is the tap target
        $field = 'relative block cursor-text rounded-2xl border border-base-300 bg-base-100 px-4 pb-2 pt-2 transition-colors hover:border-base-content/50 focus-within:border-primary focus-within:ring-1 focus-within:ring-primary group-data-[invalid]/field:!border-error group-data-[invalid]/field:focus-within:!ring-error motion-reduce:transition-none';
        $fieldLabel = 'block text-xs font-medium text-base-content/60';
        $fieldInput = 'peer block h-7 w-full min-w-0 bg-transparent p-0 pr-6 text-base font-medium outline-none placeholder:font-normal placeholder:text-base-content/35';
        $fieldError = 'mt-1.5 text-sm font-medium text-error empty:hidden';
        // Appears once what is typed passes the field's own rule
        $fieldTick = '<svg class="pointer-events-none absolute right-3.5 top-1/2 hidden size-5 -translate-y-1/2 text-success peer-[:not(:placeholder-shown):valid]:block group-data-[invalid]/field:!hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>';

        $money = fn ($amount) => '₱ ' . number_format($amount, 2);
        $party = $passenger . ' ' . ($passenger == 1 ? 'passenger' : 'passengers');
        $total = ($dep_sched_price + (is_null($return_date) ? 0 : $ret_sched_price)) * $passenger;
        $submit = 'group btn btn-primary transition-transform duration-150 ease-out active:scale-[.98] data-[busy]:pointer-events-none data-[busy]:opacity-70 motion-reduce:transition-none';
    @endphp

    <main class="flex-1 bg-base-200">
        {{-- No bottom padding below lg: the page ends in its sticky total bar --}}
        <div class="mx-auto grid max-w-7xl gap-x-10 gap-y-8 px-4 pt-8 sm:pt-12 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:pb-16">
            <form id="passenger-form" action="{{ route('booking.payment.show') }}" method="POST" class="min-w-0 space-y-5">
                @csrf

                <div class="pb-3">
                    <h1 class="font-display text-4xl font-extrabold leading-none tracking-tight sm:text-5xl">Who is travelling?</h1>
                    <p class="mt-3 max-w-2xl text-base-content/70 sm:text-lg">Type each name the way it appears on a valid ID: it is checked at boarding. Fields marked <span class="text-error">*</span> are needed.</p>
                </div>

                @if ($errors->any())
                    <div role="alert" class="flex items-start gap-3 rounded-2xl border border-error bg-error/10 p-4 text-sm font-medium">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5 shrink-0 text-error" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" /></svg>
                        Some details are missing or incorrect. Please check the fields marked below.
                    </div>
                @endif

                <section class="rounded-3xl border border-base-300 bg-base-100 px-4 py-5 sm:px-6 sm:py-6" aria-labelledby="contact-heading">
                    <h2 id="contact-heading" class="font-display text-xl font-bold tracking-tight">Contact information</h2>
                    <p class="mb-5 mt-1 text-sm text-base-content/70">Your e-ticket and any change to your trip are sent to this email address and mobile number.</p>

                    @include('layouts.contact-info')
                </section>

                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-1 pt-4">
                    <h2 class="font-display text-xl font-bold tracking-tight">{{ $passenger == 1 ? 'Passenger' : 'Passengers' }}</h2>
                    <p class="text-sm text-base-content/70" data-ready-line hidden><span data-ready class="font-semibold text-base-content"></span> ready</p>
                </div>

                @include('layouts.passenger-info')

                <div class="pt-2">
                    <button type="button" class="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 font-semibold text-base-content/70 transition-colors hover:bg-base-300 hover:text-base-content" onclick="history.back()">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" /></svg>
                        Back
                    </button>
                </div>
            </form>

            {{-- Trip summary: the same boarding pass as the step before --}}
            <aside class="min-w-0 lg:sticky lg:top-24" aria-labelledby="trip-summary-heading">
                <div class="overflow-hidden rounded-3xl border border-base-300 bg-base-100">
                    <div class="flex h-1.5" aria-hidden="true">
                        @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)
                            <span class="flex-1" style="background:{{ $stripe }}"></span>
                        @endforeach
                    </div>

                    <div class="p-6">
                        <h2 id="trip-summary-heading" class="text-sm font-medium text-base-content/60">Your trip</h2>
                        <p class="mt-1 font-display text-xl font-bold leading-snug tracking-tight">{{ $origin }} to {{ $destination }}</p>
                        <p class="mt-1 text-sm text-base-content/70">{{ is_null($return_date) ? 'One way' : 'Round trip' }}, {{ $party }}</p>
                    </div>

                    @foreach (array_filter([
                        'Departure' => [$origin, $destination, $depart_date, $dep_sched_type, $dep_sched_price],
                        'Return' => is_null($return_date) ? null : [$destination, $origin, $return_date, $ret_sched_type, $ret_sched_price],
                    ]) as $label => [$from, $to, $date, $type, $price])
                        {{-- Perforation --}}
                        <div class="relative" aria-hidden="true">
                            <span class="absolute -left-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-300 bg-base-200"></span>
                            <span class="absolute -right-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-300 bg-base-200"></span>
                            <div class="mx-6 border-t-2 border-dashed border-base-300"></div>
                        </div>
                        <div class="p-6">
                            <p class="text-sm font-medium text-base-content/60">{{ $label }}</p>
                            <p class="mt-1 font-display text-lg font-bold">{{ \Carbon\Carbon::parse($date)->format('D, M j, Y') }}</p>
                            <p class="text-sm">{{ $from }} to {{ $to }}</p>
                            <div class="mt-3 flex items-baseline justify-between gap-3 text-sm">
                                <span>{{ $type }} &times; {{ $passenger }}</span>
                                <span class="whitespace-nowrap font-semibold tabular-nums">{{ $money($price * $passenger) }}</span>
                            </div>
                        </div>
                    @endforeach

                    {{-- One pip per passenger: ticked when complete, and a shortcut to that card --}}
                    <div class="border-t border-base-300 px-6 py-5" data-pips hidden>
                        <p class="text-sm font-medium text-base-content/60">Passenger details, <span data-ready></span> ready</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @for ($x = 1; $x <= $passenger; $x++)
                                <button type="button" data-pip="{{ $x }}" aria-label="Go to passenger {{ $x }}"
                                    class="grid size-11 place-items-center rounded-full border-2 border-dashed border-base-content/40 font-display text-sm font-bold transition duration-150 ease-out hover:border-base-content active:scale-95 data-[complete]:border-solid data-[complete]:border-primary data-[complete]:bg-primary data-[complete]:text-primary-content motion-reduce:transition-none motion-reduce:active:scale-100">
                                    {{ $x }}
                                </button>
                            @endfor
                        </div>
                    </div>

                    <div class="border-t border-base-300 bg-base-200/60 p-6">
                        <p class="text-sm font-medium">Total for {{ $party }}</p>
                        <p class="mt-1 whitespace-nowrap font-display text-4xl font-bold leading-none tracking-tight tabular-nums">{{ $money($total) }}</p>
                        <button type="submit" form="passenger-form" data-submit class="{{ $submit }} btn-lg mt-5 hidden w-full lg:inline-flex">
                            <span class="loading loading-spinner loading-sm hidden group-data-[busy]:inline-block" aria-hidden="true"></span>
                            Continue to payment
                        </button>
                    </div>
                </div>
                <p class="mt-3 px-1 text-sm text-base-content/60">A service charge may apply depending on the payment method you choose in the next step.</p>
            </aside>

            {{-- Phones and tablets: the total and the next action stay within reach --}}
            <div class="sticky bottom-0 z-30 -mx-4 border-t border-base-300 bg-base-100 px-4 py-3 lg:hidden">
                <div class="mx-auto flex max-w-2xl items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs text-base-content/60">Total for {{ $party }}</p>
                        <p class="whitespace-nowrap font-display text-xl font-bold leading-tight tabular-nums">{{ $money($total) }}</p>
                    </div>
                    <button type="submit" form="passenger-form" data-submit class="{{ $submit }} min-h-12 shrink-0 px-5">
                        <span class="loading loading-spinner loading-sm hidden group-data-[busy]:inline-block" aria-hidden="true"></span>
                        Continue to payment
                    </button>
                </div>
            </div>
        </div>
    </main>

    {{-- Plain script: this page has no Livewire component, so Alpine is not loaded here.
         Without it the form still works: every card open, a native date input, the server's messages. --}}
    <script>
        (() => {
            const form = document.getElementById('passenger-form');
            const all = (selector, root = form) => [...root.querySelectorAll(selector)];
            const cards = all('[data-passenger]');
            const today = new Date();

            // The controls of a field that count: not the ones swapped out of the page
            const controls = (box) => all('input, select', box).filter((el) => el.willValidate && ! el.closest('[hidden]'));
            const fine = (box) => controls(box).every((el) => el.validity.valid);
            const said = (el) => el.validity.valueMissing ? el.dataset.required || 'This is needed.'
                : el.validity.customError ? el.validationMessage
                : el.dataset.format || el.validationMessage;

            // Shows or clears the message under a field; true when the field is fine
            const check = (box) => {
                const bad = controls(box).find((el) => ! el.validity.valid);
                box.toggleAttribute('data-invalid', !! bad);
                box.querySelector('[data-error]').textContent = bad ? said(bad) : '';
                return ! bad;
            };

            form.noValidate = true; // messages go next to the field instead of in a browser bubble

            // Date of birth: three quick parts fill the real (now hidden) date input
            all('[data-birthday]').forEach((box) => {
                const native = box.querySelector('[data-native] input');
                const [month, day, year] = ['month', 'day', 'year'].map((part) => box.querySelector(`[data-part=${part}]`));
                const [y, m, d] = native.value.split('-').map(Number);

                if (y) {
                    [month.value, day.value, year.value] = [m, d, y];
                }
                [month, day, year].forEach((el) => { el.required = true; el.dataset.required = 'Enter the month, day and year of birth.'; });
                day.dataset.format = 'The day is a number from 1 to 31.';
                year.dataset.format = 'Use all four digits of the year, like 1990.';
                box.querySelector('[data-native]').hidden = true;
                box.querySelector('[data-parts]').hidden = false;

                const compose = () => {
                    const [yy, mm, dd] = [year.value, month.value, day.value].map(Number);
                    const date = new Date(yy, mm - 1, dd);
                    const filled = month.value && day.value && year.value.length === 4;
                    const real = yy >= 1900 && date.getMonth() === mm - 1 && date.getDate() === dd;
                    const problem = ! filled ? '' : ! real ? 'That date does not exist. Check the month, day and year.' : date > today ? 'The date of birth cannot be in the future.' : '';
                    const age = today.getFullYear() - yy - (today < new Date(today.getFullYear(), mm - 1, dd) ? 1 : 0);

                    year.setCustomValidity(problem);
                    native.value = filled && ! problem ? [yy, String(mm).padStart(2, '0'), String(dd).padStart(2, '0')].join('-') : '';
                    box.querySelector('[data-age]').textContent = ! native.value ? '' : age < 1 ? 'Under 1 year old' : `${age} ${age === 1 ? 'year' : 'years'} old`;
                };

                day.addEventListener('input', () => {
                    day.value = day.value.replace(/\D/g, '');
                    if (day.value.length === 2 || day.value > 3) year.focus(); // no day starts with 4 to 9
                });
                year.addEventListener('input', () => { year.value = year.value.replace(/\D/g, ''); });
                [month, day, year].forEach((el) => el.addEventListener('input', compose));
                compose();
            });

            // Passenger cards: one open at a time, ticked when complete
            const open = (card) => cards.forEach((c) => {
                c.toggleAttribute('data-open', c === card);
                c.querySelector('[data-panel]').classList.toggle('hidden', c !== card);
                c.querySelector('[data-toggle]').setAttribute('aria-expanded', c === card);
            });
            const refresh = () => {
                const ready = cards.filter((card) => {
                    const typed = (name) => card.querySelector(`[name^=${name}]`).value.trim();
                    const done = all('[data-field]', card).every(fine);

                    card.toggleAttribute('data-complete', done);
                    document.querySelector(`[data-pip="${card.dataset.passenger}"]`).toggleAttribute('data-complete', done);
                    card.querySelector('[data-title]').textContent = [typed('firstname'), typed('middlename'), typed('lastname')].filter(Boolean).join(' ') || `Passenger ${card.dataset.passenger}`;
                    card.querySelector('[data-status]').textContent = done
                        ? `${card.querySelector('[name^=gender]:checked').value}, ${card.querySelector('[data-age]').textContent}`
                        : card.hasAttribute('data-open') ? 'Name, gender and date of birth' : 'Details still needed';

                    return done;
                }).length;

                document.querySelectorAll('[data-ready]').forEach((el) => { el.textContent = `${ready} of ${cards.length}`; });
            };
            const goTo = (card) => {
                open(card);
                refresh();
                card.scrollIntoView({ block: 'nearest' });
                card.querySelector('input[type=text]').focus({ preventScroll: true });
            };

            cards.forEach((card, i) => {
                card.querySelector('[data-toggle]').addEventListener('click', () => { open(card.hasAttribute('data-open') ? null : card); refresh(); });
                document.querySelector(`[data-pip="${card.dataset.passenger}"]`).addEventListener('click', () => goTo(card));

                const next = card.querySelector('[data-next]');
                if (! next) return;
                next.hidden = false;
                next.addEventListener('click', () => {
                    const bad = all('[data-field]', card).filter((box) => ! check(box));
                    refresh();
                    if (bad.length) return controls(bad[0]).find((el) => ! el.validity.valid).focus();

                    // On to the next passenger still to fill in, or to the button when everyone is done
                    const to = [...cards.slice(i + 1), ...cards.slice(0, i)].find((c) => ! c.hasAttribute('data-complete'));
                    if (to) return goTo(to);
                    open(null);
                    refresh();
                    all('[data-submit]', document).find((button) => button.offsetParent).focus();
                });
            });
            all('[data-pips], [data-ready-line]', document).forEach((el) => { el.hidden = false; });

            // "The contact person is travelling": passenger 1 takes their name, last word as the last name
            const same = form.querySelector('[data-same]');
            const contact = form.elements['contact-person'];
            const copy = () => {
                if (! same.checked) return;
                const words = contact.value.trim().split(/\s+/).filter(Boolean);
                form.elements.firstname1.value = words.slice(0, Math.max(1, words.length - 1)).join(' ');
                form.elements.lastname1.value = words.length > 1 ? words.at(-1) : '';
                ['firstname1', 'lastname1'].forEach((name) => check(form.elements[name].closest('[data-field]')));
                refresh();
            };
            same.closest('[data-same-wrap]').hidden = false;
            same.addEventListener('change', copy);
            contact.addEventListener('input', copy);

            const email = form.elements.email;
            const again = form.elements['confirm-email'];

            form.addEventListener('input', (e) => {
                const box = e.target.closest('[data-field]');

                again.setCustomValidity(again.value && again.value !== email.value ? 'The two email addresses do not match.' : '');
                if (e.target === email && again.value) check(again.closest('[data-field]'));
                if (box?.hasAttribute('data-invalid')) check(box); // a message goes away as soon as it is fixed
                refresh();
            });
            // Leaving a field with something in it checks it; empty ones wait for Next or Continue
            form.addEventListener('focusout', (e) => {
                const box = e.target.closest('[data-field]');

                if (box && ! box.contains(e.relatedTarget) && controls(box).some((el) => el.type === 'radio' ? el.checked : el.value)) check(box);
            });
            form.addEventListener('submit', (e) => {
                const bad = all('[data-field]').filter((box) => ! check(box));

                refresh();
                if (! bad.length) return all('[data-submit]', document).forEach((button) => { button.dataset.busy = ''; });

                e.preventDefault();
                const card = bad[0].closest('[data-passenger]');
                if (card) { open(card); refresh(); }
                controls(bad[0]).find((el) => ! el.validity.valid).focus({ preventScroll: true });
                bad[0].scrollIntoView({ block: 'center' });
            });
            // Coming back with the browser's Back button must not leave the buttons spinning
            addEventListener('pageshow', () => all('[data-submit]', document).forEach((button) => { delete button.dataset.busy; }));

            refresh();
            open(cards.find((card) => card.querySelector('[data-invalid]')) ?? cards.find((card) => ! card.hasAttribute('data-complete')) ?? null);
            refresh();
        })();
    </script>

@include('partials.footer')
