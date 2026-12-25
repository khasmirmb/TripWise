{{-- Searchable dropdown over a real <select>.
     <x-bo.select name="ferry_id" label="Ferry" :options="[7 => ['label' => 'MV Anata', 'hint' => '64 seats', 'image' => asset('ferries/anata.jpg')]]" placeholder="Choose a ferry" />
     With `add`, what was typed in the filter can be chosen too, so the server must take values that are not options.
     An optional field can be set back to its placeholder. Script that sets the field itself must dispatch `change`. --}}
@props(['name', 'label' => null, 'hint' => null, 'required' => false, 'value' => null, 'options' => [], 'placeholder' => null, 'error' => null, 'add' => false])
@php
    require resource_path('views/components/bo/setup.php');

    $value = is_bool($value) ? (int) $value : $value;
    $options = collect($options)->map(fn ($option) => is_array($option) ? $option : ['label' => $option]);
    $blank = $placeholder ?? 'Choose one';
    $now = $options->first(fn ($option, $key) => (string) $key === (string) $value);
@endphp

<x-bo.field kind="select" :label="$label" :hint="$hint" :message="$message" :required="$required" :attributes="$wrap">
    <x-slot:native>
        <select {{ $rest->class('bo-native') }} name="{{ $name }}" data-bo-field @if ($add) data-add @endif tabindex="-1" aria-hidden="true" @required($required) @if ($message) aria-invalid="true" @endif>
            @unless ($options->has(''))
                <option value="">{{ $blank }}</option>
            @endunless
            @foreach ($options as $key => $option)
                <option value="{{ $key }}" @selected((string) $key === (string) $value) data-hint="{{ $option['hint'] ?? '' }}" data-image="{{ $option['image'] ?? '' }}">{{ $option['label'] }}</option>
            @endforeach
        </select>
    </x-slot:native>

    <button type="button" class="bo-trigger" data-bo-trigger role="combobox" aria-haspopup="listbox" aria-expanded="false" aria-label="{{ $spoken }}"
        :aria-expanded="bo.open" :aria-controls="bo.uid + '-list'" :aria-invalid="bo.bad || !! bo.problem" :disabled="bo.off" @if ($required) aria-required="true" @endif
        @click="bo.open ? bo.hide() : bo.show()" @keydown="bo.press($event)">
        <template x-if="bo.now?.image"><img class="bo-thumb" :src="bo.now?.image" alt=""></template>
        <span class="bo-value" @if (blank($value)) data-empty @endif :data-empty="bo.value === '' ? '' : null"><span x-text="bo.now?.label ?? @js($blank)">{{ $now['label'] ?? $blank }}</span><small x-show="bo.now?.hint" x-text="bo.now?.hint">{{ $now['hint'] ?? '' }}</small></span>
        <svg class="bo-chevron" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
    </button>

    <div popover="manual" class="bo-pop" @keydown="bo.key($event)">
        <div class="bo-find" :data-quiet="bo.list.length < 8 && ! bo.find ? '' : null">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>
            <input type="text" x-model="bo.find" @input.stop="bo.at = 0" @change.stop maxlength="60" autocomplete="off" placeholder="Type to filter" role="combobox" aria-expanded="true" aria-autocomplete="list" aria-label="Filter {{ $spoken }}"
                :aria-controls="bo.uid + '-list'" :aria-activedescendant="bo.shown().length ? bo.uid + '-' + bo.at : null">
        </div>
        <div class="bo-list" role="listbox" tabindex="-1" aria-label="{{ $spoken }}" :id="bo.uid + '-list'" :aria-activedescendant="bo.shown().length ? bo.uid + '-' + bo.at : null">
            <template x-for="(option, i) in bo.open ? bo.shown() : []" :key="option.value">
                <div class="bo-option" role="option" :id="bo.uid + '-' + i" :aria-selected="option.value === bo.value" :data-at="i === bo.at ? '' : null" @pointermove="bo.at = i" @click="bo.choose(option)">
                    <template x-if="option.image"><img class="bo-thumb" :src="option.image" alt="" loading="lazy"></template>
                    <span><span x-text="option.label"></span><template x-if="option.hint"><small x-text="option.hint"></small></template></span>
                    <template x-if="option.value === bo.value"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg></template>
                </div>
            </template>
            <p class="bo-none" x-show="bo.found().length > 50" style="display: none">Type to find more.</p>
            <p class="bo-none" role="status" x-show="! bo.shown().length" x-text="bo.find ? 'Nothing matches “' + bo.find + '”.' : 'Nothing to choose from yet.'"></p>
        </div>
    </div>
</x-bo.field>
