@include('admin.partials.header')

@php
    $today = now('Asia/Manila')->toDateString();
    // "Add sailings" on an empty day of the board starts the run there
    $from = request()->query('date');
    $from = is_string($from) && \Carbon\Carbon::canBeCreatedFromFormat($from, 'Y-m-d') && $from >= $today ? $from : '';
    $weekdays = ['mo' => 'Mon', 'tu' => 'Tue', 'we' => 'Wed', 'th' => 'Thu', 'fr' => 'Fri', 'sa' => 'Sat', 'su' => 'Sun'];
@endphp

<x-bo.page title="Add sailings" lede="Plan one trip or a whole run. You see every sailing before it is created.">
    <x-slot:actions>
        <a href="{{ route('admin.schedule') }}" class="btn btn-outline">Back to schedules</a>
    </x-slot:actions>
</x-bo.page>

@include('livewire.fleet.flash')

<form action="{{ route('admin.schedule.add-process') }}" method="POST" @change="read()" @input.debounce.200ms="read()"
    x-data="schedulePlan({
        run: true,
        today: @js($today),
        preview: @js(route('admin.schedule.ferry-info')),
        origin: @js(old('origin', '')),
        destination: @js(old('destination', '')),
        vessel: @js((string) old('vessel', '')),
        start: @js(old('start_date', $from)),
        end: @js(old('end_date', $from)),
        days: @js(array_values((array) old('days', $from ? [strtolower(substr(\Carbon\Carbon::parse($from)->format('D'), 0, 2))] : array_keys($weekdays)))),
    })"
    class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[minmax(0,1fr)_26rem]">
    @csrf

    <div class="min-w-0 space-y-6">
        @include('admin.schedules.crud.fields')

        <x-bo.panel title="Times" hint="Manila time. An arrival earlier than the departure lands the next day.">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-bo.time name="departure_time" label="Leaves at" required />
                <x-bo.time name="arrival_time" label="Lands at" required />
            </div>
            <p class="mt-3 text-sm text-base-content/70" x-show="crossing" x-cloak aria-live="polite">A crossing of <span class="font-semibold text-base-content" x-text="crossing"></span><span x-show="overnight">, landing the next day</span>.</p>
        </x-bo.panel>

        <x-bo.panel title="Days" hint="Choose the weekdays it sails, then the first and the last day of the run.">
            <fieldset>
                <legend class="mb-2 text-sm font-semibold">Sails on</legend>
                <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                    @foreach ($weekdays as $value => $label)
                        <label>
                            <input type="checkbox" name="days[]" value="{{ $value }}" class="peer sr-only" x-model="days">
                            <span class="grid h-12 cursor-pointer select-none place-items-center rounded-xl border-2 border-base-300 bg-base-100 font-semibold transition duration-150 ease-out hover:border-base-content/50 active:scale-95 motion-reduce:transition-none peer-checked:border-base-content peer-checked:bg-base-content peer-checked:text-base-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="mt-3 grid grid-cols-3 gap-2 sm:flex">
                    <button type="button" class="btn btn-outline px-2 sm:px-4" @click="days = @js(array_keys($weekdays))">Every day</button>
                    <button type="button" class="btn btn-outline px-2 sm:px-4" @click="days = ['mo', 'tu', 'we', 'th', 'fr']">Weekdays</button>
                    <button type="button" class="btn btn-outline px-2 sm:px-4" @click="days = ['sa', 'su']">Weekends</button>
                </div>
                @error('days') <p class="mt-2 text-sm font-medium text-error">{{ $message }}</p> @enderror
            </fieldset>

            <input type="hidden" name="start_date" :value="start">
            <input type="hidden" name="end_date" :value="end">

            <div class="mt-6 border-t border-base-300 pt-6">
                <div class="flex items-center justify-between gap-3">
                    <p class="font-semibold" aria-live="polite" x-text="! start ? 'Tap the first day' : (! end ? date(start) + ' to… tap the last day' : (start === end ? date(start) + ' only' : date(start) + ' to ' + date(end)))"></p>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-outline btn-square" @click="offset--" :disabled="offset === 0" aria-label="Previous month">@include('livewire.fleet.icon', ['name' => 'back'])</button>
                        <button type="button" class="btn btn-outline btn-square" @click="offset++" aria-label="Next month">@include('livewire.fleet.icon', ['name' => 'back', 'class' => 'size-5 rotate-180'])</button>
                    </div>
                </div>
                <div class="mt-4 grid gap-8 md:grid-cols-2">
                    @foreach ([0, 1] as $i)
                        <div @class(['max-md:hidden' => $i === 1])>
                            <p class="font-display text-lg font-bold" x-text="month({{ $i }}).toLocaleDateString('en-US', { month: 'long', year: 'numeric' })"></p>
                            <div class="mt-2 grid grid-cols-7 gap-1 text-center text-xs text-base-content/60" aria-hidden="true">
                                @foreach ($weekdays as $label)<span class="py-1">{{ $label }}</span>@endforeach
                            </div>
                            <div class="grid grid-cols-7 gap-1">
                                <template x-for="cell in cells({{ $i }})" :key="cell.key">
                                    <div class="aspect-square">
                                        <template x-if="cell.date">
                                            <button type="button" @click="pick(cell.date)" :disabled="cell.past" :aria-pressed="cell.edge"
                                                :aria-label="date(cell.date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }) + (cell.problem ? ', clashes' : cell.sails ? ', sails' : '')"
                                                class="grid size-full place-items-center rounded-xl border-2 font-semibold tabular-nums transition duration-150 ease-out enabled:hover:border-base-content enabled:active:scale-90 disabled:cursor-not-allowed disabled:text-base-content/30 motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary"
                                                :class="[
                                                    cell.problem ? 'bg-error/15 text-error line-through' : cell.sails ? 'bg-primary text-primary-content' : cell.inside ? 'bg-base-200 text-base-content/60' : '',
                                                    cell.edge ? 'border-base-content' : 'border-transparent',
                                                ]" x-text="cell.number"></button>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>
                    @endforeach
                </div>
                <ul class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm text-base-content/70">
                    <li class="flex items-center gap-2"><span class="size-4 rounded bg-primary" aria-hidden="true"></span> Sails</li>
                    <li class="flex items-center gap-2"><span class="size-4 rounded border border-base-300 bg-base-200" aria-hidden="true"></span> In the run, no sailing</li>
                    <li class="flex items-center gap-2"><span class="size-4 rounded border border-error bg-error/15" aria-hidden="true"></span> Cannot sail</li>
                </ul>
                @error('start_date') <p class="mt-2 text-sm font-medium text-error">{{ $message }}</p> @enderror
                @error('end_date') <p class="mt-2 text-sm font-medium text-error">{{ $message }}</p> @enderror
            </div>
        </x-bo.panel>
    </div>

    {{-- What is about to be created: the server's own plan, sailing by sailing --}}
    <aside class="overflow-hidden rounded-3xl border-2 border-base-content bg-base-100 [box-shadow:6px_6px_0_0_oklch(var(--b3))] lg:sticky lg:top-24" aria-labelledby="preview-title">
        <div class="flex h-1.5" aria-hidden="true">
            @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $stripe)<span class="flex-1" style="background:{{ $stripe }}"></span>@endforeach
        </div>
        <div class="p-6">
            <h2 id="preview-title" class="font-display text-xl font-bold">What will be created</h2>

            <div x-show="! ready">
                <p class="mt-1 text-sm text-base-content/70">Fill these in and every sailing is listed here.</p>
                <ul class="mt-4 space-y-3">
                    <template x-for="[label, done] in steps" :key="label">
                        <li class="flex items-center gap-3" :class="done ? 'text-base-content/60' : 'font-semibold'">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full border-2" :class="done ? 'border-primary bg-primary text-primary-content' : 'border-dashed border-base-content/40'">
                                <svg x-show="done" class="size-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                            </span>
                            <span x-text="label"></span><span class="sr-only" x-text="done ? 'done' : 'missing'"></span>
                        </li>
                    </template>
                </ul>
            </div>

            <div x-show="ready" x-cloak :class="busy && 'opacity-50'" class="transition-opacity duration-150">
                <p class="mt-2 flex items-baseline gap-2" aria-live="polite">
                    <span class="font-display text-6xl font-extrabold leading-none tracking-tight tabular-nums" x-text="tooMany ? '{{ \App\Http\Controllers\AdminScheduleController::MAX_SAILINGS }}+' : (sailings ? kept.length : '…')"></span>
                    <span class="font-display text-xl font-bold" x-text="kept.length === 1 ? 'sailing' : 'sailings'"></span>
                </p>
                <p class="mt-3 text-base-content/80" x-text="summary"></p>
                <p class="mt-3 font-semibold"><span x-text="ports[origin] ?? origin"></span> to <span x-text="ports[destination] ?? destination"></span></p>
                <p class="text-sm text-base-content/70"><span x-text="clock(departure)"></span> to <span x-text="clock(arrival)"></span><span x-show="overnight"> the next day</span></p>
                <p class="mt-2 text-sm text-base-content/70" x-show="terminal" x-text="terminal"></p>

                <p x-show="tooMany" class="mt-4 rounded-xl border border-error bg-error/10 p-3 text-sm font-medium">At most {{ \App\Http\Controllers\AdminScheduleController::MAX_SAILINGS }} sailings can be created at once. End the run earlier and add the rest after.</p>
                <p x-show="sailings && ! sailings.length" class="mt-4 rounded-xl border border-error bg-error/10 p-3 text-sm font-medium">None of the chosen weekdays fall between those dates.</p>
                <p x-show="failed" x-text="failed" class="mt-4 rounded-xl border border-error bg-error/10 p-3 text-sm font-medium"></p>
                <div x-show="problems.length" class="mt-4 rounded-xl border border-error bg-error/10 p-3 text-sm">
                    <p class="font-medium" x-text="kept.length > problems.length ? problems.length + ' cannot sail. Change the time, the vessel or the days, or create the rest without them.' : 'None of these can sail. Change the time, the vessel or the days.'"></p>
                    <button type="button" class="btn btn-outline mt-3 w-full" x-show="kept.length > problems.length" @click="skip = problems.map((sailing) => sailing.date)" x-text="problems.length === 1 ? 'Leave out this date' : 'Leave out these ' + problems.length + ' dates'"></button>
                </div>
                <template x-for="date in skip" :key="date"><input type="hidden" name="skip[]" :value="date"></template>

                <ol class="mt-5 max-h-80 divide-y divide-base-300 overflow-y-auto border-y border-base-300" tabindex="0" aria-label="Sailings to be created">
                    <template x-for="sailing in [...problems, ...kept.filter((s) => ! s.problem)]" :key="sailing.date">
                        <li class="py-2.5 pr-2">
                            <p class="flex items-baseline justify-between gap-3">
                                <span class="font-semibold" x-text="date(sailing.date)"></span>
                                <span class="shrink-0 text-sm tabular-nums" :class="sailing.problem ? 'font-semibold text-error' : 'text-base-content/70'" x-text="sailing.problem ? 'Cannot sail' : sailing.departs"></span>
                            </p>
                            <p x-show="sailing.problem" class="mt-0.5 text-sm text-base-content/70" x-text="sailing.problem"></p>
                        </li>
                    </template>
                </ol>
            </div>

            <button type="submit" class="btn btn-primary mt-6 w-full" :disabled="! ready || blocked"
                x-text="ready && kept.length ? 'Create ' + kept.length + (kept.length === 1 ? ' sailing' : ' sailings') : 'Create sailings'">Create sailings</button>
        </div>
    </aside>
</form>

@include('admin.schedules.crud.route-script')

@include('admin.partials.footer')
