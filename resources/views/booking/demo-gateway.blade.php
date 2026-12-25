@include('partials.header')

    @php
        $method = ['gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'Card'][$checkout->method] ?? ucfirst($checkout->method);
        $isCard = $checkout->method === 'card';
        $amount = '₱ ' . number_format($checkout->amount, 2);
        // Teal on a hard ink edge that it sinks into when pressed, like the buttons that led here
        $go = 'btn btn-primary btn-lg mt-6 w-[calc(100%-4px)] shadow-[4px_4px_0_0_oklch(var(--bc))] transition-[transform,box-shadow] duration-150 ease-out hover:-translate-x-0.5 hover:-translate-y-0.5 hover:shadow-[6px_6px_0_0_oklch(var(--bc))] active:!translate-x-1 active:!translate-y-1 active:shadow-none motion-reduce:transition-none';
    @endphp

    {{-- Stands in for a provider's hosted checkout, so it says what it is before anything else. No brand marks: names in text only. --}}
    <div role="note" class="bg-warning text-warning-content">
        <p class="mx-auto flex max-w-4xl items-center gap-3 px-4 py-3 text-sm font-semibold sm:text-base">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5 shrink-0" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
            <span>This is a demo checkout: no real money moves. Nothing is taken from any wallet or card.</span>
        </p>
    </div>

    <main class="flex-1 bg-base-200 px-4 py-8 sm:py-14">
        <div class="mx-auto max-w-4xl">
            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
                <p class="flex items-center gap-2 font-display text-lg font-bold tracking-tight">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
                    Demo Gateway
                </p>
                <p class="text-sm text-base-content/70">Checkout opened by TripWise</p>
            </div>

            <div class="mt-5 grid overflow-hidden rounded-3xl border border-base-300 bg-base-100 md:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
                {{-- What is being paid --}}
                <section class="flex flex-col border-b border-base-300 p-6 sm:p-8 md:border-b-0 md:border-r" aria-labelledby="order-heading">
                    <h1 id="order-heading" class="text-sm font-medium text-base-content/60">You are paying TripWise</h1>
                    <p class="mt-2 whitespace-nowrap font-display text-5xl font-extrabold leading-none tracking-tight tabular-nums sm:text-6xl">{{ $amount }}</p>
                    <p class="mt-3 text-base-content/70">Ferry fare booking, paid with {{ $method }}</p>

                    <dl class="mt-8 divide-y divide-base-300 border-y border-base-300 text-sm">
                        <div class="flex items-center justify-between gap-4 py-3">
                            <dt class="text-base-content/70">Method</dt>
                            <dd class="font-semibold">{{ $method }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 py-3">
                            <dt class="text-base-content/70">Status</dt>
                            <dd class="font-semibold {{ $checkout->status === 'paid' ? 'text-success' : '' }}">{{ $checkout->status === 'paid' ? 'Paid' : 'Pending' }}</dd>
                        </div>
                        <div class="py-3">
                            <dt class="flex items-center justify-between gap-4 text-base-content/70">
                                Checkout reference
                                <button type="button" data-copy="{{ $checkout->id }}" hidden class="-my-2 min-h-11 rounded px-1 font-semibold text-primary underline-offset-4 hover:underline">Copy</button>
                            </dt>
                            <dd class="mt-1 break-all font-mono text-xs">{{ $checkout->id }}</dd>
                        </div>
                    </dl>

                    @if ($checkout->status !== 'paid')
                        <a href="{{ $checkout->cancel_url }}" class="mt-6 inline-flex min-h-11 items-center gap-2 self-start rounded-xl font-semibold text-base-content/70 underline-offset-4 hover:text-base-content hover:underline md:mt-auto md:pt-6">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" /></svg>
                            Cancel and go back to TripWise
                        </a>
                    @endif
                </section>

                {{-- How it is paid --}}
                <section class="p-6 sm:p-8" aria-labelledby="pay-heading">
                    @if (session('status'))
                        <div role="alert" class="mb-6 flex items-start gap-3 rounded-2xl border border-success bg-success/10 p-4 text-sm font-medium">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-5 shrink-0 text-success" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                            {{ session('status') }}
                        </div>
                    @endif

                    @if ($checkout->status === 'paid')
                        <div class="grid size-14 place-items-center rounded-full bg-success text-success-content" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor" class="size-7"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        </div>
                        <h2 id="pay-heading" class="mt-4 font-display text-2xl font-bold tracking-tight">This checkout has been paid.</h2>
                        <p class="mt-2 text-base-content/70">TripWise has been told about the payment. Go back to see your booking.</p>
                        <a href="{{ $checkout->success_url }}" class="{{ $go }}">Return to TripWise</a>
                    @else
                        @includeWhen($held, 'booking.partials.hold-countdown')
                        <h2 id="pay-heading" class="font-display text-2xl font-bold tracking-tight">{{ $isCard ? 'Pay by card' : "Approve in {$method}" }}</h2>
                        <p class="mt-2 text-base-content/70">
                            {{ $isCard
                                ? 'A real card page asks for your card number here. This demo uses a made-up card, so there is nothing to type.'
                                : "A real {$method} page asks you to sign in to your wallet here. This demo skips that, so there is nothing to type." }}
                        </p>

                        <form method="POST" action="{{ route('gateway.pay', $checkout->id) }}" data-pay-form class="mt-6">
                            @csrf

                            @if ($isCard)
                                {{-- A made-up card that leans toward the pointer --}}
                                <div class="[perspective:60rem]" data-tilt>
                                    <div class="flex aspect-[1.586] w-full max-w-sm flex-col justify-between rounded-2xl border border-neutral-content/20 bg-neutral p-5 text-neutral-content transition-transform duration-200 ease-out [transform:rotateX(var(--rx,0deg))_rotateY(var(--ry,0deg))] motion-reduce:transition-none motion-reduce:[transform:none] sm:p-6" aria-hidden="true">
                                        <div class="flex items-start justify-between">
                                            <span class="h-8 w-11 rounded-md border border-neutral-content/40 bg-neutral-content/20"></span>
                                            <span class="text-sm font-semibold">Demo card</span>
                                        </div>
                                        <p class="whitespace-nowrap font-display text-xl font-semibold tabular-nums tracking-wider sm:text-2xl">4242 4242 4242 4242</p>
                                        <div class="flex items-end justify-between text-sm">
                                            <span>Demo Cardholder</span>
                                            <span class="tabular-nums">12/34</span>
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" data-pay class="group {{ $go }} data-[busy]:pointer-events-none">
                                    <span class="loading loading-spinner loading-sm hidden group-data-[busy]:inline-block" aria-hidden="true"></span>
                                    <span class="group-data-[busy]:hidden">Pay {{ $amount }}</span>
                                    <span class="hidden group-data-[busy]:inline">Processing…</span>
                                </button>
                            @else
                                {{-- Wallets confirm with a swipe. It is a plain submit button, so a tap, Enter or Space pays too. --}}
                                <button type="submit" data-pay data-slide aria-label="Pay {{ $amount }} with {{ $method }}"
                                    class="group relative block h-16 w-full touch-none select-none overflow-hidden rounded-full border-2 border-base-content bg-base-100 text-center font-semibold data-[busy]:pointer-events-none">
                                    <span data-fill class="absolute inset-y-0 left-0 w-0 rounded-full bg-primary"></span>
                                    <span class="relative block pl-14 pr-4 group-data-[busy]:hidden" data-label>Slide to pay {{ $amount }}</span>
                                    <span class="relative hidden pl-4 pr-14 text-primary-content group-data-[busy]:block">Processing…</span>
                                    <span data-knob class="absolute left-1 top-1 grid size-[3.25rem] place-items-center rounded-full bg-primary text-primary-content">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="size-5 group-data-[busy]:hidden" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5.25 4.5 7.5 7.5-7.5 7.5m6-15 7.5 7.5-7.5 7.5" /></svg>
                                        <span class="loading loading-spinner loading-sm hidden group-data-[busy]:inline-block" aria-hidden="true"></span>
                                    </span>
                                </button>
                                <p class="mt-3 text-center text-sm text-base-content/60">Slide the arrow across, or just tap it.</p>
                            @endif

                            <p class="mt-6 flex items-start gap-2 text-sm text-base-content/70">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mt-0.5 size-4 shrink-0" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>
                                After paying you go back to TripWise to pick your seats.
                            </p>

                            <details class="group/more mt-6 border-t border-base-300 pt-4">
                                <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 text-sm font-semibold [&::-webkit-details-marker]:hidden">
                                    For testers: pay without returning
                                    <svg class="size-4 transition-transform duration-200 ease-out group-open/more:rotate-180 motion-reduce:transition-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                                </summary>
                                <p class="mt-1 text-sm text-base-content/70">Pays, then stays on this page, as if the customer closed the tab. The booking must still be saved, because the gateway tells TripWise directly.</p>
                                <button type="submit" name="stay" value="1" data-pay class="group mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border-2 border-base-content px-4 font-semibold transition duration-150 ease-out hover:bg-base-content hover:text-base-100 active:scale-[.98] data-[busy]:pointer-events-none motion-reduce:transition-none">
                                    <span class="loading loading-spinner loading-sm hidden group-data-[busy]:inline-block" aria-hidden="true"></span>
                                    <span class="group-data-[busy]:hidden">Pay, but don't return to the site</span>
                                    <span class="hidden group-data-[busy]:inline">Processing…</span>
                                </button>
                            </details>
                        </form>
                    @endif
                </section>
            </div>
        </div>
    </main>

    {{-- Plain script: no Livewire (so no Alpine) on this page. Without it the buttons simply post. --}}
    <script>
        (() => {
            const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
            const form = document.querySelector('[data-pay-form]');
            const slide = document.querySelector('[data-slide]');
            const copy = document.querySelector('[data-copy]');

            if (navigator.clipboard) {
                copy.hidden = false;
                copy.addEventListener('click', () => navigator.clipboard.writeText(copy.dataset.copy).then(() => {
                    copy.textContent = 'Copied';
                    setTimeout(() => { copy.textContent = 'Copy'; }, 1500);
                }));
            }

            // The card leans a few degrees toward the pointer
            document.querySelectorAll('[data-tilt]').forEach((card) => {
                if (calm) return;
                card.addEventListener('pointermove', (e) => {
                    const box = card.getBoundingClientRect();
                    card.style.setProperty('--ry', `${((e.clientX - box.left) / box.width - .5) * 14}deg`);
                    card.style.setProperty('--rx', `${(.5 - (e.clientY - box.top) / box.height) * 14}deg`);
                });
                card.addEventListener('pointerleave', () => { card.style.removeProperty('--rx'); card.style.removeProperty('--ry'); });
            });

            if (! form) return; // already paid

            // The arrow follows the finger; past most of the way it pays, short of that it springs back
            const knob = slide?.querySelector('[data-knob]');
            const fill = slide?.querySelector('[data-fill]');
            const reach = () => slide.clientWidth - knob.offsetWidth - 8;
            const move = (x, glide) => {
                const transition = glide && ! calm ? 'transform .45s cubic-bezier(.2, .7, .3, 1), width .45s cubic-bezier(.2, .7, .3, 1)' : 'none';
                knob.style.transition = fill.style.transition = transition;
                knob.style.transform = `translateX(${x}px)`;
                fill.style.width = x ? `${x + knob.offsetWidth + 8}px` : '0';
            };
            let from = null;
            let dragged = false;

            slide?.addEventListener('pointerdown', (e) => { from = e.clientX; dragged = false; slide.setPointerCapture(e.pointerId); });
            slide?.addEventListener('pointermove', (e) => {
                if (from === null || 'busy' in slide.dataset) return;
                const x = Math.max(0, Math.min(reach(), e.clientX - from));
                dragged ||= x > 6;
                if (dragged) move(x, false);
            });
            slide?.addEventListener('click', (e) => {
                const far = parseFloat(knob.style.transform.replace(/[^\d.]/g, '')) || 0;
                from = null;
                // A swipe that stopped short is not a payment
                if (dragged && far < reach() * .85) { e.preventDefault(); move(0, true); }
            });

            // Every pay button: show it working for a moment, then post exactly what the button would have posted
            form.addEventListener('submit', (e) => {
                if (form.dataset.sent) return;
                e.preventDefault();
                if (form.dataset.busy) return;
                form.dataset.busy = '1';

                const button = e.submitter ?? form.querySelector('[data-pay]');
                button.dataset.busy = '';
                if (button === slide) move(reach(), true);
                setTimeout(() => { form.dataset.sent = '1'; form.requestSubmit(button); }, 900);
            });
            addEventListener('pageshow', (e) => {
                if (! e.persisted) return; // back from the browser's page cache: make the buttons usable again
                delete form.dataset.busy; delete form.dataset.sent;
                form.querySelectorAll('[data-pay]').forEach((button) => { delete button.dataset.busy; });
                if (slide) move(0, false);
            });
        })();
    </script>

@include('partials.footer')
