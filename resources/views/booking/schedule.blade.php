@include('partials.header')

    @include('components.navigation')

    @include('layouts.itinerary')

    @include('layouts.progress', ['step' => 1])

    <main class="flex-1 bg-base-200">
        {{-- No bottom padding below lg: the picker ends in its sticky total bar --}}
        <div class="mx-auto max-w-[100rem] px-4 pt-8 sm:pt-12 lg:px-10 lg:pb-20">
            <h1 class="font-display text-4xl font-extrabold leading-none tracking-tight sm:text-5xl">Choose your sailing</h1>
            <p class="mb-8 mt-3 max-w-2xl text-base-content/70 sm:mb-10 sm:text-lg">
                {{ is_null($return_date) ? 'Pick a day, then tap the class you want on a sailing.' : 'Pick a day and a class for the trip out, then do the same for the trip back.' }}
            </p>

            <livewire:sailing-picker :depart-date="$depart_date" :return-date="$return_date" />
        </div>
    </main>

@include('partials.footer')
