{{-- The hours before a 5:00 PM departure, in the order the fields give --}}
<div x-data="{
    at(minutes) { return new Date(2026, 0, 5, 17, -minutes).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }) },
    get steps() {
        return [
            { key: 'checkin_opens_minutes', what: 'Check-in opens', note: 'Bags and tickets are taken from now.' },
            { key: 'arrive_minutes', what: 'Be at the port', note: 'What the ticket asks passengers to do.' },
            { key: 'boarding_opens_minutes', what: 'Boarding starts', note: 'The gate opens.' },
            { key: 'boarding_closes_minutes', what: 'Boarding closes', note: 'Nobody gets on after this. Passengers wait on board.' },
        ].map((step, i, all) => ({ ...step, wrong: i > 0 && this.num(step.key) + (i === 3 ? 0 : -1) >= this.num(all[i - 1].key) }));
    },
}">
    <p class="mb-3 font-display text-xl font-bold">For a ferry at 5:00 PM</p>
    <div class="rounded-3xl border-2 border-base-content bg-base-100 p-6">
        <ol class="border-l-2 border-dashed border-base-content/30">
            <template x-for="step in steps" :key="step.key">
                <li class="relative pb-6 pl-6">
                    <span class="absolute -left-[9px] top-1.5 size-4 rounded-full border-2 border-base-content bg-base-100" aria-hidden="true"></span>
                    <p class="font-display text-2xl font-extrabold leading-none tabular-nums tracking-tight" x-text="at(num(step.key))"></p>
                    <p class="mt-1 font-semibold" x-text="step.what"></p>
                    <p class="text-sm" :class="step.wrong ? 'font-semibold text-error' : 'text-base-content/70'" x-text="step.wrong ? 'This has to come after the step above it.' : step.note"></p>
                </li>
            </template>
            <li class="relative pl-6">
                <span class="absolute -left-[9px] top-1.5 size-4 rounded-full border-2 border-base-content bg-primary" aria-hidden="true"></span>
                <p class="font-display text-2xl font-extrabold leading-none tabular-nums tracking-tight">5:00 PM</p>
                <p class="mt-1 font-semibold">The ferry leaves</p>
            </li>
        </ol>
    </div>
</div>
