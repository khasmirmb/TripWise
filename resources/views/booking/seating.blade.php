@include('partials.header')

    @include('components.navigation')

    @include('layouts.progress', ['step' => 4])

    <main class="flex-1 bg-base-200">
        <div class="mx-auto max-w-7xl space-y-6 px-4 py-8">
            <div>
                <h1 class="font-display text-3xl font-extrabold tracking-tight">Choose your seats</h1>
                <p class="mt-1 text-base-content/70">
                    Thank you for booking with TripWise. Pick a seat for each passenger to get your e-ticket.
                    Updates about this trip go to {{ $contactPerson->email }}.
                </p>
            </div>

            <livewire:seat-picker :booking-id="$departBookId" label="Departure" />

            @if ($returnBookId)
                <livewire:seat-picker :booking-id="$returnBookId" label="Return" />
            @endif

            <p class="text-sm text-base-content/70">
                Keep your reference {{ $returnBookId ? 'numbers' : 'number' }}: you can come back to choose seats or download tickets from
                <a href="{{ route('booking.manage.show') }}" class="link link-primary">Manage Booking</a>.
            </p>
        </div>
    </main>

@include('partials.footer')
