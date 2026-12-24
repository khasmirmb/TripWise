{{-- One card per passenger; the script in booking/passenger.blade.php folds them into an accordion.
     $field, $fieldLabel, $fieldInput, $fieldError and $fieldTick come from that page too. --}}
@php
    $nameFields = [
        ['firstname', 'First name', true, 'Enter the first name as it is on the ID.'],
        ['middlename', 'Middle name', false, ''],
        ['lastname', 'Last name', true, 'Enter the last name as it is on the ID.'],
    ];
    $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
@endphp
@for ($x = 1; $x <= $passenger; $x++)
@php $saved = session('passengers.' . ($x - 1), []); // set once this form has been accepted: shown again when coming back from payment @endphp
<section data-passenger="{{ $x }}" class="group/card rounded-3xl border border-base-300 bg-base-100 transition-colors data-[open]:border-base-content/60" aria-labelledby="passenger-heading-{{ $x }}">
    <h2 id="passenger-heading-{{ $x }}">
        <button type="button" data-toggle aria-expanded="true" aria-controls="passenger-panel-{{ $x }}"
            class="flex min-h-[4.5rem] w-full items-center gap-4 rounded-3xl px-4 py-4 text-left sm:px-6">
            {{-- Number until the card is complete, then a tick --}}
            <span class="grid size-10 shrink-0 place-items-center rounded-full border-2 border-dashed border-base-content/40 font-display font-bold transition-colors group-data-[complete]/card:border-solid group-data-[complete]/card:border-primary group-data-[complete]/card:bg-primary group-data-[complete]/card:text-primary-content" aria-hidden="true">
                <span class="group-data-[complete]/card:hidden">{{ $x }}</span>
                <svg class="hidden size-5 group-data-[complete]/card:block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
            </span>
            <span class="min-w-0 flex-1">
                <span data-title class="block truncate font-display text-lg font-bold capitalize leading-tight">Passenger {{ $x }}</span>
                <span data-status class="block truncate text-sm text-base-content/70">Name, sex and date of birth</span>
            </span>
            <svg class="size-5 shrink-0 text-base-content/50 transition-transform duration-200 ease-out group-data-[open]/card:rotate-180 motion-reduce:transition-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
        </button>
    </h2>

    <div id="passenger-panel-{{ $x }}" data-panel class="border-t border-base-300 px-4 pb-6 pt-5 sm:px-6">
        @if ($x === 1)
            {{-- Filled in by the script from the contact person's name; posts nothing itself --}}
            <label data-same-wrap hidden class="mb-5 flex min-h-11 cursor-pointer items-center gap-3 rounded-2xl bg-base-200 px-4 py-2.5 text-sm font-medium">
                <input type="checkbox" data-same class="peer sr-only">
                <span class="grid size-6 shrink-0 place-items-center rounded-md border-2 border-base-content/40 bg-base-100 text-primary-content transition-colors peer-checked:border-primary peer-checked:bg-primary peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary" aria-hidden="true">
                    <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                </span>
                The contact person is travelling: use their name here
            </label>
        @endif

        <div class="grid gap-x-4 gap-y-4 sm:grid-cols-3">
            @foreach ($nameFields as [$name, $label, $required, $whenEmpty])
                <div data-field @error("{$name}{$x}") data-invalid @enderror class="group/field">
                    <label class="{{ $field }}">
                        <span class="{{ $fieldLabel }}">{{ $label }} @if ($required)<span class="text-error" aria-hidden="true">*</span>@else<span class="font-normal">(optional)</span>@endif</span>
                        <input type="text" name="{{ $name }}{{ $x }}" value="{{ old("{$name}{$x}", $saved[$name] ?? '') }}" @required($required) maxlength="255" autocapitalize="words" placeholder=" "
                            data-required="{{ $whenEmpty }}" aria-describedby="{{ $name }}{{ $x }}-error" class="{{ $fieldInput }} capitalize">
                        @if ($required) {!! $fieldTick !!} @endif
                    </label>
                    <p id="{{ $name }}{{ $x }}-error" data-error class="{{ $fieldError }}">@error("{$name}{$x}"){{ $message }}@enderror</p>
                </div>
            @endforeach

            {{-- Gender: two big radio tiles posting gender{x} = Male | Female, as the select did --}}
            <fieldset data-field @error("gender{$x}") data-invalid @enderror class="group/field min-w-0 sm:col-span-3 xl:col-span-1">
                <legend class="mb-1.5 text-xs font-medium text-base-content/60">Gender <span class="text-error" aria-hidden="true">*</span></legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (['Male', 'Female'] as $gender)
                        <label class="relative cursor-pointer">
                            <input type="radio" name="gender{{ $x }}" value="{{ $gender }}" @checked(old("gender{$x}", $saved['gender'] ?? '') == $gender) required
                                data-required="Choose the gender shown on the ID." aria-describedby="gender{{ $x }}-error" class="peer sr-only">
                            <span class="flex min-h-[3.75rem] items-center justify-center gap-2 rounded-2xl border-2 border-base-300 px-3 font-semibold transition duration-150 ease-out hover:border-base-content/50 active:scale-[.97] peer-checked:border-primary peer-checked:bg-primary/10 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary group-data-[invalid]/field:!border-error motion-reduce:transition-none motion-reduce:active:scale-100">
                                {{ $gender }}
                            </span>
                            <svg class="pointer-events-none absolute right-2.5 top-1/2 hidden size-4 -translate-y-1/2 text-primary peer-checked:block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        </label>
                    @endforeach
                </div>
                <p id="gender{{ $x }}-error" data-error class="{{ $fieldError }}">@error("gender{$x}"){{ $message }}@enderror</p>
            </fieldset>

            {{-- Date of birth. The native date input is what posts birthday{x}; with scripting on it is
                 hidden and filled from three quick parts (a month list, then day and year on the number pad). --}}
            <div data-field data-birthday @error("birthday{$x}") data-invalid @enderror class="group/field min-w-0 sm:col-span-3 xl:col-span-2">
                <div data-native>
                    <label class="{{ $field }}">
                        <span class="{{ $fieldLabel }}">Date of birth <span class="text-error" aria-hidden="true">*</span></span>
                        <input type="date" name="birthday{{ $x }}" value="{{ old("birthday{$x}", $saved['birthday'] ?? '') }}" max="{{ now()->toDateString() }}" required
                            data-required="Enter the date of birth." aria-describedby="birthday{{ $x }}-error" class="{{ $fieldInput }}">
                    </label>
                </div>
                <fieldset data-parts hidden class="min-w-0">
                    <legend class="mb-1.5 flex w-full items-baseline justify-between gap-3 text-xs font-medium text-base-content/60">
                        <span>Date of birth <span class="text-error" aria-hidden="true">*</span></span>
                        <span data-age class="font-semibold text-primary" aria-live="polite"></span>
                    </legend>
                    <div class="grid grid-cols-[minmax(0,1.6fr)_minmax(0,.8fr)_minmax(0,1fr)] gap-2">
                        <label class="{{ $field }}">
                            <span class="{{ $fieldLabel }}">Month</span>
                            <select data-part="month" aria-describedby="birthday{{ $x }}-error" class="{{ $fieldInput }} cursor-pointer appearance-none pr-6">
                                <option value="">Choose</option>
                                @foreach ($months as $i => $month)
                                    <option value="{{ $i + 1 }}">{{ $month }}</option>
                                @endforeach
                            </select>
                            <svg class="pointer-events-none absolute right-3 top-1/2 size-4 text-base-content/50" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                        </label>
                        <label class="{{ $field }} !px-3">
                            <span class="{{ $fieldLabel }}">Day</span>
                            <input type="text" data-part="day" inputmode="numeric" maxlength="2" pattern="[0-9]{1,2}" placeholder="DD" autocomplete="off" aria-describedby="birthday{{ $x }}-error" class="{{ $fieldInput }} !pr-0 tabular-nums">
                        </label>
                        <label class="{{ $field }} !px-3">
                            <span class="{{ $fieldLabel }}">Year</span>
                            <input type="text" data-part="year" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" placeholder="YYYY" autocomplete="off" aria-describedby="birthday{{ $x }}-error" class="{{ $fieldInput }} !pr-0 tabular-nums">
                        </label>
                    </div>
                </fieldset>
                <p id="birthday{{ $x }}-error" data-error class="{{ $fieldError }}">@error("birthday{$x}"){{ $message }}@enderror</p>
            </div>
        </div>

        @if ($passenger > 1)
            <div class="mt-6 flex justify-end">
                <button type="button" data-next hidden class="min-h-11 rounded-xl border-2 border-base-content px-5 font-semibold transition duration-150 ease-out hover:bg-base-content hover:text-base-100 active:scale-[.98] motion-reduce:transition-none motion-reduce:active:scale-100">
                    {{ $x < $passenger ? 'Next passenger' : 'Done' }}
                </button>
            </div>
        @endif
    </div>
</section>
@endfor
