@php
    // The form posts to the same route as the Manage booking page; a miss comes back here with the input kept
    $missed = session('error') && old('booking_reference') !== null;
    $field = 'h-14 w-full rounded-xl border bg-base-100 px-4 text-lg transition duration-150 ease-out placeholder:text-base-content/60 hover:border-base-content/50 focus:border-base-content focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-primary';
@endphp

    {{-- Manage booking: the lookup itself, shaped like the ticket stub the reference is printed on --}}
    <section id="find-booking" class="border-t border-base-300 bg-base-200">
        <div class="mx-auto grid max-w-screen-xl grid-cols-[minmax(0,1fr)] items-center gap-10 px-4 py-16 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] lg:gap-16 lg:py-24">
            <div>
                <h2 class="font-display text-4xl font-extrabold leading-none tracking-tight lg:text-6xl [overflow-wrap:anywhere]">{{ \App\Models\Setting::get('manage_title') }}</h2>
                <p class="mt-4 max-w-md text-lg text-base-content/70">Enter your booking reference and email to view your trip, choose seats, download your e-ticket or rebook.</p>
                <p class="mt-4 max-w-md text-base-content/70">The reference is in your confirmation email and on your e-ticket. <a href="{{ route('guide.rebooking') }}" class="link">How rebooking works</a></p>
            </div>

            <form action="{{ route('booking.manage.find') }}" method="POST" x-data="{ reference: @js((string) old('booking_reference')) }"
                @if ($missed) x-init="$nextTick(() => $el.scrollIntoView({ block: 'center' }))" @endif
                class="relative rounded-3xl border border-base-300 bg-base-100 [box-shadow:6px_6px_0_0_oklch(var(--b3))]">
                @csrf
                <div class="grid gap-5 p-6 sm:grid-cols-2 sm:p-8">
                    <div>
                        <label for="home-booking-reference" class="mb-2 block font-semibold">Booking reference</label>
                        <input id="home-booking-reference" type="text" name="booking_reference" x-model="reference" value="{{ old('booking_reference') }}" placeholder="e.g. sFHO-fDQx5n6BTnD" autocomplete="off" autocapitalize="off" spellcheck="false" required
                            class="{{ $field }} font-mono tracking-wide {{ $missed || $errors->has('booking_reference') ? 'border-error' : 'border-base-300' }}"
                            @if ($missed) aria-invalid="true" aria-describedby="home-booking-error" @endif>
                        @error('booking_reference') <p class="mt-2 text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="home-booking-email" class="mb-2 block font-semibold">Contact email</label>
                        <input id="home-booking-email" type="email" name="email" value="{{ old('email') }}" placeholder="name@email.com" autocomplete="email" required
                            class="{{ $field }} {{ $missed || $errors->has('email') ? 'border-error' : 'border-base-300' }}"
                            @if ($missed) aria-invalid="true" aria-describedby="home-booking-error" @endif>
                        @error('email') <p class="mt-2 text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    @if ($missed)
                    <p id="home-booking-error" role="alert" class="text-error sm:col-span-2">{{ session('error') }} Check both against your confirmation email.</p>
                    @endif
                </div>

                {{-- Tear line with the two punched notches of a ticket stub --}}
                <div class="relative border-t-2 border-dashed border-base-300" aria-hidden="true">
                    <span class="absolute -left-3 -top-3 size-6 rounded-full border border-base-300 bg-base-200"></span>
                    <span class="absolute -right-3 -top-3 size-6 rounded-full border border-base-300 bg-base-200"></span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-4 p-6 sm:px-8">
                    {{-- The stub prints what you type --}}
                    <p class="min-w-0 text-base-content/60">
                        <span class="block text-sm">Looking up</span>
                        <span class="block truncate font-mono text-lg font-semibold tracking-wide text-base-content" x-text="reference.trim() || 'your reference'">your reference</span>
                    </p>
                    <button type="submit"
                        class="flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-base-content px-6 sm:w-auto text-lg font-semibold text-base-100 transition duration-150 ease-out hover:-translate-y-0.5 active:translate-y-0 active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        Find my booking
                        <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
                    </button>
                </div>
            </form>
        </div>
    </section>
