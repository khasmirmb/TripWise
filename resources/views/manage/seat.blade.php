@include('partials.header')

    @include('components.navigation')

    <main class="flex-1 bg-base-200">
        <div class="mx-auto max-w-7xl space-y-6 px-4 py-8">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="font-display text-3xl font-extrabold tracking-tight">Choose your seats</h1>
                    <p class="text-base-content/70">Pick a seat for each passenger to get your e-ticket.</p>
                </div>
                <a href="{{ route('booking.manage.show') }}" class="btn btn-ghost btn-sm">Back to Manage Booking</a>
            </div>

            @foreach (['success' => 'alert-success', 'status' => 'alert-success', 'error' => 'alert-error'] as $key => $class)
                @if (session($key))
                    <div role="alert" class="alert {{ $class }}">{{ session($key) }}</div>
                @endif
            @endforeach

            <livewire:seat-picker :booking-id="$booking->id" :reference="$booking->reference_number" :label="$booking->trip_type" />
        </div>
    </main>

@include('partials.footer')
