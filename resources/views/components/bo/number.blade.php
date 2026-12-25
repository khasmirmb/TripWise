{{-- A stepper, or a money field when it has a prefix.
     <x-bo.number name="seats" label="Seats" :min="1" :max="200" /> <x-bo.number name="price" label="Fare" prefix="₱" :min="0" /> --}}
@props(['name', 'label' => null, 'hint' => null, 'required' => false, 'value' => null, 'min' => null, 'max' => null, 'step' => null, 'prefix' => null, 'placeholder' => null, 'error' => null])
@php
    require resource_path('views/components/bo/setup.php');
    $step ??= $prefix ? '0.01' : '1';
@endphp

<x-bo.field kind="number" :label="$label" :hint="$hint" :message="$message" :required="$required" :attributes="$wrap">
    <x-slot:native>
        <div class="bo-number" @unless ($prefix) data-stepper @endunless>
            @if ($prefix)
                <b aria-hidden="true">{{ $prefix }}</b>
            @else
                <span wire:ignore class="contents">
                    <button type="button" class="bo-step" aria-label="{{ $spoken }}: one less" :disabled="bo.stuck(-1)" @click="bo.bump(-1)">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14" /></svg>
                    </button>
                </span>
            @endif
            <input type="number" {{ $rest }} name="{{ $name }}" value="{{ $value }}" step="{{ $step }}" inputmode="{{ (string) $step === '1' ? 'numeric' : 'decimal' }}" data-bo-field aria-label="{{ $spoken }}" placeholder="{{ $placeholder }}" autocomplete="off"
                @isset($min) min="{{ $min }}" @endisset @isset($max) max="{{ $max }}" @endisset @required($required) @if ($message) aria-invalid="true" @endif>
            @unless ($prefix)
                <span wire:ignore class="contents">
                    <button type="button" class="bo-step" aria-label="{{ $spoken }}: one more" :disabled="bo.stuck(1)" @click="bo.bump(1)">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" /></svg>
                    </button>
                </span>
            @endunless
        </div>
    </x-slot:native>
</x-bo.field>
