{{-- Clock keys over a real time field; the value is H:i. Any minute can be typed ("8:07", "0807", "8:07 pm").
     <x-bo.time name="departure_time" label="Departure time" :value="$schedule->departure_time" required /> --}}
@props(['name', 'label' => null, 'hint' => null, 'required' => false, 'value' => null, 'placeholder' => 'Choose a time', 'error' => null])
@php
    require resource_path('views/components/bo/setup.php');

    $value = blank($value) ? null : rescue(fn () => \Carbon\Carbon::parse($value)->format('H:i'), null, false);
    $spelled = $value ? \Carbon\Carbon::parse($value)->format('g:i A') : null;
@endphp

<x-bo.field kind="time" :label="$label" :hint="$hint" :message="$message" :required="$required" :attributes="$wrap">
    <x-slot:native>
        <input type="time" {{ $rest->class('bo-native') }} name="{{ $name }}" value="{{ $value }}" data-bo-field tabindex="-1" aria-hidden="true" @required($required) @if ($message) aria-invalid="true" @endif>
    </x-slot:native>

    <button type="button" class="bo-trigger" data-bo-trigger aria-haspopup="dialog" aria-expanded="false" aria-label="{{ $spoken }}{{ $spelled ? ', ' . $spelled : '' }}"
        :aria-label="@js($spoken) + ', ' + (bo.text() || @js($required ? 'required, empty' : 'empty'))"
        :aria-expanded="bo.open" :aria-invalid="bo.bad || !! bo.problem" :disabled="bo.off"
        @click="bo.open ? bo.hide() : bo.show()" @keydown.down.prevent="bo.show()">
        <span class="bo-value tabular-nums" @unless ($value) data-empty @endunless :data-empty="bo.value ? null : ''" x-text="bo.text() || @js($placeholder)">{{ $spelled ?? $placeholder }}</span>
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
    </button>

    <div popover="manual" class="bo-pop" role="dialog" aria-label="{{ $spoken }}" @keydown="bo.key($event)">
        <div class="bo-cal">
            <input type="text" class="bo-type" x-model="bo.typed" @input.stop @change.stop="bo.commit()" maxlength="10" autocomplete="off" :placeholder="bo.text() || 'Type it: 8:30 AM'" aria-label="Type the time, for example 8:30 AM">

            <p class="bo-clock-name">Hour</p>
            <div class="bo-clock" role="group" aria-label="Hour" @keydown="bo.roam($event, 6)">
                @foreach (range(1, 12) as $hour)
                    <button type="button" class="bo-key" aria-label="{{ $hour }} o'clock" :aria-pressed="bo.part().h === {{ $hour }}" :tabindex="(bo.part().h ?? 1) === {{ $hour }} ? 0 : -1" @click="bo.turn({ h: {{ $hour }} })">{{ $hour }}</button>
                @endforeach
            </div>

            <p class="bo-clock-name">Minute</p>
            <div class="bo-clock" role="group" aria-label="Minute" @keydown="bo.roam($event, 6)">
                @foreach (range(0, 55, 5) as $minute)
                    <button type="button" class="bo-key" aria-label="{{ $minute }} minutes" :aria-pressed="bo.part().m === {{ $minute }}" :tabindex="Math.floor((bo.part().m ?? 0) / 5) * 5 === {{ $minute }} ? 0 : -1" @click="bo.turn({ m: {{ $minute }} })">{{ sprintf('%02d', $minute) }}</button>
                @endforeach
            </div>

            <div class="mt-4 grid grid-cols-2 gap-1.5" role="group" aria-label="Morning or afternoon" @keydown="bo.roam($event, 2)">
                @foreach (['AM' => 'false', 'PM' => 'true'] as $half => $pm)
                    <button type="button" class="bo-key" :aria-pressed="bo.part().pm === {{ $pm }}" :tabindex="(bo.part().pm ?? false) === {{ $pm }} ? 0 : -1" @click="bo.turn({ pm: {{ $pm }} })">{{ $half }}</button>
                @endforeach
            </div>

            <div class="bo-foot">
                @if ($required)
                    <span></span>
                @else
                    <button type="button" class="bo-text" :disabled="! bo.value" @click="bo.hide(); bo.set('')">Clear</button>
                @endif
                <button type="button" class="bo-text" @click="bo.commit() && bo.hide()">Done</button>
            </div>
        </div>
    </div>
</x-bo.field>
