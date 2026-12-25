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
        $fieldError = 'mt-1 min-h-5 text-sm font-medium leading-5 text-error'; // its line is always there, so rows never move
        // Appears once what is typed passes the field's own rule
        $fieldTick = '<svg class="pointer-events-none absolute right-3.5 top-1/2 hidden size-5 -translate-y-1/2 text-success peer-[:not(:placeholder-shown):valid]:block group-data-[invalid]/field:!hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>';

        $money = fn ($amount) => '₱ ' . number_format($amount, 2);
        $party = $passenger . ' ' . ($passenger == 1 ? 'passenger' : 'passengers');
        // The chosen sailings, and the vehicles and cargo that travel on each of them
        $cargo = \App\Models\CargoRate::priced(session('cargo'));
        $legs = array_filter([
            'Departure' => [\App\Models\Schedules::with('ferries')->find($dep_sched_id), $dep_sched_type, $dep_sched_price, $riders[0]],
            'Return' => is_null($return_date) ? null : [\App\Models\Schedules::with('ferries')->find($ret_sched_id), $ret_sched_type, $ret_sched_price, $riders[1]],
        ]);
        $total = collect($legs)->sum(fn ($leg) => $leg[3]->sum('price') + $cargo->sum('total'));
        // The fare types on offer, with the share each takes off; a discount set to 0% in Settings is not
        $fareTypes = array_filter(\App\Models\Passenger::discounts(), fn ($share, $type) => $share > 0 || $type === 'Regular', ARRAY_FILTER_USE_BOTH);
        $travelDay = $legs['Departure'][0]->departsAt();
        // Teal on a hard ink edge that it sinks into when pressed, like "Book a trip" in the navbar
        $submit = 'group btn btn-primary shadow-[3px_3px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[5px_5px_0_0_oklch(var(--bc))] active:!translate-x-[3px] active:!translate-y-[3px] active:shadow-none data-[busy]:pointer-events-none data-[busy]:opacity-70 motion-reduce:transition-none';
    @endphp

    <main class="flex-1 bg-base-200">
        {{-- No bottom padding below lg: the page ends in its sticky total bar --}}
        <div class="mx-auto grid max-w-7xl gap-x-10 gap-y-8 px-4 pt-8 sm:pt-12 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:pb-16">
            <form id="passenger-form" data-total="{{ $total }}" data-travel="{{ $travelDay->toDateString() }}"
                data-young="Senior citizens are {{ \App\Models\Passenger::SENIOR_AGE }} or older on {{ $travelDay->format('M j, Y') }}." action="{{ route('booking.payment.show') }}" method="POST" class="min-w-0 space-y-5">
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

                <section class="rounded-3xl border border-base-300 bg-base-100 px-4 pb-2 pt-5 sm:px-6 sm:pt-6" aria-labelledby="contact-heading">
                    <h2 id="contact-heading" class="font-display text-xl font-bold tracking-tight">Contact information</h2>
                    <p class="mb-5 mt-1 text-sm text-base-content/70">Your e-ticket and any change to your trip are sent to this email address and mobile number.</p>

                    @include('layouts.contact-info')
                </section>

                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-1 pt-4">
                    <h2 class="font-display text-xl font-bold tracking-tight">{{ $passenger == 1 ? 'Passenger' : 'Passengers' }}</h2>
                    <p class="text-sm text-base-content/70" data-ready-line hidden><span data-ready class="font-semibold text-base-content"></span> ready</p>
                    @if (count($fareTypes) > 1)
                        <p class="w-full text-sm text-base-content/70">Senior citizens, PWDs and students can choose a lower fare{{ $passenger == 1 ? '' : ', for themselves only: companions pay the full fare' }}. Bring the ID: without it, the difference is paid at the port.</p>
                    @endif
                </div>

                @include('layouts.passenger-info')

                <div class="pt-2">
                    <a href="{{ route('booking.schedule.show') }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 font-semibold text-base-content/70 transition-colors hover:bg-base-300 hover:text-base-content">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" /></svg>
                        Back to sailings
                    </a>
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

                    @foreach ($legs as $label => [$sched, , , $own])
                        @php
                            $departs = \Carbon\Carbon::parse("{$sched->departure_date} {$sched->departure_time}");
                            $arrives = \Carbon\Carbon::parse("{$sched->arrival_date} {$sched->arrival_time}");
                        @endphp
                        {{-- Perforation --}}
                        <div class="relative" aria-hidden="true">
                            <span class="absolute -left-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-300 bg-base-200"></span>
                            <span class="absolute -right-3 top-1/2 size-6 -translate-y-1/2 rounded-full border border-base-300 bg-base-200"></span>
                            <div class="mx-6 border-t-2 border-dashed border-base-300"></div>
                        </div>
                        <div class="p-6">
                            <div class="flex items-center justify-between gap-3">
                                <p class="text-sm font-medium text-base-content/60">{{ $label }}</p>
                                <a href="{{ route('booking.schedule.show') }}" class="-my-2 inline-flex min-h-11 items-center rounded text-sm font-semibold text-primary underline-offset-4 hover:underline">Change<span class="sr-only"> {{ strtolower($label) }}</span></a>
                            </div>
                            <p class="mt-1 font-display text-lg font-bold">{{ $departs->format('D, M j') }}</p>
                            <p class="text-sm tabular-nums">{{ $departs->format('g:i A') }} to {{ $arrives->format($arrives->isSameDay($departs) ? 'g:i A' : 'g:i A (D, M j)') }}, {{ $sched->ferries->name }}</p>
                            <div class="mt-3 space-y-1.5 text-sm">
                                @foreach ($own->groupBy('type') as $type => $places)
                                    <div class="flex items-baseline justify-between gap-3">
                                        <span>{{ $type }} &times; {{ $places->count() }}</span>
                                        <span class="whitespace-nowrap font-semibold tabular-nums">{{ $money($places->sum('price')) }}</span>
                                    </div>
                                @endforeach
                                @foreach ($cargo as $line)
                                    <div class="flex items-baseline justify-between gap-3">
                                        <span class="min-w-0 break-words">{{ $line->name }} &times; {{ $line->quantity }}</span>
                                        <span class="whitespace-nowrap font-semibold tabular-nums">{{ $money($line->total) }}</span>
                                    </div>
                                @endforeach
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
                        <dl data-savings hidden class="mb-4 space-y-1.5 border-b border-base-300 pb-4 text-sm"></dl>
                        <p class="text-sm font-medium">Total for {{ $party }}</p>
                        <p data-sum aria-live="polite" class="mt-1 whitespace-nowrap font-display text-4xl font-bold leading-none tracking-tight tabular-nums">{{ $money($total) }}</p>
                        @include('booking.partials.seats-live', ['form' => 'passenger-form'])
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
                        <p data-saved="Total for {{ $party }}" class="truncate text-xs text-base-content/60">Total for {{ $party }}</p>
                        <p data-sum class="whitespace-nowrap font-display text-xl font-bold leading-tight tabular-nums">{{ $money($total) }}</p>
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

            // Passenger cards: one open at a time, ticked when complete
            const open = (card) => cards.forEach((c) => {
                c.toggleAttribute('data-open', c === card);
                c.querySelector('[data-panel]').classList.toggle('hidden', c !== card);
                c.querySelector('[data-toggle]').setAttribute('aria-expanded', c === card);
            });
            const peso = (amount) => '₱ ' + amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const typed = (card, name) => card.querySelector(`[name^=${name}]`).value.trim();

            // Fare types: only shows what the server will work out again. Every price comes with the page.
            const priceFares = () => {
                const lines = [];

                cards.forEach((card) => {
                    const box = card.querySelector('[data-fare]');
                    if (! box) return;

                    // Mixed classes: every fare type costs what this passenger's own class does
                    const places = all('[data-class] :checked', card);
                    if (places.length) all('input', box).filter((el) => el.dataset.percent).forEach((el) => {
                        const prices = [...JSON.parse(box.dataset.prices), ...places.map((place) => +place.dataset.price)];
                        el.dataset.off = prices.reduce((sum, price) => sum + Math.round(price * el.dataset.percent) / 100, 0);
                        el.parentElement.querySelector('[data-price-now]').textContent = peso(prices.reduce((sum, price) => sum + price, 0) - el.dataset.off);
                    });

                    const fare = box.querySelector(':checked');
                    const senior = box.querySelector('[value=Senior]');
                    const born = card.querySelector('[data-native] input').value;
                    const old = born && `${+born.slice(0, 4) + {{ \App\Models\Passenger::SENIOR_AGE }}}${born.slice(4)}` <= form.dataset.travel;
                    const young = born && ! old && fare === senior;

                    const id = +fare.dataset.off ? card.dataset.proof ?? 'matched' : 'matched'; // no ID check on the page: nothing to wait for

                    controls(box).forEach((el) => el.setCustomValidity('')); // the fare chosen before keeps its message otherwise
                    fare.setCustomValidity(young ? form.dataset.young : {
                        none: 'Add a photo of the ID, or choose Regular.',
                        checking: 'One moment, the photo is being read.',
                        unread: 'Take another photo, or ask our staff.',
                    }[id] ?? '');
                    if (box.hasAttribute('data-invalid')) check(box);

                    const suggest = Boolean(senior && old && fare !== senior);
                    const hint = suggest ? `{{ \App\Models\Passenger::SENIOR_AGE }} or older: Senior citizen is ${senior.dataset.percent}% off.` : '';
                    const line = box.querySelector('[data-suggest]');
                    box.toggleAttribute('data-suggest', suggest);
                    if (line.textContent !== hint) line.textContent = hint; // read aloud once, not on every key

                    // Only a matched ID lowers the total now; one that waits for staff pays the regular fare
                    if (+fare.dataset.off && ! young && id === 'matched') {
                        const initial = typed(card, 'lastname').slice(0, 1);
                        const name = `${typed(card, 'firstname') || `passenger ${card.dataset.passenger}`}${initial && ` ${initial}.`}`.replace(/(^|\s)\S/g, (letter) => letter.toUpperCase());
                        lines.push([`${fare.dataset.label}, ${name}, ${fare.dataset.percent}% off`, +fare.dataset.off]);
                    }
                });

                const saved = lines.reduce((sum, [, off]) => sum + off, 0);
                const list = document.querySelector('[data-savings]');

                list.hidden = ! lines.length;
                list.replaceChildren(...lines.map(([text, off]) => {
                    const row = document.createElement('div');
                    row.className = 'flex items-baseline justify-between gap-3';
                    row.append(document.createElement('dt'), document.createElement('dd'));
                    row.firstChild.className = 'min-w-0 break-words';
                    row.firstChild.textContent = text;
                    row.lastChild.className = 'whitespace-nowrap font-semibold tabular-nums text-success';
                    row.lastChild.textContent = `- ${peso(off)}`;
                    return row;
                }));
                const short = document.querySelector('[data-saved]');
                short.textContent = saved ? `Total, ${peso(saved)} off` : short.dataset.saved;
                document.querySelectorAll('[data-sum]').forEach((el) => {
                    const total = peso(form.dataset.total - saved);
                    if (el.textContent === total) return;
                    el.textContent = total;
                    if (! matchMedia('(prefers-reduced-motion: reduce)').matches) el.animate([{ transform: 'translateY(-6px)' }, { transform: 'none' }], { duration: 220, easing: 'ease-out' });
                });
            };
            const refresh = () => {
                priceFares();
                const ready = cards.filter((card) => {
                    const fare = card.querySelector('[data-fare] :checked');
                    const done = all('[data-field]', card).every(fine);

                    card.toggleAttribute('data-complete', done);
                    document.querySelector(`[data-pip="${card.dataset.passenger}"]`).toggleAttribute('data-complete', done);
                    card.querySelector('[data-title]').textContent = [typed(card, 'firstname'), typed(card, 'middlename'), typed(card, 'lastname')].filter(Boolean).join(' ') || `Passenger ${card.dataset.passenger}`;
                    card.querySelector('[data-status]').textContent = done
                        ? `${card.querySelector('[name^=gender]:checked').value}, ${card.querySelector('[data-age]').textContent}${fare && fare.value !== 'Regular' ? `, ${fare.dataset.label} fare` : ''}`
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
                const id = card.querySelector('[data-id-check]');
                if (id) card.dataset.proof = id.dataset.state;
                card.addEventListener('id-check', (e) => { card.dataset.proof = e.detail.state; refresh(); });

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
                ['firstname1', 'lastname1'].map((name) => form.elements[name].closest('[data-field]')).filter((box) => box.hasAttribute('data-invalid')).forEach(check);
                refresh();
            };
            same.closest('[data-same-wrap]').hidden = false;
            same.addEventListener('change', copy);
            contact.addEventListener('input', copy);

            // The counts per class were chosen with the sailing: taking a class hands your own to a passenger who had it
            const places = all('[data-class] input');
            const had = new Map();
            const remember = () => places.filter((el) => el.checked).forEach((el) => had.set(el.name, el.value));
            remember();
            addEventListener('pageshow', remember); // the browser may put back what was chosen
            form.addEventListener('change', (e) => {
                if (! had.has(e.target.name)) return;
                const leg = e.target.name.slice(0, 9); // class_dep or class_ret
                const other = places.filter((el) => el.name.startsWith(leg) && el.name !== e.target.name && el.checked && el.value === e.target.value).at(-1);
                const swap = other && places.find((el) => el.name === other.name && el.value === had.get(e.target.name));
                if (swap) {
                    swap.checked = true;
                    all('[data-swapped]').forEach((line) => { line.textContent = ''; });
                    e.target.closest('[data-class]').querySelector('[data-swapped]').textContent = `Swapped: passenger ${other.name.slice(9)} is now in ${swap.value}.`;
                }
                remember();
                refresh();
            });

            const email = form.elements.email;
            const again = form.elements['confirm-email'];

            form.addEventListener('input', (e) => {
                const box = e.target.closest('[data-field]');

                again.setCustomValidity(again.value && again.value !== email.value ? 'The two email addresses do not match.' : '');
                if (e.target === email && again.closest('[data-field]').hasAttribute('data-invalid')) check(again.closest('[data-field]'));
                if (box?.hasAttribute('data-invalid')) check(box); // a message goes away as soon as it is fixed
                refresh();
            });
            // Leaving a field with something in it checks it; empty ones wait for Next or Continue
            const leave = (box) => controls(box).some((el) => el.type === 'radio' ? el.checked : el.value) && check(box);
            let pressing = null; // pressing a label blurs its field first: that is not leaving it
            form.addEventListener('pointerdown', (e) => { pressing = e.target.closest('[data-field]'); });
            ['pointerup', 'pointercancel'].forEach((type) => addEventListener(type, () => { pressing = null; }));
            form.addEventListener('focusout', (e) => {
                const box = e.target.closest('[data-field]');

                // Nor is switching windows, as the photo picker does
                if (! box || box.contains(e.relatedTarget) || box === pressing || ! document.hasFocus()) return;
                leave(box);
                if (e.target === email && again.value) leave(again.closest('[data-field]'));
                // The senior fare depends on the birthdate, so leaving that one checks the fare too
                const fare = box.hasAttribute('data-birthday') && box.parentElement.querySelector('[data-fare]');
                if (fare && fare !== pressing) check(fare);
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
