@php
    // The sent state replaces the form, so the flash is taken before the navbar prints it as a banner
    $sent = session()->pull('success');
    $stripes = ['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'];

    // [chip, the subject it writes, what helps us answer, optional shortcut [label, url]]
    $topics = [
        ['A booking', 'Question about my booking', 'Add your booking reference so we can find your trip.', ['Manage it yourself', route('booking.manage.show')]],
        ['Rebooking', 'Moving my trip to another sailing', 'Tell us your booking reference and the sailing you want instead.', ['How rebooking works', route('guide.rebooking')]],
        ['Payment', 'Problem with a payment', 'Tell us how you paid and when. Never send card numbers or passwords.', null],
        ['Seats', 'Question about seats', 'Seats are chosen after payment. Add your booking reference if you already booked.', ['How booking works', route('guide.booking')]],
        ['Feedback', 'Feedback about the site', 'What worked, what did not, and on which page.', null],
        ['Something else', '', 'Write the subject yourself, then tell us what you need.', null],
    ];
    $line = 'w-full border-0 border-b-2 bg-transparent px-0 py-2 text-lg transition-colors duration-150 placeholder:text-base-content/60 hover:border-base-content/50 focus:border-primary focus:outline-none focus:ring-0';
    // The caption describes the picture the site came with; a photo set under Settings shows without one
    $photo = \App\Models\Setting::get('contact_photo') === \App\Models\Setting::field('contact_photo')['default']
        ? 'Great Santa Cruz Island and Zamboanga City, seen from the Basilan Strait' : '';
    $photoUrl = \App\Models\Setting::photo('contact_photo');
@endphp
@include('partials.header')

@include('components.navigation')

@livewireStyles
<style>
    @media (prefers-reduced-motion: no-preference) {
        .arrive { animation: arrive .7s cubic-bezier(.2, .7, .3, 1) both; }
        @keyframes arrive { from { transform: perspective(1600px) rotateY(-100deg) rotate(-4deg); opacity: 0 } }
        .postmark { animation: postmark .25s .6s ease-out both; }
        @keyframes postmark { from { transform: scale(1.6) rotate(-12deg); opacity: 0 } }
    }
</style>

<main class="flex-1 overflow-x-clip bg-base-200">
    <div class="mx-auto max-w-5xl px-4 py-12 lg:py-20">

        @if ($sent)
        {{-- Sent: the card is turned to its picture side and postmarked --}}
        <h1 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">Message sent.</h1>
        <p class="mt-4 max-w-xl text-lg text-base-content/70">It is with our team now. We reply by email, to the address you gave us.</p>

        <figure class="arrive relative mt-10 overflow-hidden rounded-3xl border border-base-300 [box-shadow:8px_8px_0_0_oklch(var(--b3))] lg:-rotate-1">
            <img src="{{ $photoUrl }}" alt="{{ $photo }}" class="aspect-[4/3] w-full object-cover sm:aspect-[16/9]">
            <div class="absolute inset-0 bg-black/45"></div>
            <div class="postmark absolute right-5 top-5 flex -rotate-12 items-center sm:right-10 sm:top-10" role="status">
                <span class="flex size-28 flex-col items-center justify-center rounded-full border-[3px] border-white text-center text-white sm:size-36">
                    <span class="font-display text-2xl font-extrabold leading-none sm:text-3xl">Sent</span>
                    <span class="mt-1 text-sm font-semibold">{{ now('Asia/Manila')->format('M j, Y') }}</span>
                    <span class="text-sm">{{ now('Asia/Manila')->format('g:i A') }}</span>
                </span>
                <span class="-ml-1 hidden w-24 flex-col gap-2 text-white sm:flex" aria-hidden="true">
                    @for ($i = 0; $i < 4; $i++)<span class="h-[3px] rounded-full bg-current"></span>@endfor
                </span>
            </div>
            <figcaption class="absolute inset-x-0 bottom-0 p-5 text-white sm:p-10">
                <p class="max-w-md font-display text-2xl font-bold leading-tight sm:text-3xl">Thanks for writing. Watch your inbox for our reply.</p>
            </figcaption>
        </figure>

        <div class="mt-10 flex flex-wrap gap-3">
            <a href="{{ route('contact') }}" class="flex h-14 items-center rounded-xl bg-base-content px-6 text-lg font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Write another message</a>
            <a href="{{ url('/') }}" class="flex h-14 items-center rounded-xl border-2 border-base-300 px-6 text-lg font-semibold transition duration-150 ease-out hover:border-base-content active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Back to home</a>
        </div>

        @else
        <div x-data="{
                topics: @js(array_map(fn ($t) => ['subject' => $t[1], 'hint' => $t[2]], $topics)),
                topic: null, flipped: false, sending: false, seen: {},
                email: @js((string) old('email')), subject: @js((string) old('subject')), message: @js((string) old('message')),
                get emailOk() { return /^\S+@\S+\.\S+$/.test(this.email.trim()) },
                get subjectOk() { return this.subject.trim().length > 0 },
                get messageOk() { return this.message.trim().length > 0 && this.message.length <= 5000 },
                get ready() { return this.emailOk && this.subjectOk && this.messageOk },
                get missing() { return ! this.subjectOk ? 'Add a subject' : (! this.messageOk ? 'Write your message' : (! this.emailOk ? (this.email.trim() ? 'Check your email address' : 'Add your email') : '')) },
                pick(i) {
                    this.topic = i;
                    const subject = this.topics[i].subject;
                    if (subject) this.subject = subject;
                    const next = subject ? this.$refs.message : this.$refs.subject;
                    {{-- the form is inert while the card shows its picture side --}}
                    this.flipped ? (this.flipped = false, this.$nextTick(() => next.focus())) : next.focus();
                },
            }">
            <h1 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">Drop us a line</h1>
            <p class="mt-4 max-w-xl text-lg text-base-content/70">Questions about a booking, feedback, or a problem with the site? Write it on the card and we reply by email.</p>

            {{-- 1. What is it about: a chip writes the subject --}}
            <div class="mt-10">
                <p id="topic-label" class="font-display text-xl font-bold">What is it about?</p>
                <div class="mt-3 flex flex-wrap gap-2" role="group" aria-labelledby="topic-label">
                    @foreach ($topics as $i => [$chip])
                    <button type="button" @click="pick({{ $i }})" :aria-pressed="topic === {{ $i }}"
                        class="shrink-0 rounded-full border-2 px-5 py-2.5 font-semibold transition duration-150 ease-out active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        :class="topic === {{ $i }} ? 'border-base-content bg-base-content text-base-100' : 'border-base-300 bg-base-100 hover:-translate-y-0.5 hover:border-base-content'">{{ $chip }}</button>
                    @endforeach
                </div>
                @foreach ($topics as $i => [, , $hint, $shortcut])
                <p class="mt-2 text-base-content/70" x-cloak x-show="topic === {{ $i }}">
                    {{ $hint }}
                    @if ($shortcut) <a href="{{ $shortcut[1] }}" class="link whitespace-nowrap">{{ $shortcut[0] }}</a> @endif
                </p>
                @endforeach
            </div>

            {{-- 2. The postcard. Back: the form. Front: the picture side --}}
            <div class="mt-8 transition-transform duration-300 ease-out [perspective:1800px] motion-reduce:transition-none lg:-rotate-1 lg:focus-within:rotate-0">
                <div class="relative transition-transform duration-700 ease-out [transform-style:preserve-3d] motion-reduce:transition-none"
                    :class="flipped && '[transform:rotateY(180deg)]'">

                    <form action="{{ route('send.message') }}" method="POST" @submit="sending = true" @pageshow.window="sending = false" :inert="flipped"
                        class="relative grid rounded-3xl border border-base-300 bg-base-100 [backface-visibility:hidden] [box-shadow:8px_8px_0_0_oklch(var(--b3))] lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
                        @csrf

                        <div class="p-6 sm:p-10">
                            <label for="contact-subject" class="block text-sm font-semibold text-base-content/60">About</label>
                            <input id="contact-subject" x-ref="subject" type="text" name="subject" x-model="subject" @blur="seen.subject = true" value="{{ old('subject') }}"
                                placeholder="Pick a topic or write one" maxlength="255" required
                                @error('subject') aria-invalid="true" @enderror
                                class="{{ $line }} font-display text-xl font-bold @error('subject') border-error @else border-base-300 @enderror">
                            @error('subject') <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
                            <p class="mt-1 text-sm text-error" x-cloak x-show="seen.subject && ! subjectOk">Give your message a subject.</p>

                            <label for="contact-message" class="mt-6 block text-sm font-semibold text-base-content/60">Your message</label>
                            <textarea id="contact-message" x-ref="message" name="message" x-model="message" @blur="seen.message = true" rows="7" maxlength="5000" required
                                placeholder="Dear TripWise," aria-describedby="message-count"
                                @error('message') aria-invalid="true" @enderror
                                class="mt-2 block w-full resize-y rounded-xl border-2 bg-base-100 p-4 text-lg leading-relaxed transition-colors duration-150 placeholder:text-base-content/60 hover:border-base-content/50 focus:border-primary focus:outline-none focus:ring-0 @error('message') border-error @else border-base-300 @enderror">{{ old('message') }}</textarea>
                            <div class="mt-2 flex items-start justify-between gap-4 text-sm">
                                <div>
                                    @error('message') <p class="text-error">{{ $message }}</p> @enderror
                                    <p class="text-error" x-cloak x-show="seen.message && ! message.trim()">Write a few words so we know how to help.</p>
                                </div>
                                {{-- Live count; the bar fills as the 5,000 characters are used --}}
                                <p id="message-count" class="ml-auto flex shrink-0 items-center gap-2 tabular-nums" :class="message.length > 4500 ? 'font-semibold text-base-content' : 'text-base-content/60'">
                                    <span class="h-1.5 w-16 overflow-hidden rounded-full bg-base-300" aria-hidden="true"><span class="block h-full origin-left bg-current transition-transform duration-150" :style="`transform:scaleX(${Math.min(1, message.length / 5000)})`" style="transform:scaleX(0)"></span></span>
                                    <span><span x-text="message.length.toLocaleString()">0</span> / 5,000</span>
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-col border-t-2 border-dashed border-base-300 p-6 sm:p-10 lg:border-l-2 lg:border-t-0">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="text-sm font-semibold text-base-content/60">To</p>
                                    <p class="font-display text-xl font-bold">{{ config('app.name', 'TripWise') }}</p>
                                </div>
                                {{-- The stamp: five vinta sail stripes. Lifts when the card is ready to send --}}
                                <span class="flex h-20 w-16 shrink-0 rotate-3 flex-col border-4 border-dotted border-base-100 outline outline-1 outline-base-300 transition-transform duration-200 ease-out"
                                    :class="ready && '-translate-y-1 rotate-6 scale-105'" aria-hidden="true">
                                    @foreach ($stripes as $stripe)
                                    <span class="flex-1" style="background:{{ $stripe }}"></span>
                                    @endforeach
                                </span>
                            </div>

                            <label for="contact-email" class="mt-6 block text-sm font-semibold text-base-content/60">Reply to</label>
                            <div class="relative">
                                <input id="contact-email" type="email" name="email" x-model="email" @blur="seen.email = true" value="{{ old('email') }}"
                                    placeholder="name@email.com" autocomplete="email" maxlength="255" required
                                    @error('email') aria-invalid="true" @enderror
                                    class="{{ $line }} pr-9 @error('email') border-error @else border-base-300 @enderror">
                                <svg x-cloak x-show="emailOk" x-transition.scale class="absolute right-1 top-1/2 size-6 -translate-y-1/2 text-success" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                            </div>
                            @error('email') <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
                            <p class="mt-1 text-sm text-error" x-cloak x-show="seen.email && email.trim() && ! emailOk">That does not look like an email address yet.</p>
                            <p class="mt-1 text-sm text-error" x-cloak x-show="seen.email && ! email.trim()">We need an email address to reply to.</p>
                            <p class="mt-2 text-sm text-base-content/60">We only use it to answer this message.</p>

                            <div class="mt-auto pt-8">
                                <button type="submit" :disabled="sending" :aria-disabled="! ready"
                                    class="flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-base-content px-6 font-display text-lg font-bold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-[.98] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content"
                                    :class="ready ? '[box-shadow:4px_4px_0_0_oklch(var(--p))]' : 'opacity-60'">
                                    <span x-text="sending ? 'Sending' : 'Send message'">Send message</span>
                                    <svg class="size-5 transition-transform duration-200" :class="sending ? 'translate-x-2 -translate-y-2' : ''" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" /></svg>
                                </button>
                                <p class="mt-3 min-h-5 text-center text-sm text-base-content/60" x-cloak aria-live="polite" x-text="sending ? '' : (ready ? 'Ready to send' : missing)"></p>
                            </div>
                        </div>
                    </form>

                    {{-- Picture side --}}
                    <figure class="absolute inset-0 overflow-hidden rounded-3xl border border-base-300 [backface-visibility:hidden] [transform:rotateY(180deg)]" x-cloak :aria-hidden="! flipped">
                        <img src="{{ $photoUrl }}" alt="{{ $photo }}" class="size-full object-cover" loading="lazy">
                        @if ($photo)
                        <figcaption class="absolute inset-x-0 bottom-0 bg-black/60 px-6 py-4 text-white sm:px-10">{{ $photo }}.</figcaption>
                        @endif
                    </figure>
                </div>
            </div>

            <div class="mt-10 flex flex-wrap items-center justify-between gap-x-10 gap-y-4">
                <button type="button" @click="flipped = ! flipped" :aria-pressed="flipped" x-cloak
                    class="flex items-center gap-2 rounded font-semibold underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">
                    <svg class="size-5 transition-transform duration-500" :class="flipped && 'rotate-180'" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" /></svg>
                    <span x-text="flipped ? 'Back to your message' : 'Turn the card over'">Turn the card over</span>
                </button>

                @if (collect($socials ?? [])->filter()->isNotEmpty())
                <div class="flex items-center gap-2">
                    <span class="text-base-content/70">Also on</span>
                    @include('partials.socials')
                </div>
                @endif
            </div>
        </div>
        @endif

        @if (collect(['contact_email', 'contact_phone', 'contact_address', 'office_hours'])->contains(fn ($key) => \App\Models\Setting::get($key) !== ''))
        <section class="mt-14 border-t border-base-300 pt-8" aria-labelledby="reach-us">
            <h2 id="reach-us" class="font-display text-3xl font-extrabold tracking-tight">Other ways to reach us</h2>
            @include('partials.contact-details', ['class' => 'mt-4 text-lg'])
        </section>
        @endif
    </div>
</main>

@livewireScripts
@include('partials.footer')
