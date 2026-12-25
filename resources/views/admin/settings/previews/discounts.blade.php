{{-- A family of four: only the senior and the PWD pay less --}}
<div x-data="{
    fare: 500,
    family: [
        { who: 'Ana', what: 'Adult' },
        { who: 'Ben', what: 'Adult' },
        { who: 'Lola Rosa', what: 'Senior citizen', key: 'discount_senior' },
        { who: 'Carlo', what: 'PWD', key: 'discount_pwd' },
    ],
    pays(person) { return this.fare * (1 - Math.min(100, person.key ? this.num(person.key) : 0) / 100) },
}">
    <p class="mb-3 font-display text-xl font-bold">A family of four, ₱ 500.00 fare</p>
    <div class="rounded-3xl border-2 border-base-content bg-base-100 px-6">
        <ul class="divide-y divide-base-300">
            <template x-for="person in family" :key="person.who">
                <li class="flex items-center justify-between gap-4 py-4">
                    <span class="min-w-0">
                        <span class="block font-semibold" x-text="person.who"></span>
                        <span class="block text-sm text-base-content/70" x-text="person.what + (person.key ? ', ' + num(person.key) + '% off' : ', full fare')"></span>
                    </span>
                    <span class="shrink-0 text-right tabular-nums">
                        <span class="block text-sm text-base-content/60 line-through" x-show="pays(person) < fare" x-text="peso(fare)"></span>
                        <span class="block font-display text-xl font-extrabold tracking-tight" x-text="peso(pays(person))"></span>
                    </span>
                </li>
            </template>
        </ul>
        <p class="flex items-baseline justify-between gap-4 border-t-2 border-dashed border-base-300 py-5">
            <span class="font-semibold">Together</span>
            <span class="font-display text-3xl font-extrabold tabular-nums tracking-tight" x-text="peso(family.reduce((sum, person) => sum + pays(person), 0))"></span>
        </p>
    </div>
    <p class="mt-3 text-sm text-base-content/70">The two adults keep the full fare. A student would pay <span class="font-semibold tabular-nums text-base-content" x-text="peso(fare * (1 - Math.min(100, num('discount_student')) / 100))"></span>.</p>
</div>
