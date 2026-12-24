@include('admin.partials.header')

@php
    $section = 'grid gap-x-8 gap-y-4 border-b border-base-300 p-4 last:border-b-0 sm:p-5 lg:grid-cols-[15rem_minmax(0,1fr)]';
    $chip = 'inline-flex h-11 cursor-pointer select-none items-center rounded-xl border border-base-300 bg-base-100 px-4 text-sm font-medium transition duration-150 ease-out hover:border-base-content/40 active:scale-[.97] peer-checked:border-base-content peer-checked:bg-base-content peer-checked:text-base-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary';
@endphp

<div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
    <div class="min-w-0">
        <a href="{{ route('admin.schedule') }}" class="mb-2 inline-flex items-center gap-1 text-sm font-medium text-base-content/60 hover:text-base-content">
            @include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-4'])
            Schedules
        </a>
        <h1 class="font-display text-3xl font-bold tracking-tight">Edit sailing <span class="tabular-nums">{{ $schedule->schedule_number }}</span></h1>
        <p class="mt-1 flex flex-wrap items-center gap-x-1.5 text-sm text-base-content/60">
            <span>{{ $schedule->departure_port }}</span>
            @include('livewire.fleet.icon', ['name' => 'arrow', 'class' => 'size-4'])
            <span class="sr-only">to</span>
            <span>{{ $schedule->arrival_port }}</span>
            <span>on {{ $schedule->ferries->name }}</span>
        </p>
    </div>
    <a href="{{ route('admin.schedule.seats', ['schedule' => $schedule->id]) }}" class="btn btn-outline">
        @include('livewire.fleet.icon', ['name' => 'seats'])
        Seats <span class="tabular-nums text-base-content/60">{{ $seatCount }}</span>
    </a>
</div>

@include('livewire.fleet.flash')

<form action="{{ route('admin.schedule.edit-process', ['schedule' => $schedule->id]) }}" method="POST" class="max-w-5xl space-y-4">
    @csrf

    <div class="rounded-2xl border border-base-300 bg-base-100">
        <section class="{{ $section }}">
            <div>
                <h2 class="font-display text-lg font-semibold">Status</h2>
                <p class="text-sm text-base-content/60">Once a sailing has bookings, only its status can be changed.</p>
            </div>
            <fieldset>
                <legend class="sr-only">Status</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (['In Progress', 'Canceled', 'Completed'] as $status)
                        <label>
                            <input type="radio" name="schedule_status" value="{{ $status }}" class="peer sr-only" required @checked(old('schedule_status', $schedule->schedule_status) === $status)>
                            <span class="{{ $chip }}">{{ $status }}</span>
                        </label>
                    @endforeach
                </div>
                @error('schedule_status') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
            </fieldset>
        </section>

        <section class="{{ $section }}">
            <div>
                <h2 class="font-display text-lg font-semibold">Route</h2>
                <p class="text-sm text-base-content/60">Changing the route, date, times or vessel rebuilds the sailing's seats.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Origin</span></div>
                    <select name="origin" class="select w-full @error('origin') select-error @enderror" required>
                        @foreach ($ports as $port)
                            <option value="{{ $port->name }}" @selected(old('origin', $schedule->departure_port) === $port->name)>{{ $port->location }}</option>
                        @endforeach
                    </select>
                    @error('origin') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Destination</span></div>
                    <select name="destination" class="select w-full @error('destination') select-error @enderror" required>
                        @foreach ($ports as $port)
                            <option value="{{ $port->name }}" @selected(old('destination', $schedule->arrival_port) === $port->name)>{{ $port->location }}</option>
                        @endforeach
                    </select>
                    @error('destination') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
            </div>
        </section>

        <section class="{{ $section }}">
            <div>
                <h2 class="font-display text-lg font-semibold">Date and times</h2>
                <p class="text-sm text-base-content/60">Manila time. An arrival earlier than the departure counts as the next day.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Departure date</span></div>
                    <input type="date" name="start_date" class="input w-full @error('start_date') input-error @enderror" required value="{{ old('start_date', \Carbon\Carbon::parse($schedule->departure_date)->format('Y-m-d')) }}">
                    @error('start_date') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Departure time</span></div>
                    <input type="time" name="departure_time" class="input w-full @error('departure_time') input-error @enderror" required value="{{ old('departure_time', \Carbon\Carbon::parse($schedule->departure_time)->format('H:i')) }}">
                    @error('departure_time') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
                </label>
                <label class="form-control w-full">
                    <div class="label"><span class="label-text">Arrival time</span></div>
                    <input type="time" name="arrival_time" class="input w-full @error('arrival_time') input-error @enderror" required value="{{ old('arrival_time', \Carbon\Carbon::parse($schedule->arrival_time)->format('H:i')) }}">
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
                    @foreach ($ferries as $ferry)
                        <option value="{{ $ferry->id }}" @selected(old('vessel', $schedule->ferry_id) == $ferry->id)>{{ $ferry->name }}</option>
                    @endforeach
                </select>
                @error('vessel') <p class="mt-1.5 text-sm text-error">{{ $message }}</p> @enderror
            </label>
        </section>
    </div>

    <div class="sticky bottom-4 z-10 flex flex-wrap items-center justify-end gap-2 rounded-2xl border border-base-300 bg-base-100 px-4 py-3 shadow-sm">
        <a href="{{ route('admin.schedule') }}" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary">Update sailing</button>
    </div>
</form>

@include('admin.schedules.crud.route-script')

@include('admin.partials.footer')
