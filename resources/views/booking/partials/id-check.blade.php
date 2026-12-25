{{-- The ID behind a discounted fare: @includeIf('booking.partials.id-check', ['x' => $x]) inside the card of passenger x.
     Reads firstname{x}, lastname{x} and fare_type{x} of the form, uploads by itself and tells the page with a bubbling `id-check`
     event, detail {state}: none, checking, unread, matched or waiting. Its file field has no name, so the form never posts it.
     Every state has the same height. Plain script: this page has no Alpine. --}}
@if (\App\Models\DiscountCheck::ready())
@php
    \App\Models\DiscountCheck::visitor(); // in the session before the first upload
    $kept = \App\Models\DiscountCheck::mine()[$x] ?? null;
    $was = session('passengers.' . ($x - 1), []);
    $kept = $kept?->fits((string) old("fare_type{$x}", $was['classification'] ?? ''), (string) old("firstname{$x}", $was['firstname'] ?? ''), (string) old("lastname{$x}", $was['lastname'] ?? '')) ? $kept->state : 'none';
    $press = 'flex h-11 min-w-0 items-center justify-center rounded-xl border-2 border-base-content px-2 text-center text-sm font-semibold transition duration-150 ease-out active:scale-[.98] motion-reduce:transition-none motion-reduce:active:scale-100';
@endphp
<div data-id-check="{{ $x }}" data-state="{{ $kept }}" data-check="{{ route('booking.id.check', $x) }}" data-staff="{{ route('booking.id.staff', $x) }}" hidden>
    <div data-id-frame class="rounded-2xl border-2 border-dashed border-base-content/40 p-3 transition-colors duration-150 data-[tone=good]:border-solid data-[tone=good]:border-primary data-[tone=staff]:border-solid data-[tone=staff]:border-base-content">
        <div class="flex h-14 items-center gap-3">
            <span class="relative grid size-14 shrink-0 place-items-center overflow-hidden rounded-xl bg-base-200 text-base-content/60">
                @include('livewire.fleet.icon', ['name' => 'photo', 'class' => 'size-7'])
                <img data-id-preview alt="" class="absolute inset-0 size-full object-cover" hidden>
                <span data-id-busy class="absolute inset-0 bg-base-200/80" aria-hidden="true" hidden><span class="loading loading-spinner absolute inset-0 m-auto size-6 text-base-content"></span></span>
            </span>
            <span class="min-w-0 flex-1" role="status">
                <span data-id-title class="block truncate font-semibold leading-6"></span>
                <span data-id-text class="block truncate text-sm leading-5 text-base-content/70"></span>
            </span>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-2">
            <label class="relative cursor-pointer">
                <input type="file" data-id-file accept="image/jpeg,image/png,image/webp" class="peer sr-only" aria-label="Photo of the ID for passenger {{ $x }}">
                <span data-id-choose class="{{ $press }} hover:bg-base-content hover:text-base-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary">Choose a photo</span>
            </label>
            <button type="button" data-id-ask class="{{ $press }} invisible hover:bg-base-content hover:text-base-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Ask our staff</button>
        </div>
    </div>
    <p class="mb-4 mt-2 text-sm text-base-content/70">Only our ticket staff see this photo. It is deleted the day after your trip.</p>
</div>

@once
<script>
    // After the page's own script, which listens for `id-check`
    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-id-check]').forEach((box) => {
        const x = box.dataset.idCheck, form = box.closest('form'), find = (name) => box.querySelector(`[data-id-${name}]`);
        const ids = @js(collect(\App\Models\Passenger::FARE_TYPES)->map(fn ($type) => $type['id']));
        const says = {
            none: () => [`Add a photo of the ${ids[claim().fare_type]}`, 'JPG, PNG or WEBP, up to 8 MB'],
            checking: () => ['Reading the name', 'This takes a few seconds'],
            matched: () => ['The name matches', 'Bring the same ID to the port'],
            unread: () => ['We could not read the name', 'Take a sharper photo or ask us'],
            waiting: () => ['Our staff will check it', 'You pay the regular fare for now'],
        };
        let state = box.dataset.state, file = null, turn = 0;

        const claim = () => ({
            firstname: form.elements[`firstname${x}`].value.trim(),
            lastname: form.elements[`lastname${x}`].value.trim(),
            fare_type: form.elements[`fare_type${x}`].value,
        });
        const key = () => Object.values(claim()).join('|').toLowerCase();
        let checked = state === 'none' ? null : key(); // the name and fare the answer is about

        const show = (next, problem = null) => {
            state = next;
            const [title, text] = problem ?? says[state]();
            find('title').textContent = title;
            find('text').textContent = text;
            find('busy').hidden = state !== 'checking';
            find('ask').classList.toggle('invisible', state !== 'unread');
            find('choose').textContent = state === 'none' && ! file ? 'Choose a photo' : 'Another photo';
            find('frame').dataset.tone = { matched: 'good', waiting: 'staff' }[state] ?? '';
            box.hidden = claim().fare_type === 'Regular';
            box.dispatchEvent(new CustomEvent('id-check', { bubbles: true, detail: { state } }));
        };

        const send = async (url, photo) => {
            const { firstname, lastname } = claim(), mine = ++turn;
            checked = key();

            if (! firstname || ! lastname) {
                checked = null;
                return show('none', ['Fill in the name first', 'Then we read the photo']);
            }

            show('checking');
            const body = new FormData();
            Object.entries(claim()).forEach(([name, value]) => body.append(name, value));
            if (photo) body.append('photo', photo);

            const answer = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.elements._token.value } }).catch(() => null);
            const result = answer?.ok ? await answer.json().catch(() => null) : null;

            if (mine !== turn) return; // the name or the photo changed meanwhile
            if (result) return show(result.state);

            show('none', {
                413: ['This photo is too big', 'Use one of up to 8 MB'],
                419: ['This page was open too long', 'Reload it and try again'],
                422: photo ? ['This photo cannot be used', 'JPG, PNG or WEBP, up to 8 MB'] : undefined,
                429: ['Too many tries', 'Wait a minute, then try again'],
            }[answer?.status] ?? (answer?.status === 422 ? null : ['That did not work', 'Check your connection, then retry']));
        };

        find('file').addEventListener('change', () => {
            if (! (file = find('file').files[0] ?? null)) return;

            const preview = find('preview');
            URL.revokeObjectURL(preview.src);
            preview.src = URL.createObjectURL(file);
            preview.hidden = false;
            find('file').value = ''; // so the same photo can be chosen again
            send(box.dataset.check, file);
        });
        find('ask').addEventListener('click', () => send(box.dataset.staff));

        // Another name or fare needs another answer. Queued: the page may still be copying the contact person's name
        form.addEventListener('change', (e) => e.target !== find('file') && setTimeout(() => {
            if (claim().fare_type === 'Regular') return show(state);
            if (key() === checked) return box.hidden && show(state);
            if (file || checked) return send(box.dataset.check, file);
            if (box.hidden || state === 'none') show('none');
        }));

        show(state);
    }));
</script>
@endonce
@endif
