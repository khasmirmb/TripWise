<?php

// Shared by the bo form controls (required from their @php block, so it reads and sets their variables):
// works out the value and the error message of one field.
// In:  $name, $value, $label, $attributes, optional $error (error key; needed for the rows of "type[]": error="type.2")
// Out: $value, $message, $wrap (attributes of the wrapper), $rest (attributes of the real field), $spoken (accessible name)

$model = $attributes->whereStartsWith('wire:model')->first();
$dot = str_replace(['[]', '[', ']'], ['', '.', ''], $name);

if ($model && isset($__livewire)) {
    $value = data_get($__livewire, $model);
} elseif (! str_ends_with($name, '[]')) {
    $value = old($dot, $value);
}

if ($value instanceof BackedEnum) {
    $value = $value->value;
}

$message = isset($errors) ? collect([$error ?? null, $model, $dot])->filter()->map(fn ($key) => $errors->first($key))->first(fn ($text) => $text !== '') : null;

$onWrapper = ['class', 'style', 'wire:key', 'x-show', 'x-cloak', 'x-transition'];
$wrap = $attributes->only($onWrapper);
$rest = $attributes->except([...$onWrapper, 'placeholder', 'aria-label']);
$spoken = $label ?? $attributes->get('aria-label') ?? $attributes->get('placeholder') ?? $placeholder ?? \Illuminate\Support\Str::headline($dot);
