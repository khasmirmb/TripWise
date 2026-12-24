{{-- Contact and passenger details. The name typed here is printed on the ticket at the last step; nothing is sent anywhere --}}
<div class="{{ $panel }}">
    <p class="font-display text-lg font-bold">Contact information</p>
    <label class="mt-3 block">
        <span class="text-sm text-base-content/60">Contact person</span>
        <input type="text" x-model="name" placeholder="Type any name to try it" maxlength="40" autocomplete="off"
            class="mt-1 h-12 w-full rounded-xl border-2 border-base-300 bg-base-100 px-4 font-semibold capitalize transition-colors duration-150 placeholder:font-normal placeholder:normal-case placeholder:text-base-content/35 hover:border-base-content/50 focus:border-primary focus:outline-none">
    </label>
    <div class="mt-3 rounded-xl border border-dashed border-base-300 px-4 py-3">
        <p class="text-sm text-base-content/60">Email address</p>
        <p class="font-semibold text-base-content/40">name@email.com</p>
        <p class="mt-1 text-sm text-base-content/70">Your booking reference is sent here.</p>
    </div>

    <p class="mt-5 font-display text-lg font-bold">Passengers</p>
    <ul class="mt-2 space-y-2">
        <template x-for="n in Math.min(pax, 3)" :key="n">
            <li class="flex items-center gap-3 rounded-xl border border-base-300 px-4 py-2.5">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-base-content font-display font-bold text-base-100" x-text="n"></span>
                <span class="min-w-0">
                    <span class="block truncate font-semibold capitalize" x-text="n === 1 && name.trim() ? name : 'Passenger ' + n"></span>
                    <span class="block text-sm text-base-content/60">Name, gender, date of birth</span>
                </span>
            </li>
        </template>
    </ul>
    <p class="mt-2 text-sm text-base-content/60" x-show="pax > 3">and <span x-text="pax - 3"></span> more</p>

    <button type="button" @click="go(step + 1)" class="{{ $advance }}">Continue to payment</button>
    <p class="mt-3 text-center text-sm text-base-content/60">This is a practice screen. Nothing you type is saved.</p>
</div>
