{{-- Month calendar over a real date field; the value is Y-m-d. :value, :min and :max take a string or a Carbon date.
     <x-bo.date name="departure_date" label="Departure date" :min="now('Asia/Manila')" required />
     Keys: arrows by day and week, Home/End, PageUp/PageDown by month, with Shift by year. The month name opens the years. --}}
@props(['name', 'label' => null, 'hint' => null, 'required' => false, 'value' => null, 'min' => null, 'max' => null, 'placeholder' => 'Choose a date', 'error' => null])
@php
    require resource_path('views/components/bo/setup.php');

    // An unreadable old() value becomes an empty field, as in a browser
    $day = fn ($date) => blank($date) ? null : rescue(fn () => \Carbon\Carbon::parse($date)->format('Y-m-d'), null, false);
    [$value, $min, $max] = [$day($value), $day($min), $day($max)];
    $spelled = $value ? \Carbon\Carbon::parse($value)->format('D, M j, Y') : null;
@endphp

<x-bo.field kind="date" :label="$label" :hint="$hint" :message="$message" :required="$required" :attributes="$wrap">
    <x-slot:native>
        <input type="date" {{ $rest->class('bo-native') }} name="{{ $name }}" value="{{ $value }}" data-bo-field tabindex="-1" aria-hidden="true" @if ($min) min="{{ $min }}" @endif @if ($max) max="{{ $max }}" @endif @required($required) @if ($message) aria-invalid="true" @endif>
    </x-slot:native>

    <button type="button" class="bo-trigger" data-bo-trigger aria-haspopup="dialog" aria-expanded="false" aria-label="{{ $spoken }}{{ $spelled ? ', ' . $spelled : '' }}"
        :aria-label="@js($spoken) + ', ' + (bo.value ? bo.full(bo.value) : @js($required ? 'required, empty' : 'empty'))"
        :aria-expanded="bo.open" :aria-invalid="bo.bad || !! bo.problem" :disabled="bo.off"
        @click="bo.open ? bo.hide() : bo.show()" @keydown.down.prevent="bo.show()">
        <span class="bo-value" @unless ($value) data-empty @endunless :data-empty="bo.value ? null : ''" x-text="bo.value ? bo.text() : @js($placeholder)">{{ $spelled ?? $placeholder }}</span>
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" /></svg>
    </button>

    <div popover="manual" class="bo-pop" role="dialog" aria-label="{{ $spoken }}" @keydown="bo.key($event)">
        <div class="bo-cal">
            <div class="bo-head">
                <button type="button" class="bo-round" aria-label="Previous month" :disabled="bo.view !== 'days' || bo.stuck(-1)" @click="bo.move(bo.shift(-1), false)">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
                </button>
                <button type="button" class="bo-title" :aria-label="bo.title() + ', choose a year'" :aria-expanded="bo.view === 'years'" @click="bo.view = bo.view === 'years' ? 'days' : 'years'; bo.land()">
                    <span x-text="bo.title()" aria-live="polite"></span>
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                </button>
                <button type="button" class="bo-round" aria-label="Next month" :disabled="bo.view !== 'days' || bo.stuck(1)" @click="bo.move(bo.shift(1), false)">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                </button>
            </div>

            <template x-if="bo.open && bo.view === 'days'">
                <div :data-dir="bo.dir">
                    {{-- Keyed by month, so a new month is a new grid and slides in --}}
                    <template x-for="month in [bo.cursor.slice(0, 7)]" :key="month">
                        <div role="grid" class="bo-month" :aria-label="bo.title()">
                            <div role="row" class="bo-week">
                                @foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $weekday)
                                    <span role="columnheader" aria-label="{{ $weekday }}">{{ substr($weekday, 0, 3) }}</span>
                                @endforeach
                            </div>
                            <template x-for="(week, row) in bo.weeks()" :key="row">
                                <div role="row" class="bo-week">
                                    <template x-for="(date, column) in week" :key="date ?? column">
                                        <div role="gridcell">
                                            <template x-if="date">
                                                <button type="button" class="bo-key" :data-date="date" :aria-label="bo.full(date)" :aria-pressed="date === bo.value" :aria-disabled="! bo.may(date)" :aria-current="date === bo.today() ? 'date' : null"
                                                    :data-today="date === bo.today() ? '' : null" :tabindex="date === bo.cursor ? 0 : -1" @click="bo.pick(date)"><span x-text="Number(date.slice(8))"></span></button>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </template>

            <template x-if="bo.open && bo.view === 'years'">
                <div class="bo-years" role="group" aria-label="Year">
                    <template x-for="year in bo.years()" :key="year">
                        <button type="button" class="bo-key" :data-year="year" :aria-pressed="year === Number(bo.cursor.slice(0, 4))" :tabindex="year === Number(bo.cursor.slice(0, 4)) ? 0 : -1" @click="bo.pickYear(year)" x-text="year"></button>
                    </template>
                </div>
            </template>

            <div class="bo-foot">
                <button type="button" class="bo-text" :disabled="! bo.may(bo.today())" @click="bo.pick(bo.today())">Today</button>
                @unless ($required)
                    <button type="button" class="bo-text" :disabled="! bo.value" @click="bo.hide(); bo.set('')">Clear</button>
                @endunless
            </div>
        </div>
    </div>
</x-bo.field>
