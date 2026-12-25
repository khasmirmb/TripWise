{{-- How many seats are left on the chosen sailings, kept fresh while the customer types or pays. When the party no
     longer fits, the submit buttons of `form` go off and a notice offers other sailings; nothing on the page is lost.
     Include it once, where `$legs` is [label => [sailing, class, price, fare of every passenger]]. The server checks again on submit. --}}
@php
    $own = \App\Models\Booking::replaceable();
    $ids = array_values(array_map(fn ($leg) => $leg[0]->id, $legs));
    $wanted = collect($legs)->map(fn ($leg, $label) => $leg[3]->countBy('type')->map(fn ($need, $class) => [
        'id' => $leg[0]->id, 'type' => $class, 'need' => $need, 'on' => count($legs) > 1 ? 'the ' . strtolower($label) . ' sailing' : 'this sailing',
    ])->values())->values()->collapse();
@endphp
<div id="seats-live" data-url="{{ \App\Models\Schedules::liveUrl($ids, $own) }}" data-now="{{ json_encode(\App\Models\Schedules::live($ids, $own)) }}" data-wanted="{{ $wanted->toJson() }}" data-party="{{ (int) session('passenger') }}" class="mt-4 space-y-1">
    @foreach ($wanted as $leg)
        <p hidden class="flex items-center gap-2 text-sm font-medium [&[hidden]]:hidden data-[few]:rounded-xl data-[few]:border-2 data-[few]:border-error data-[few]:px-3 data-[few]:py-2 data-[few]:font-semibold data-[few]:text-error">
            <span class="size-2 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
            <span data-text></span>
        </p>
    @endforeach
    {{-- On a phone it covers the bar with the button that is off --}}
    <div data-gone role="alert" hidden class="fixed inset-x-3 bottom-3 z-40 rounded-2xl border-2 border-base-content bg-base-100 p-4 [box-shadow:4px_4px_0_0_oklch(var(--bc))] lg:static">
        <p data-text class="font-display text-lg font-bold leading-snug"></p>
        <p class="mt-1 text-sm text-base-content/70">Nothing was booked or charged. The details you typed are kept.</p>
        <a href="{{ route('booking.schedule.show') }}" class="mt-3 flex min-h-12 items-center justify-center rounded-xl border-2 border-base-content px-4 font-semibold transition duration-150 ease-out hover:bg-base-content hover:text-base-100 active:scale-[.98] motion-reduce:transition-none">Choose another sailing</a>
    </div>
</div>
<style>#{{ $form }} [type=submit]:disabled, [form={{ $form }}]:disabled { opacity: .45; box-shadow: none; translate: none; cursor: not-allowed }</style>
@include('booking.partials.seats-live-script')
<script>
    (() => {
        const box = document.getElementById('seats-live');
        const form = document.getElementById(@js($form));
        const gone = box.querySelector('[data-gone]');
        const lines = box.querySelectorAll(':scope > p');
        const wanted = JSON.parse(box.dataset.wanted);
        const party = +box.dataset.party;
        const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

        const show = (now) => {
            const problems = wanted.map(({ id, type, need, on }, i) => {
                const sailing = now[id];
                const left = sailing?.open ? sailing.left[type] ?? 0 : 0;
                const seats = `${type} ${left === 1 ? 'seat' : 'seats'} left on ${on}`;
                const text = `${left || 'No'} ${seats}`;
                const line = lines[i].querySelector('[data-text]');

                if (line.textContent !== text) {
                    if (line.textContent && ! calm) lines[i].animate([{ transform: 'translateY(-6px)' }, { transform: 'none' }], { duration: 220, easing: 'ease-out' });
                    line.textContent = text;
                }
                lines[i].hidden = false;
                lines[i].toggleAttribute('data-few', left < 10);

                return ! sailing?.open ? `Booking has closed for ${on}.`
                    : left >= need ? ''
                    : left ? `Only ${left} ${seats}, not enough for ${need === party ? `your party of ${party}` : `the ${need} of you in that class`}.`
                    : `${type} on ${on} is sold out.`;
            }).filter(Boolean).join(' ');

            const text = gone.querySelector('[data-text]');
            if (text.textContent !== problems) text.textContent = problems;
            gone.hidden = ! problems;
            // Asked for each time: the bar on phones comes later in the page than this script
            [...form.elements].filter((el) => el.type === 'submit').forEach((el) => { el.disabled = !! problems; });
        };

        const first = () => show(JSON.parse(box.dataset.now));
        first();
        document.addEventListener('DOMContentLoaded', first);
        seatsLive(() => box.dataset.url, 2500, show);

        // Another sailing means leaving the half-filled passenger form: what is in it comes back with the form
        if (form.id === 'passenger-form') {
            const kept = JSON.parse(sessionStorage.getItem('passenger-form') ?? '[]');
            sessionStorage.removeItem('passenger-form');
            kept.forEach(([name, value]) => {
                const field = form.elements[name];
                if (field && (field instanceof RadioNodeList || ! ['radio', 'checkbox', 'file'].includes(field.type))) field.value = value;
            });
            document.querySelectorAll(`a[href="${gone.querySelector('a').getAttribute('href')}"]`).forEach((link) => link.addEventListener('click', () => {
                sessionStorage.setItem('passenger-form', JSON.stringify([...new FormData(form)].filter(([name, value]) => typeof value === 'string' && name !== '_token' && ! name.startsWith('class_'))));
            }));
        }
    })();
</script>
