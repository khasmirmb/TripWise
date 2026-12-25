{{-- 2 to 5 short choices, a real radio group: <x-bo.segmented name="gender" label="Gender" :options="['Male' => 'Male', 'Female' => 'Female']" />
     An option may also be ['label' => 'Counter', 'hint' => 'Cash at the port']. --}}
@props(['name', 'label' => null, 'hint' => null, 'required' => false, 'value' => null, 'options' => [], 'error' => null])
@php
    require resource_path('views/components/bo/setup.php');
    $value = is_bool($value) ? (int) $value : $value;
@endphp

@include('components.bo.assets')

<fieldset {{ $wrap->class('bo-field') }} @unless ($label) aria-label="{{ $spoken }}" @endunless>
    @if ($label)
        <legend class="bo-label">{{ $label }}@if ($required) <i aria-hidden="true">*</i>@endif</legend>
    @endif

    <div class="bo-choices" @if ($message) data-bad @endif>
        @foreach ($options as $key => $option)
            <label>
                <input type="radio" {{ $rest }} name="{{ $name }}" value="{{ $key }}" @checked(isset($value) && (string) $key === (string) $value) @required($required)>
                <span>{{ is_array($option) ? $option['label'] : $option }}@if (is_array($option) && ! empty($option['hint'])) <small>{{ $option['hint'] }}</small>@endif</span>
            </label>
        @endforeach
    </div>

    @if ($message)
        <p class="bo-error">{{ $message }}</p>
    @endif
    @if ($hint)
        <p class="bo-hint">{{ $hint }}</p>
    @endif
</fieldset>
