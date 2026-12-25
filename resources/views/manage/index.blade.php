@php
    // The miss is shown on the ticket itself, so it is taken before the navbar prints it as a banner
    $error = session()->pull('error');
    $missed = $error && old('booking_reference') !== null;
    $stripes = ['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'];
    $cell = 'relative flex aspect-[4/5] min-w-0 flex-1 items-center justify-center rounded-lg border-2 bg-base-100 font-mono text-lg font-semibold transition duration-150 ease-out sm:text-2xl lg:text-3xl';
@endphp
@include('partials.header')

@include('components.navigation')

@livewireStyles
<style>
    @media (prefers-reduced-motion: no-preference) {
        .caret { animation: caret 1s steps(2, start) infinite; }
        @keyframes caret { to { visibility: hidden } }
        .miss { animation: miss .45s ease-out; }
        @keyframes miss { 20%, 60% { transform: translateX(-8px) } 40%, 80% { transform: translateX(8px) } }
    }
</style>

<main class="flex-1 bg-base-200">
    <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-20">
        @if ($error && ! $missed)
        <div role="alert" class="mb-8 rounded-xl border-2 border-error px-5 py-4 font-medium text-error">{{ $error }}</div>
        @endif

        <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
            <h1 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">Find your booking</h1>
            <p class="max-w-sm text-lg text-base-content/70">View your trip, choose seats, download your e-ticket or rebook to another sailing.</p>
        </div>

        {{-- The form is the ticket: what you type is printed on its stub.
             References are 4 + 11 letters and digits (Booking::newReference); Booking::findByReference ignores case and dashes --}}
        <form action="{{ route('booking.manage.find') }}" method="POST"
            x-data="{
                raw: '', email: @js((string) old('email')), focused: false, help: false, sending: false, dirty: false,
                init() { this.take(this.$refs.reference.value); this.dirty = false },
                take(value) {
                    this.dirty = true;
                    this.raw = value.replace(/[^A-Za-z0-9]/g, '').slice(0, 15);
                    // An older reference with another shape is posted just as it was typed
                    this.$refs.reference.value = this.raw.length === 15 ? this.pretty : value;
                },
                get pretty() { return this.raw.length > 4 ? this.raw.slice(0, 4) + '-' + this.raw.slice(4) : this.raw },
                get emailOk() { return /^\S+@\S+\.\S+$/.test(this.email.trim()) },
                get ready() { return this.raw.length === 15 && this.emailOk },
                {{-- three bars per character, their widths taken from the character itself --}}
                get bars() {
                    return Array.from({ length: 15 }, (_, i) => {
                        const c = this.raw.charCodeAt(i) || 0;
                        return [1 + c % 3, 1 + (c >> 2) % 3, 1 + (c >> 4) % 2].map(w => ({ w, on: i < this.raw.length }));
                    }).flat();
                },
            }"
            @submit="sending = true"
            class="{{ $missed ? 'miss' : '' }} mt-10 grid rounded-3xl border border-base-300 bg-base-100 [box-shadow:8px_8px_0_0_oklch(var(--b3))] lg:mt-14 lg:grid-cols-[minmax(0,1fr)_19rem]">
            @csrf

            <div class="relative overflow-hidden rounded-t-3xl p-6 pl-9 sm:p-10 sm:pl-14 lg:rounded-l-3xl lg:rounded-tr-none">
                {{-- Vinta sail stripes down the edge of the ticket --}}
                <div class="absolute inset-y-0 left-0 flex w-3 flex-col sm:w-4" aria-hidden="true">
                    @foreach ($stripes as $stripe)
                    <span class="flex-1" style="background:{{ $stripe }}"></span>
                    @endforeach
                </div>

                <label for="booking-reference" class="block font-display text-xl font-bold">Booking reference</label>
                <p id="reference-hint" class="mt-1 text-base-content/70">15 letters and digits. Type or paste it: capitals, spaces and dashes do not matter.</p>

                <div class="relative mt-4">
                    {{-- One real field (paste, autofill and screen readers keep working); the cells only draw it --}}
                    <input id="booking-reference" x-ref="reference" type="text" name="booking_reference" value="{{ old('booking_reference') }}"
                        @input="take($event.target.value)" @focus="focused = true; $nextTick(() => $el.setSelectionRange(99, 99))" @blur="focused = false"
                        @click="$el.setSelectionRange(99, 99)"
                        placeholder="e.g. sFHO-fDQx5n6BTnD" maxlength="20" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" required
                        aria-describedby="reference-hint{{ $missed ? ' lookup-error' : '' }}" @if ($missed || $errors->has('booking_reference')) aria-invalid="true" @endif
                        class="h-14 w-full rounded-xl border-2 border-base-300 bg-base-100 px-4 font-mono text-lg"
                        x-bind:class="'absolute inset-0 z-10 !h-full cursor-text opacity-0'">

                    <div x-cloak class="flex flex-col gap-2 sm:flex-row sm:items-center" aria-hidden="true">
                        @foreach ([[0, 4], [4, 15]] as [$from, $to])
                        @if ($from)
                        <span class="hidden h-0.5 w-3 shrink-0 bg-base-content/40 sm:block"></span>
                        @endif
                        <div class="flex gap-1 sm:gap-1.5 {{ $from ? 'sm:flex-[11]' : 'w-[36%] sm:w-auto sm:flex-[4]' }}">
                            @for ($i = $from; $i < $to; $i++)
                            <span class="{{ $cell }}"
                                :class="raw[{{ $i }}]
                                    ? '{{ $missed ? 'border-error' : 'border-base-content' }} -translate-y-0.5 [box-shadow:0_3px_0_0_oklch(var(--b3))]'
                                    : (focused && raw.length === {{ $i }} ? 'border-primary' : 'border-base-300')">
                                <span x-text="raw[{{ $i }}] ?? ''"></span>
                                <span class="caret absolute h-1/2 w-0.5 bg-primary" x-show="focused && raw.length === {{ $i }}"></span>
                            </span>
                            @endfor
                        </div>
                        @endforeach
                    </div>
                </div>
                @error('booking_reference') <p class="mt-2 text-sm text-error">{{ $message }}</p> @enderror

                <div class="mt-8 grid gap-x-6 gap-y-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                    <div>
                        <label for="booking-email" class="block font-display text-xl font-bold">Contact email</label>
                        <div class="relative mt-3">
                            <input id="booking-email" type="email" name="email" x-model="email" @input="dirty = true" value="{{ old('email') }}" placeholder="name@email.com" autocomplete="email" required
                                @if ($missed) aria-describedby="lookup-error" @endif @if ($missed || $errors->has('email')) aria-invalid="true" @endif
                                class="h-14 w-full rounded-xl border-2 bg-base-100 px-4 pr-12 text-lg transition duration-150 ease-out placeholder:text-base-content/35 hover:border-base-content/50 focus:border-base-content focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-primary {{ $missed || $errors->has('email') ? 'border-error' : 'border-base-300' }}">
                            <svg x-cloak x-show="emailOk" x-transition.scale.origin.center class="absolute right-4 top-1/2 size-6 -translate-y-1/2 text-success" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        </div>
                        @error('email') <p class="mt-2 text-sm text-error">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit" :disabled="sending" :aria-disabled="! ready"
                        class="flex h-14 items-center justify-center gap-2 rounded-xl bg-base-content px-7 font-display text-lg font-bold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content"
                        :class="ready ? '[box-shadow:4px_4px_0_0_oklch(var(--p))]' : 'opacity-60'">
                        <span x-text="sending ? 'Looking it up' : 'Find my booking'">Find my booking</span>
                    </button>
                </div>

                @if ($missed)
                <p id="lookup-error" role="alert" class="mt-6 rounded-xl border-2 border-error px-4 py-3 font-medium text-error">{{ $error }} Check both against your confirmation email, then try again.</p>
                @endif

                {{-- Where the reference is printed --}}
                <div class="mt-8 border-t border-base-300 pt-5">
                    <button type="button" @click="help = ! help" :aria-expanded="help" aria-controls="reference-help"
                        class="group flex items-center gap-2 rounded font-semibold underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">
                        <svg class="size-5 transition-transform duration-150" :class="help && 'rotate-90'" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                        Where do I find my reference?
                    </button>
                    <div id="reference-help" x-show="help" x-collapse x-cloak>
                        <div class="grid gap-6 pt-5 sm:grid-cols-2">
                            <div>
                                <p class="font-semibold">In your confirmation email</p>
                                <p class="mt-1 text-base-content/70">It is sent to the contact email as soon as you book. Use that same email address here.</p>
                            </div>
                            <div>
                                <p class="font-semibold">On your e-ticket</p>
                                <p class="mt-1 text-base-content/70">The reference is printed on the ticket you downloaded. A rebooked trip gets a new reference: use the newest one.</p>
                            </div>
                        </div>
                    </div>
                    <noscript><p class="mt-3 text-base-content/70">The reference is in your booking confirmation email and on your e-ticket.</p></noscript>
                </div>
            </div>

            {{-- The stub. It tilts off the tear line once both fields are filled in --}}
            <div class="relative border-t-2 border-dashed border-base-300 p-6 transition-transform duration-300 ease-out sm:p-8 lg:origin-top-left lg:border-l-2 lg:border-t-0"
                :class="ready && 'lg:translate-x-1.5 lg:rotate-[1.2deg]'">
                <span class="absolute -left-3 -top-3 size-6 rounded-full border border-base-300 bg-base-200" aria-hidden="true"></span>
                <span class="absolute -right-3 -top-3 size-6 rounded-full border border-base-300 bg-base-200 lg:-bottom-3 lg:-left-3 lg:right-auto lg:top-auto" aria-hidden="true"></span>

                <div class="flex items-center gap-2">
                    <img src="{{ \App\Models\Setting::logoUrl() }}" alt="" class="size-9">
                    <span class="font-display text-lg font-extrabold tracking-tight">{{ config('app.name', 'TripWise') }}</span>
                </div>

                <dl class="mt-6 space-y-4" aria-hidden="true">
                    <div>
                        <dt class="text-sm text-base-content/60">Reference</dt>
                        <dd class="truncate font-mono text-lg font-semibold" :class="raw ? '' : 'text-base-content/30'" x-text="pretty || '····-···········'">{{ old('booking_reference') ?: '····-···········' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-base-content/60">Email</dt>
                        <dd class="truncate font-semibold" :class="email.trim() ? '' : 'text-base-content/30'" x-text="email.trim() || 'name@email.com'">{{ old('email') ?: 'name@email.com' }}</dd>
                    </div>
                </dl>

                {{-- The barcode grows a few bars with every character --}}
                <div x-cloak class="mt-6 flex h-14 items-end gap-[2px]" aria-hidden="true">
                    <template x-for="(bar, i) in bars" :key="i">
                        <span class="origin-bottom transition duration-200 ease-out" :style="`width:${bar.w * 2}px`"
                            :class="bar.on ? 'h-full bg-base-content' : 'h-full scale-y-[.35] bg-base-300'"></span>
                    </template>
                </div>

                <p class="mt-4 font-semibold" aria-live="polite">
                    @if ($missed)
                    <span x-show="! sending && ! dirty" class="inline-block -rotate-3 rounded-md border-2 border-error px-2 py-0.5 text-error">No match</span>
                    @endif
                    <span x-cloak x-show="ready && ! sending{{ $missed ? ' && dirty' : '' }}" class="text-success">Ready to look up</span>
                    <span x-cloak x-show="! ready{{ $missed ? ' && dirty' : '' }}" class="font-normal text-base-content/60" x-text="raw.length < 15 ? `${raw.length} of 15 characters` : 'Now your contact email'"></span>
                    <span x-cloak x-show="sending" class="font-normal text-base-content/60">Checking our records</span>
                </p>
            </div>
        </form>

        <p class="mt-10 max-w-2xl text-base-content/70">
            Can't find it? <a href="{{ route('contact') }}" class="link">Write to us</a> and we will help.
            Moving to another sailing? Read <a href="{{ route('guide.rebooking') }}" class="link">how rebooking works</a>.
        </p>
    </div>
</main>

@livewireScripts
@include('partials.footer')
