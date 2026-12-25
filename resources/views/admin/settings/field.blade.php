{{-- One field of config/site.php. Expects $key, $item (its entry in the config) and $f (starting values); lives inside fields.blade.php --}}
@php
    $type = $item['type'];
    $hint = $item['hint'] ?? null;
    $max = $item['max'] ?? ($type === 'tel' ? 40 : 255);
    $error = $errors->first($key);
    $needed = ! empty($item['required']);
    $about = collect([$hint ? "$key-hint" : null, $error ? "$key-error" : null])->filter()->join(' ');
    $link = 'min-h-11 text-sm font-semibold underline decoration-base-content/30 decoration-2 underline-offset-4 hover:decoration-base-content ' . $focus;
@endphp
<div class="min-w-0" @isset($item['when']) x-show="f.{{ $item['when'][0] }} === @js($item['when'][1])" @endisset>
    @if ($type === 'toggle')
        <label class="flex min-h-11 cursor-pointer items-center justify-between gap-4">
            <span>
                <span class="block font-display text-lg font-bold">{{ $item['label'] }}</span>
                @if ($hint) <span class="block text-sm text-base-content/60">{{ $hint }}</span> @endif
            </span>
            <span class="flex shrink-0 items-center gap-3">
                <span class="text-sm font-semibold" x-text="f.{{ $key }} ? 'On' : 'Off'" aria-hidden="true">{{ $f[$key] ? 'On' : 'Off' }}</span>
                <input type="checkbox" role="switch" name="{{ $key }}" value="1" x-model="f.{{ $key }}" @checked($f[$key]) class="toggle toggle-primary">
            </span>
        </label>
        @if ($error) <p class="mt-1.5 text-sm font-medium text-error" role="alert">{{ $error }}</p> @endif
    @elseif ($type === 'photo')
        <x-bo.photo :name="$key" :label="$item['label']" :current="$photos[$key]" accept="image/jpeg,image/png,image/webp" :mb="8"
            :hint="$hint ?? 'At least 600 by 400 pixels, up to 8 MB. Wide photos look best.'" x-on:change="pick('{{ $key }}', $event.target.files[0])" />
        <button type="button" class="{{ $link }}" x-show="! back.{{ $key }} && ! picked.{{ $key }} && nowPhotos.{{ $key }} !== firstPhotos.{{ $key }}" x-cloak x-on:click="putBack('{{ $key }}', true)">Back to the original photo</button>
        <p class="text-sm" x-show="back.{{ $key }}" x-cloak>
            The original photo comes back when you save.
            <button type="button" class="{{ $link }}" x-on:click="putBack('{{ $key }}', false)">Keep this one</button>
        </p>
    @else
        @if (in_array($type, ['number', 'percent'], true))
            <x-bo.number :name="$key" :label="$item['label'] . (isset($item['suffix']) ? ' (' . $item['suffix'] . ')' : '')" :value="$f[$key]" :prefix="$type === 'percent' ? '%' : null"
                :min="$item['min'] ?? 0" :max="$item['max'] ?? 100" :hint="$hint" required x-model="f.{{ $key }}" />
        @elseif ($type === 'choice')
            <x-dynamic-component :component="count($item['options']) > 5 ? 'bo.select' : 'bo.segmented'" :name="$key" :label="$item['label']" :options="$item['options']" :value="$f[$key]" :hint="$hint" required x-model="f.{{ $key }}" />
        @else
            <label for="{{ $key }}" class="{{ $field }}">{{ $item['label'] }}@if ($needed) <span class="text-error" aria-hidden="true">*</span>@endif</label>
            @if ($type === 'textarea')
                <textarea id="{{ $key }}" name="{{ $key }}" rows="3" maxlength="{{ $max }}" x-model="f.{{ $key }}" @if ($about) aria-describedby="{{ $about }}" @endif @if ($error) aria-invalid="true" @endif @required($needed)
                    class="textarea w-full text-base leading-relaxed {{ $error ? 'textarea-error' : '' }}">{{ $f[$key] }}</textarea>
            @else
                <input id="{{ $key }}" name="{{ $key }}" type="{{ $type }}" maxlength="{{ $max }}" value="{{ $f[$key] }}" x-model="f.{{ $key }}" @if ($type === 'url') placeholder="https://" @endif
                    @if ($about) aria-describedby="{{ $about }}" @endif @if ($error) aria-invalid="true" @endif @required($needed) class="input w-full {{ $error ? 'input-error' : '' }}">
            @endif
            <div class="mt-1.5 flex items-start justify-between gap-4 text-sm text-base-content/60">
                <p id="{{ $key }}-hint">{{ $hint }}</p>
                @isset($item['max'])
                    <p class="shrink-0 tabular-nums" :class="f.{{ $key }}.length >= {{ $max }} && 'font-semibold text-error'"><span x-text="f.{{ $key }}.length">{{ mb_strlen($f[$key]) }}</span> of {{ $max }}</p>
                @endisset
            </div>
            @if ($error) <p id="{{ $key }}-error" role="alert" class="text-sm font-medium text-error">{{ $error }}</p> @endif
        @endif

        <button type="button" class="{{ $link }}" x-show="f.{{ $key }} !== original.{{ $key }} && original.{{ $key }} !== ''" x-cloak
            x-on:click="f.{{ $key }} = original.{{ $key }}" :title="original.{{ $key }}">Back to original</button>
    @endif
</div>
