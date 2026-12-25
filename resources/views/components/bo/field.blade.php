{{-- The frame the bo form controls share: label, the real field (`native` slot), the crafted control, hint and error.
     Used by select, date, time, number and photo; pages use those, not this. --}}
@props(['kind', 'native' => null, 'label' => null, 'hint' => null, 'message' => null, 'required' => false])

@include('components.bo.assets')

<div {{ $attributes->class('bo-field') }} x-data="boField('{{ $kind }}')"
    @pageshow.window="bo.sync()" @reset.window="setTimeout(() => bo.sync())"
    @resize.window="bo.place($event)" @scroll.window.capture.passive="bo.place($event)" @pointerdown.window="bo.leave($event)">
    @if ($label)
        <span class="bo-label" @click="bo.trigger.focus()">{{ $label }}@if ($required) <i aria-hidden="true">*</i>@endif</span>
    @endif

    <div class="bo-control">
        {{ $native }}
        {{-- Livewire leaves the crafted control alone; it redraws itself from the real field --}}
        <div wire:ignore @focusout="bo.leave($event)">
            {{ $slot }}
            <p class="bo-error" role="alert" data-bo-note x-show="bo.problem" x-text="bo.problem" style="display: none"></p>
        </div>
    </div>

    @if ($message)
        <p class="bo-error" data-bo-note x-show="! bo.problem">{{ $message }}</p>
    @endif
    @if ($hint)
        <p class="bo-hint" data-bo-note>{{ $hint }}</p>
    @endif
</div>
