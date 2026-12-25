    {{-- Departures board --}}
    <section>
        <div class="mx-auto max-w-screen-xl px-4 py-16 lg:py-24">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 class="font-display text-4xl font-extrabold leading-none tracking-tight lg:text-6xl [overflow-wrap:anywhere]">{{ \App\Models\Setting::get('sailings_title') }}</h2>
                    <p class="mt-3 max-w-xl text-lg text-base-content/70">Straight from the timetable. Open a sailing to see what each class costs and how many seats are left.</p>
                </div>
                <a href="{{ route('booking.search.show') }}" class="font-semibold underline decoration-base-300 decoration-2 underline-offset-8 hover:decoration-base-content">Search all dates</a>
            </div>

            <div class="mt-10">
                {{-- Livewire: refreshes itself, so a ferry drops off the board when it leaves --}}
                <livewire:next-sailings />
            </div>
        </div>
    </section>
