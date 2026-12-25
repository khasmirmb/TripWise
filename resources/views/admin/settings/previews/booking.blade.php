{{-- The rules as one day at the terminal. All times are worked out from the fields --}}
<div x-data="{
    at(hour, minutes) {
        const moment = new Date(2026, 0, 5, hour, minutes);
        const days = Math.round((new Date(moment).setHours(0, 0, 0, 0) - new Date(2026, 0, 5)) / 864e5);
        return moment.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }) + (days ? (days === 1 ? ' the next day' : days === -1 ? ' the day before' : `, ${days} days later`) : '');
    },
}">
    <p class="mb-3 font-display text-xl font-bold">How one day works out</p>
    <dl class="divide-y divide-base-300 rounded-3xl border-2 border-base-content bg-base-100 px-6">
        <div class="py-5">
            <dt class="text-base-content/70">Booked online at 9:00 AM, pay online by</dt>
            <dd class="font-display text-2xl font-extrabold tabular-nums tracking-tight" x-text="at(9, num('hold_online_minutes'))"></dd>
        </div>
        <div class="py-5">
            <dt class="text-base-content/70">Booked at 9:00 AM, pay at the port by</dt>
            <dd class="font-display text-2xl font-extrabold tabular-nums tracking-tight" x-text="at(9 + num('hold_counter_hours'), 0)"></dd>
        </div>
        <div class="py-5">
            <dt class="text-base-content/70">Ferry leaves at 5:00 PM, online booking ends at</dt>
            <dd class="font-display text-2xl font-extrabold tabular-nums tracking-tight" x-text="at(17, -num('cutoff_minutes'))"></dd>
        </div>
        <div class="py-5">
            <dt class="text-base-content/70">Largest group in one booking</dt>
            <dd class="font-display text-2xl font-extrabold tabular-nums tracking-tight" x-text="num('max_passengers') + (num('max_passengers') === 1 ? ' passenger' : ' passengers')"></dd>
        </div>
    </dl>
</div>
