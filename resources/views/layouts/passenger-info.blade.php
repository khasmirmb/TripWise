{{-- One card per passenger; the script in booking/passenger.blade.php folds them into an accordion.
     $field, $fieldLabel, $fieldInput, $fieldError and $fieldTick come from that page too. --}}
@php
    $nameFields = [
        ['firstname', 'First name', true, 'Enter the first name.'],
        ['middlename', 'Middle name', false, ''],
        ['lastname', 'Last name', true, 'Enter the last name.'],
    ];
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

    <div id="passenger-panel-{{ $x }}" data-panel class="border-t border-base-300 px-4 {{ $passenger > 1 ? 'pb-6' : 'pb-2' }} pt-5 sm:px-6">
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

        <div class="grid gap-x-4 gap-y-2 sm:grid-cols-3">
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

            <x-birthday name="birthday{{ $x }}" :value="$saved['birthday'] ?? null" :travel="$travelDay" :autofill="$x === 1" required class="sm:col-span-3 xl:col-span-2" />

            {{-- Class: only on a leg where the party mixes them, posting class_dep{x} / class_ret{x}. The server keeps the counts --}}
            @foreach ($legs as $label => $leg)
                @continue($leg[3]->unique('type')->count() < 2)
                @php
                    $name = ($label === 'Departure' ? 'class_dep' : 'class_ret') . $x;
                    $mine = old($name, $leg[3][$x - 1]->type);
                @endphp
                <fieldset data-field data-class @error($name) data-invalid @enderror class="group/field min-w-0 sm:col-span-3">
                    <legend class="mb-1.5 text-xs font-medium text-base-content/60">{{ count($legs) > 1 ? "Class on the " . strtolower($label) : 'Class for this passenger' }}</legend>
                    <div class="grid grid-cols-2 gap-2 lg:grid-cols-4">
                        @foreach ($leg[3]->unique('type') as $fare)
                            <label class="relative cursor-pointer">
                                <input type="radio" name="{{ $name }}" value="{{ $fare->type }}" @checked($mine === $fare->type) data-price="{{ (float) $fare->price }}" aria-describedby="{{ $name }}-error {{ $name }}-swapped" class="peer sr-only">
                                <span class="flex h-full min-h-[3.75rem] flex-col justify-center rounded-2xl border-2 border-base-300 px-3.5 py-2.5 transition duration-150 ease-out hover:-translate-y-0.5 hover:border-base-content/50 active:translate-y-0 active:scale-[.97] peer-checked:border-primary peer-checked:bg-primary/10 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary group-data-[invalid]/field:!border-error motion-reduce:transform-none motion-reduce:transition-none">
                                    <span class="break-words pr-6 font-semibold leading-tight">{{ $fare->type }}</span>
                                    <span class="text-sm tabular-nums text-base-content/70">{{ $money($fare->price) }}</span>
                                </span>
                                <svg class="pointer-events-none absolute right-3 top-3 hidden size-4 text-primary peer-checked:block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                            </label>
                        @endforeach
                    </div>
                    <p id="{{ $name }}-swapped" data-swapped role="status" class="mt-1 text-sm font-medium empty:hidden"></p>
                    <p id="{{ $name }}-error" data-error class="{{ $fieldError }}">@error($name){{ $message }}@enderror</p>
                </fieldset>
            @endforeach

            {{-- Fare type: one per person, posting fare_type{x}. The server works the price out again --}}
            @if (count($fareTypes) > 1)
            @php
                $chosen = old("fare_type{$x}", $saved['classification'] ?? null);
                $chosen = is_string($chosen) && isset($fareTypes[$chosen]) ? $chosen : 'Regular';
            @endphp
            {{-- data-prices: the legs where everyone is in one class; the script adds this passenger's own class on the others --}}
            <fieldset data-field data-fare data-prices="{{ collect($legs)->filter(fn ($leg) => $leg[3]->unique('type')->count() < 2)->map(fn ($leg) => (float) $leg[2])->values()->toJson() }}" @error("fare_type{$x}") data-invalid @enderror class="group/field min-w-0 sm:col-span-3">
                <legend class="mb-1.5 text-xs font-medium text-base-content/60">Fare for this passenger</legend>
                <div class="grid grid-cols-2 gap-2 lg:grid-cols-4">
                    @foreach ($fareTypes as $type => $share)
                        @php $off = collect($legs)->sum(fn ($leg) => \App\Models\Passenger::discountOn($type, $leg[3][$x - 1]->price)); @endphp
                        <label class="relative cursor-pointer">
                            <input type="radio" name="fare_type{{ $x }}" value="{{ $type }}" @checked($chosen === $type) data-off="{{ $off }}" data-percent="{{ round($share * 100, 2) }}"
                                data-label="{{ \App\Models\Passenger::FARE_TYPES[$type]['label'] }}"
                                aria-describedby="fare_type{{ $x }}-error fare_type{{ $x }}-suggest" class="peer sr-only">
                            <span class="flex h-full min-h-[5.5rem] flex-col justify-between rounded-2xl border-2 border-base-300 px-3.5 py-3 transition duration-150 ease-out hover:-translate-y-0.5 hover:border-base-content/50 active:translate-y-0 active:scale-[.97] peer-checked:border-primary peer-checked:bg-primary/10 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary group-data-[suggest]/field:peer-[[value=Senior]]:border-dashed group-data-[suggest]/field:peer-[[value=Senior]]:border-primary motion-reduce:transform-none motion-reduce:transition-none">
                                <span class="pr-6 text-sm font-semibold leading-tight">{{ \App\Models\Passenger::FARE_TYPES[$type]['label'] }}</span>
                                <span class="mt-2">
                                    <span data-price-now class="block whitespace-nowrap font-display text-lg font-bold leading-tight tabular-nums">{{ $money(collect($legs)->sum(fn ($leg) => $leg[3][$x - 1]->price) - $off) }}</span>
                                    <span class="block text-xs text-base-content/70">{{ $share ? round($share * 100, 2) . '% off, ' . \App\Models\Passenger::FARE_TYPES[$type]['id'] : 'Full fare' }}</span>
                                </span>
                            </span>
                            <svg class="pointer-events-none absolute right-3 top-3 hidden size-4 text-primary peer-checked:block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        </label>
                    @endforeach
                </div>
                {{-- One line for either: the senior fare is offered when the birthdate allows it, never chosen for them --}}
                <div class="grid *:[grid-area:1/1]">
                    <p id="fare_type{{ $x }}-error" data-error class="{{ $fieldError }}">@error("fare_type{$x}"){{ $message }}@enderror</p>
                    <p id="fare_type{{ $x }}-suggest" data-suggest role="status" class="{{ $fieldError }} !text-base-content"></p>
                </div>
                <div class="*:mt-2">@include('booking.partials.id-check', ['x' => $x])</div>
            </fieldset>
            @endif
        </div>

        @if ($passenger > 1)
            <div class="mt-2 flex justify-end">
                <button type="button" data-next hidden class="min-h-11 rounded-xl border-2 border-base-content px-5 font-semibold transition duration-150 ease-out hover:bg-base-content hover:text-base-100 active:scale-[.98] motion-reduce:transition-none motion-reduce:active:scale-100">
                    {{ $x < $passenger ? 'Next passenger' : 'Done' }}
                </button>
            </div>
        @endif
    </div>
</section>
@endfor
