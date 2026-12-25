@php
    $go = in_array($result['key'] ?? '', ['go', 'done']);
    $canBoard = $tracks && ($result['key'] ?? '') === 'go';
    $manila = fn ($time) => $time->timezone('Asia/Manila')->format('g:i A');
    $fares = \App\Models\Passenger::FARE_TYPES;
    $idChecks = $booking ? \App\Models\DiscountCheck::forPassengers($booking->passengers) : collect(); // what staff made of each ID before the trip
@endphp

{{-- Polls so the counts follow the other gates, and a ferry that leaves stops boarding --}}
<div wire:poll.15s x-data="ticketScanner" @keydown.window="catchScan($event)" class="space-y-6">
    @if (! $tracks)
        <p role="status" class="rounded-2xl border-2 border-warning bg-base-100 px-5 py-4 font-medium">Tickets can be checked, but boarding cannot be recorded yet. Ask your administrator to run the database update.</p>
    @endif

    @if ($sailing)
        @include('admin.scan.sailing', ['fold' => true])
    @else
        <p class="rounded-3xl border border-base-300 bg-base-100 p-8 text-lg">There are no sailings ahead. Tickets can still be checked below.</p>
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,25rem)_minmax(0,1fr)] lg:items-start xl:grid-cols-[minmax(0,30rem)_minmax(0,1fr)]">
        {{-- Getting the reference in --}}
        <section aria-label="Scan" class="overflow-hidden rounded-3xl border border-base-300 bg-base-100">
            <form action="{{ route('admin.check.booking') }}" method="POST" @submit.prevent="send($refs.reference.value)" class="p-5 lg:p-6">
                @csrf
                <label for="reference" class="font-display text-xl font-bold">Ticket reference</label>
                <div class="mt-3 flex gap-2">
                    <input type="text" id="reference" name="reference" x-ref="reference" required maxlength="60" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="go" aria-describedby="reference-hint" wire:ignore
                        class="h-14 w-full min-w-0 rounded-xl border-2 border-base-content/30 bg-base-100 px-4 font-mono text-lg transition-colors duration-150 hover:border-base-content/60 focus:border-base-content focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 focus:ring-offset-base-100">
                    <button type="submit" class="btn btn-primary h-14 min-h-0 px-6 text-base">Check</button>
                </div>
                <p id="reference-hint" class="mt-2 text-sm text-base-content/70">Scan the barcode with a USB scanner any time, or type the reference and press Enter.</p>
            </form>

            <div wire:ignore class="border-t border-base-300 p-5 lg:p-6">
                <div x-show="camera === 'on' || camera === 'starting'" x-cloak class="relative overflow-hidden rounded-2xl bg-neutral">
                    <video x-ref="video" muted playsinline class="block min-h-48 w-full"></video>
                    {{-- The aiming line: the barcode has to cross it from end to end --}}
                    <span x-show="camera === 'on'" class="absolute inset-x-[6%] top-1/2 h-24 -translate-y-1/2 rounded-xl border-2 border-white" aria-hidden="true"><span class="absolute inset-x-2 top-1/2 border-t-2 border-error"></span></span>
                </div>

                <div x-show="camera === 'on'" x-cloak class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-base-content/70">Fill the frame with the barcode, from end to end.</p>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-outline min-h-11" @click="flip()">Switch camera</button>
                        <button type="button" class="btn btn-outline min-h-11" @click="stop()">Turn off</button>
                    </div>
                </div>
                <p x-show="camera === 'starting'" x-cloak class="mt-4 text-sm text-base-content/70" role="status">Starting the camera. If the browser asks, choose Allow.</p>

                <div x-show="! ['on', 'starting'].includes(camera)" class="grid min-h-64 content-center justify-items-center gap-4 rounded-2xl border-2 border-dashed border-base-content/30 p-6 text-center">
                    <svg class="size-14 text-base-content/70" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 3.75H6A2.25 2.25 0 0 0 3.75 6v1.5M16.5 3.75H18A2.25 2.25 0 0 1 20.25 6v1.5m0 9V18A2.25 2.25 0 0 1 18 20.25h-1.5m-9 0H6A2.25 2.25 0 0 1 3.75 18v-1.5M7.5 8.25v7.5M10 8.25v7.5M12 8.25v7.5M14.75 8.25v7.5M16.5 8.25v7.5" /></svg>
                    <div role="status" class="max-w-xs">
                        <p class="font-display text-lg font-bold" x-text="problems[camera]?.[0]">Scan with the camera</p>
                        <p class="mt-1 text-sm text-base-content/70" x-text="problems[camera]?.[1]">Your browser will ask to use the camera. Choose Allow.</p>
                    </div>
                    <button type="button" class="btn btn-outline min-h-11" x-show="camera !== 'insecure'" @click="start()" x-text="camera === 'off' ? 'Turn on the camera' : 'Try again'">Turn on the camera</button>
                </div>

                {{-- Phones refuse a live camera on an http:// address, but they always let you take a picture --}}
                <label class="btn btn-outline mt-4 min-h-12 w-full focus-within:outline focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-primary">
                    <input type="file" accept="image/*" capture="environment" class="sr-only" @change="photo($event.target)">
                    <span x-text="reading ? 'Reading the picture' : 'Take a picture of the barcode'">Take a picture of the barcode</span>
                </label>
                <p x-show="unread" x-cloak role="alert" class="mt-3 rounded-xl border-2 border-warning px-4 py-3 font-medium">No barcode found in that picture. Hold the phone level, closer, and in good light. Or type the reference.</p>
                <p class="mt-3 text-sm text-base-content/70">Your phone works too: sign in on it and open Scan tickets.</p>
            </div>
        </section>

        {{-- The answer. On a phone it moves above the scanner --}}
        <section x-ref="answer" aria-label="Result" @class(['scroll-mt-20', 'max-lg:order-first' => $result])>
            {{-- Shown from the moment of a scan until the server answers, so the last ticket's "Good to go" is never read as this one's --}}
            <div x-show="waiting" x-cloak role="status" class="grid min-h-64 content-center justify-items-center gap-3 rounded-3xl border-2 border-base-content bg-base-100 p-8 text-center">
                <p class="font-display text-4xl font-extrabold" x-text="slow ? 'No answer yet' : 'Checking'">Checking</p>
                <p class="text-base-content/70" x-show="slow">Check the internet connection, then scan the ticket again. Do not let them on yet.</p>
            </div>

            <div x-show="! waiting" aria-live="assertive">
                @if ($result)
                    <div wire:key="answer-{{ $bookingId }}-{{ $result['key'] }}" data-result="{{ $result['key'] }}" @class(['overflow-hidden rounded-3xl border-2 bg-base-100', 'border-success' => $go, 'border-error' => ! $go])>
                        <div @class(['flex items-start gap-4 p-5 lg:gap-6 lg:p-8', 'text-base-100', 'bg-success' => $go, 'bg-error' => ! $go])>
                            <svg class="size-14 shrink-0 lg:size-20" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $go ? 'm4.5 12.75 6 6 9-13.5' : 'M6 18 18 6M6 6l12 12' }}" /></svg>
                            <div class="min-w-0">
                                <h2 class="font-display text-4xl font-extrabold leading-none tracking-tight lg:text-6xl">{{ $result['title'] }}</h2>
                                <p class="mt-2 text-lg font-medium lg:text-xl">{{ $result['text'] }}</p>
                            </div>
                        </div>

                        <div class="p-5 lg:p-8">
                            @if ($result['notice'] ?? null)
                                <p class="mb-5 flex items-start gap-3 rounded-2xl border-2 border-warning px-4 py-3 text-lg font-semibold">
                                    <svg class="mt-0.5 size-6 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                                    {{ $result['notice'] }}
                                </p>
                            @endif
                            <p class="break-all font-mono text-sm text-base-content/70">{{ $booking->reference_number ?? $checked }}</p>

                            @if ($booking)
                                <ul class="mt-2 divide-y divide-base-300">
                                    @foreach ($booking->passengers as $passenger)
                                        @php
                                            $boarded = $tracks ? $passenger->boarded_at : null;
                                            $tick = $canBoard && ! $boarded;
                                        @endphp
                                        <li wire:key="passenger-{{ $passenger->id }}">
                                            <label @class(['flex min-h-16 items-center gap-4 py-3', 'cursor-pointer' => $tick])>
                                                @if ($tick)
                                                    <input type="checkbox" wire:model="picked" value="{{ $passenger->id }}" class="checkbox-primary checkbox size-8 shrink-0 rounded-lg border-2">
                                                @endif
                                                <span class="min-w-0 flex-1">
                                                    <span class="block text-xl font-bold leading-tight lg:text-2xl">{{ $passenger->first_name }} {{ $passenger->middle_name }} {{ $passenger->last_name }}</span>
                                                    <span class="mt-0.5 block text-base-content/70">{{ $passenger->accommodation }}, {{ Str::lower($passenger->gender) }}, {{ \Carbon\Carbon::parse($passenger->birthdate)->age }} years old</span>
                                                    @if ($passenger->discount_type !== 'Regular')
                                                        @php
                                                            $fare = $fares[$passenger->discount_type]['label'] ?? $passenger->discount_type;
                                                            $seen = ($idChecks[$passenger->id] ?? null)?->state === \App\Models\DiscountCheck::APPROVED;
                                                        @endphp
                                                        <span @class(['mt-1.5 inline-block rounded-lg border-2 px-2.5 py-0.5 font-semibold', 'border-base-300' => $seen, 'border-warning' => ! $seen])>{{ $seen ? "$fare, ID checked" : "$fare, check the ID" }}</span>
                                                    @endif
                                                    @if ($boarded)
                                                        <span class="mt-1 block font-semibold text-success">On board since {{ $manila($boarded) }}</span>
                                                    @endif
                                                </span>
                                                <span class="shrink-0 text-right">
                                                    @if ($passenger->seat)
                                                        <span class="block text-sm text-base-content/70">Seat</span>
                                                        <span class="block font-display text-3xl font-extrabold leading-none tabular-nums lg:text-4xl">{{ $passenger->seat->seat_number }}</span>
                                                    @else
                                                        <span class="block font-semibold">No seat chosen</span>
                                                    @endif
                                                </span>
                                            </label>
                                        </li>
                                    @endforeach
                                </ul>

                                @if ($booking->cargoLines()->isNotEmpty())
                                    <h3 class="mt-4 font-display text-lg font-bold">Vehicles and cargo</h3>
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($booking->cargoLines() as $line)
                                            <li class="text-lg"><span class="font-semibold tabular-nums">{{ $line->quantity }} × {{ $line->name }}</span>@if ($line->details), {{ $line->details }}@endif</li>
                                        @endforeach
                                    </ul>
                                @endif
                            @endif

                            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                                @if ($canBoard)
                                    @php
                                        $left = $booking->passengers->whereNull('boarded_at')->count();
                                        $all = $left === 1 ? 'Board passenger' : "Board all $left";
                                    @endphp
                                    <button type="button" wire:key="board-{{ $left }}" wire:click="board" @click="ready()" wire:loading.attr="disabled" wire:target="board" :disabled="! $wire.picked.length" class="btn btn-primary h-16 min-h-0 flex-1 text-xl"
                                        x-text="$wire.picked.length === {{ $left }} ? '{{ $all }}' : 'Board ' + $wire.picked.length + ' of {{ $left }}'">{{ $all }}</button>
                                @endif
                                <button type="button" wire:click="next" @click="ready()" @class(['btn h-16 min-h-0 text-xl', 'btn-outline' => $canBoard, 'btn-primary flex-1' => ! $canBoard])>Next ticket</button>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="rounded-3xl border border-base-300 bg-base-100 p-5 lg:p-8">
                        <h2 class="font-display text-3xl font-extrabold tracking-tight lg:text-4xl">Ready for the next ticket</h2>
                        <p class="mt-1 text-base-content/70">The answer appears here: who may board, their seats, and any ID to check.</p>

                        @if ($lastOn->isNotEmpty())
                            <h3 class="mt-6 font-display text-lg font-bold">Last on board</h3>
                            <ul class="mt-1 divide-y divide-base-300">
                                @foreach ($lastOn as $passenger)
                                    <li wire:key="last-{{ $passenger->id }}" class="flex items-baseline justify-between gap-4 py-3">
                                        <span class="min-w-0 truncate font-semibold">{{ $passenger->first_name }} {{ $passenger->last_name }}</span>
                                        <span class="shrink-0 text-base-content/70">{{ $passenger->seat ? 'Seat ' . $passenger->seat->seat_number . ', ' : '' }}{{ $manila($passenger->boarded_at) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
            </div>
        </section>
    </div>
</div>

@assets
<script src="https://cdn.jsdelivr.net/npm/@zxing/library@0.21.3/umd/index.min.js" defer></script>
@endassets

@script
<script>
    Alpine.data('ticketScanner', () => ({
        camera: 'off', // off, starting, on, or a key of problems
        waiting: false,
        slow: false,
        reading: false, // a picture
        unread: false,
        problems: {
            off: ['Scan with the camera', 'Your browser will ask to use the camera. Choose Allow.'],
            denied: ['The camera is blocked', 'Press the icon beside the web address, set Camera to Allow, then try again. Or type the reference above.'],
            missing: ['No camera found', 'Plug one in and try again, or use the USB scanner or type the reference above.'],
            insecure: ['Take a picture instead', 'A live camera needs an address that starts with https://. A picture works on this one.'],
            busy: ['The camera did not start', 'Close other apps or tabs that use it, then try again. Or type the reference above.'],
            unloaded: ['The camera scanner did not load', 'Check the internet connection and reload the page. You can still type the reference above.'],
        },
        facing: 'environment', // back camera first: tickets are scanned, not selfies
        last: null,
        lastAt: 0,
        round: 0,

        async init() {
            this.ready();
            // Someone who allowed the camera before should not have to press a button every time
            const permission = await navigator.permissions?.query({ name: 'camera' }).catch(() => null);
            if (permission?.state === 'granted') this.start();
        },
        destroy() { this.stop() },

        // Only where there is a mouse: on a phone focusing the field would open the keyboard over the camera
        ready() {
            if (matchMedia('(pointer: fine)').matches) this.$refs.reference.focus({ preventScroll: true });
        },

        // A USB scanner types like a keyboard. Whatever was clicked last, its characters and Enter belong in the field,
        // never on a button that still has focus. Only what a reference starts with: "/" belongs to the search in the top bar
        catchScan(event) {
            const typing = event.target.closest?.('input:not([type=checkbox]), textarea, select, [contenteditable]');
            if (! typing && /^[a-z0-9]$/i.test(event.key) && ! event.ctrlKey && ! event.metaKey && ! event.altKey) this.$refs.reference.focus({ preventScroll: true });
        },

        async send(code) {
            this.$refs.reference.value = '';
            if (! code.trim()) return;
            const round = ++this.round; // a late answer to an earlier scan must not uncover the result
            this.waiting = true;
            this.slow = false;
            setTimeout(() => { if (round === this.round) this.slow = true }, 6000);
            await this.$wire.check(code);
            if (round !== this.round) return;
            this.waiting = false;
            if (matchMedia('(max-width: 1023px)').matches) this.$nextTick(() => this.$refs.answer.scrollIntoView({ block: 'start' }));
        },

        // On window, not in this object: Alpine's proxies break the library's internals
        reader() {
            return window.gateReader ??= new ZXing.BrowserMultiFormatReader(new Map([
                [ZXing.DecodeHintType.POSSIBLE_FORMATS, [ZXing.BarcodeFormat.CODE_128]],
                [ZXing.DecodeHintType.TRY_HARDER, true], // also reads it sideways
            ]), 120);
        },

        async start() {
            if (! window.isSecureContext) return this.camera = 'insecure';
            if (! window.ZXing) return this.camera = 'unloaded';
            this.camera = 'starting';
            try {
                // The thin bars need a sharp picture, so ask for more than the usual 640 pixels
                await this.reader().decodeFromConstraints(
                    { video: { facingMode: { ideal: this.facing }, width: { ideal: 1920 }, height: { ideal: 1080 } } },
                    this.$refs.video,
                    (result) => { if (result) this.seen(result.getText()) },
                );
                this.camera = 'on';
            } catch (error) {
                this.camera = /NotAllowed|Permission/i.test(error) ? 'denied' : (/NotFound|not supported/i.test(error) ? 'missing' : 'busy');
            }
        },
        stop() {
            window.gateReader?.reset();
            this.camera = 'off';
        },
        flip() {
            this.stop();
            this.facing = this.facing === 'environment' ? 'user' : 'environment';
            this.start();
        },

        async photo(input) {
            const file = input.files[0];
            if (! file) return;
            if (! window.ZXing) return this.camera = 'unloaded';
            this.stop();
            this.reading = true;
            this.unread = false;
            const url = URL.createObjectURL(file);
            try {
                this.send((await this.reader().decodeFromImageUrl(url)).getText());
            } catch {
                this.unread = true;
            }
            URL.revokeObjectURL(url);
            input.value = ''; // the same picture again must count as a change
            this.reading = false;
        },

        // The camera reads the same code many times a second: it counts again only after leaving the frame for a while
        seen(text) {
            const again = text === this.last && Date.now() - this.lastAt < 2500;
            this.last = text;
            this.lastAt = Date.now();
            if (! again) this.send(text);
        },
    }));
</script>
@endscript
