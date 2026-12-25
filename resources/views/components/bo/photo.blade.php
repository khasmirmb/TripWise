{{-- Drop zone over a real file input. `current` is the URL of the saved picture; clearing a new choice goes back to it.
     <x-bo.photo name="image" label="Photo" :current="$ferry->image ? asset('ferries/' . $ferry->image) : null" accept=".jpg,.jpeg,.png" /> --}}
@props(['name', 'label' => null, 'hint' => null, 'required' => false, 'value' => null, 'current' => null, 'accept' => 'image/jpeg,image/png,image/webp', 'error' => null, 'mb' => 5])
@php
    require resource_path('views/components/bo/setup.php');

    // `mb` is the limit the form's controller checks; the server's own may be lower
    $max = (int) min($mb * 1048576, \Illuminate\Http\UploadedFile::getMaxFilesize());
    $types = collect(explode(',', $accept))->map(fn ($type) => strtoupper(preg_replace('~^(image/|\.)~', '', trim($type))))
        ->map(fn ($type) => ['JPEG' => 'JPG', '*' => 'Any picture'][$type] ?? $type)->filter()->unique()->join(', ', ' or ');
@endphp

<x-bo.field kind="photo" :label="$label" :hint="$hint" :message="$message" :required="$required" :attributes="$wrap">
    <x-slot:native>
        <input type="file" {{ $rest->class('bo-photo-in') }} name="{{ $name }}" accept="{{ $accept }}" data-bo-field data-current="{{ $current }}" data-max="{{ $max }}" aria-label="{{ $spoken }}{{ $current ? ', replace the picture' : '' }}" title=""
            @required($required && ! $current) @if ($message) aria-invalid="true" @endif
            @dragenter="bo.over = true" @dragover="bo.over = true" @dragleave="bo.over = false" @drop="bo.over = false">
    </x-slot:native>

    <div class="bo-photo" @if ($current) data-full @endif :data-full="bo.preview || bo.current ? '' : null" :data-over="bo.over ? '' : null" :data-bad="bo.bad || bo.problem ? '' : null">
        <div class="bo-photo-ask" @if ($current) style="display: none" @endif x-show="! bo.preview && ! bo.current">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
            <strong>Drop a picture here, or choose one</strong>
            {{-- A page's own hint states its own, lower limit --}}
            <small>{{ $types }}@unless ($hint), up to {{ round($max / 1048576) }} MB @endunless</small>
        </div>
        <img @if ($current) src="{{ $current }}" @else style="display: none" @endif :src="bo.preview || bo.current || null" x-show="bo.preview || bo.current" alt="{{ $spoken }}">
    </div>

    <div class="bo-photo-bar" @unless ($current) style="display: none" @endunless x-show="bo.preview || bo.current">
        <span role="status" x-text="bo.sent ? 'Uploading ' + bo.sent + '%' : bo.name || 'Saved picture. Click or drop to replace it.'">Saved picture. Click or drop to replace it.</span>
        <button type="button" class="bo-text" x-show="bo.preview" style="display: none" @click="bo.clear()">Clear</button>
    </div>
</x-bo.field>
