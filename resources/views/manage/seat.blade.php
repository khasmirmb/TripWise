@include('partials.header')

    @include('components.navigation')

    <main class="flex-1 bg-base-200">
        <div class="mx-auto max-w-screen-xl px-4 py-12 lg:py-20">
            <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
                <h1 class="font-display text-5xl font-extrabold leading-none tracking-tight lg:text-7xl">Choose your seats</h1>
                <a href="{{ route('booking.manage.show') }}" class="inline-flex min-h-11 items-center rounded font-semibold underline decoration-2 underline-offset-4 hover:decoration-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-base-content">Back to My booking</a>
            </div>

            <div class="mt-10 lg:mt-14">
                <livewire:seat-picker :booking-id="$booking->id" :reference="$booking->reference_number" :label="$booking->trip_type" />
            </div>
        </div>
    </main>

@include('partials.footer')
