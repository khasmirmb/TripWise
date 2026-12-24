@include('admin.partials.header')

@php
    $section = 'grid gap-x-8 gap-y-4 border-b border-base-300 p-4 last:border-b-0 sm:p-5 lg:grid-cols-[15rem_minmax(0,1fr)]';
    $chip = 'inline-flex h-11 cursor-pointer select-none items-center rounded-xl border border-base-300 bg-base-100 px-4 text-sm font-medium transition duration-150 ease-out hover:border-base-content/40 active:scale-[.97] peer-checked:border-base-content peer-checked:bg-base-content peer-checked:text-base-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary';
@endphp

<div class="min-w-0">
    <a href="{{ route('admin.schedule') }}" class="mb-2 inline-flex items-center gap-1 text-sm font-medium text-base-content/60 hover:text-base-content">
        @include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-4'])
        Schedules
    </a>
    <h1 class="font-display text-3xl font-bold tracking-tight">Add schedule</h1>
    <p class="mt-1 text-sm text-base-content/60">One sailing is created for every chosen weekday between the two dates. Every field is required.</p>
</div>

@include('livewire.fleet.flash')

<form action="{{ route('admin.schedule.add-process') }}" method="POST" class="max-w-5xl space-y-4" id="schedule-form">
    @csrf

    <div class="rounded-2xl border border-base-300 bg-base-100">
        <section class="{{ $section }}">
            <div>
                <h2 class="font-display text-lg font-semibold">Route</h2>
                <p class="text-sm text-base-content/60">Where the vessel leaves from and where it lands.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Origin</span></div>
                    <select name="origin" class="select w-full @error('origin') select-error @enderror" required>
                        <option value="" @selected(old('origin') === null)>Select a port</option>
                        @foreach ($ports->sortBy('location') as $port)
                            <option value="{{ $port->name }}" @selected(old('origin') === $port->name)>{{ $port->location }}</option>
                        @endforeach
                    </select>
                    @error('origin') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Destination</span></div>
                    <select name="destination" class="select w-full @error('destination') select-error @enderror" required>
                        <option value="" @selected(old('destination') === null)>Select a port</option>
                        @foreach ($ports->sortBy('location') as $port)
                            <option value="{{ $port->name }}" @selected(old('destination') === $port->name)>{{ $port->location }}</option>
                        @endforeach
                    </select>
                    @error('destination') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
            </div>
        </section>

        <section class="{{ $section }}">
            <div>
                <h2 class="font-display text-lg font-semibold">Dates</h2>
                <p class="text-sm text-base-content/60">The first and last day of the run, and the weekdays the vessel sails.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Starting date</span></div>
                    <input type="date" name="start_date" min="{{ now()->toDateString() }}" class="input w-full @error('start_date') input-error @enderror" required value="{{ old('start_date') }}">
                    @error('start_date') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Ending date</span></div>
                    <input type="date" name="end_date" min="{{ now()->toDateString() }}" class="input w-full @error('end_date') input-error @enderror" required value="{{ old('end_date') }}">
                    @error('end_date') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
                <fieldset class="sm:col-span-2">
                    <legend class="label"><span class="label-text">Sailing days</span></legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['mo' => 'Mon', 'tu' => 'Tue', 'we' => 'Wed', 'th' => 'Thu', 'fr' => 'Fri', 'sa' => 'Sat', 'su' => 'Sun'] as $value => $day)
                            <label>
                                <input type="checkbox" name="days[]" value="{{ $value }}" class="peer sr-only" @checked(in_array($value, old('days', [])))>
                                <span class="{{ $chip }}">{{ $day }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('days') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </fieldset>
            </div>
        </section>

        <section class="{{ $section }}">
            <div>
                <h2 class="font-display text-lg font-semibold">Times</h2>
                <p class="text-sm text-base-content/60">Manila time. An arrival earlier than the departure counts as the next day.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Departure time</span></div>
                    <input type="time" name="departure_time" class="input w-full @error('departure_time') input-error @enderror" required value="{{ old('departure_time') }}">
                    @error('departure_time') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Arrival time</span></div>
                    <input type="time" name="arrival_time" class="input w-full @error('arrival_time') input-error @enderror" required value="{{ old('arrival_time') }}">
                    @error('arrival_time') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
            </div>
        </section>

        <section class="{{ $section }}">
            <div>
                <h2 class="font-display text-lg font-semibold">Vessel</h2>
                <p class="text-sm text-base-content/60">Seats are created from the vessel's fares.</p>
            </div>
            <label class="form-control w-full sm:max-w-sm">
                <div class="label"><span class="label-text">Vessel</span></div>
                <select name="vessel" class="select w-full @error('vessel') select-error @enderror" required>
                    <option value="" @selected(old('vessel') == '')>Select a vessel</option>
                    @foreach ($ferries as $ferry)
                        <option value="{{ $ferry->id }}" @selected(old('vessel') == $ferry->id)>{{ $ferry->name }}</option>
                    @endforeach
                </select>
                @error('vessel') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
            </label>
        </section>
    </div>

    <div class="sticky bottom-4 z-10 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl border border-base-300 bg-base-100 px-4 py-3 shadow-sm">
        <p class="min-w-0 flex-1 basis-60 text-sm text-base-content/70" id="schedule-count" aria-live="polite"></p>
        <div class="ml-auto flex gap-2">
            <a href="{{ route('admin.schedule') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">Add schedule</button>
        </div>
    </div>
</form>

@include('admin.schedules.crud.route-script')

<script>
    // How many sailings the form is about to create: one per chosen weekday from the starting to the ending date
    (() => {
        const form = document.getElementById('schedule-form');
        const output = document.getElementById('schedule-count');
        const weekday = { su: 0, mo: 1, tu: 2, we: 3, th: 4, fr: 5, sa: 6 };
        const format = (date) => date.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });

        const count = () => {
            const start = form.elements.namedItem('start_date').value;
            const end = form.elements.namedItem('end_date').value;
            const days = [...form.querySelectorAll('input[name="days[]"]:checked')].map((input) => weekday[input.value]);

            if (! start || ! end || ! days.length) {
                output.textContent = 'Choose the dates and at least one sailing day.';
                return;
            }
            if (end <= start) {
                output.textContent = 'The ending date must be after the starting date.';
                return;
            }

            let total = 0;
            const last = new Date(end + 'T00:00');
            for (const day = new Date(start + 'T00:00'); day <= last; day.setDate(day.getDate() + 1)) {
                // The server's recurrence library leaves out a Monday that is the ending date itself; count what it will create
                if (days.includes(day.getDay()) && ! (day.getDay() === 1 && day.getTime() === last.getTime())) total++;
            }

            output.innerHTML = '';
            const strong = document.createElement('strong');
            strong.className = 'font-semibold text-base-content';
            strong.textContent = 'Creates ' + total + (total === 1 ? ' sailing' : ' sailings');
            output.append(strong, ' from ' + format(new Date(start + 'T00:00')) + ' to ' + format(last) + '.');
        };

        form.addEventListener('input', count);
        form.addEventListener('change', count);
        count();
    })();
</script>

@include('admin.partials.footer')
