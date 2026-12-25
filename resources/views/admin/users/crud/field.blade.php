{{-- One labelled text field of the account form. Expects $name, $label; optional $type, $value, $hint, $optional, $placeholder.
     A password gets a show button. --}}
@php $isPassword = ($type ?? 'text') === 'password'; @endphp
<div @if ($isPassword) x-data="{ shown: false }" @endif>
    <label for="user-{{ $name }}" class="bo-label">{{ $label }} @if ($optional ?? false)<span class="font-normal text-base-content/60">(optional)</span>@endif</label>
    <div class="relative">
        <input id="user-{{ $name }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" @unless ($isPassword) value="{{ old($name, $value ?? '') }}" @endunless
            maxlength="255" autocomplete="{{ $isPassword ? 'new-password' : 'off' }}" placeholder="{{ $placeholder ?? '' }}"
            @required(! ($optional ?? false)) @if ($isPassword) minlength="8" :type="shown ? 'text' : 'password'" @endif
            @error($name) aria-invalid="true" @enderror
            @if (isset($hint) || $errors->has($name)) aria-describedby="user-{{ $name }}-note" @endif
            @class(['input w-full', 'pr-20' => $isPassword, 'input-error' => $errors->has($name)])>
        @if ($isPassword)
            <button type="button" @click="shown = ! shown" :aria-pressed="shown" aria-label="Show password" class="absolute inset-y-0 right-0 rounded-xl px-4 text-sm font-semibold text-base-content/70 hover:text-base-content focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary" x-text="shown ? 'Hide' : 'Show'">Show</button>
        @endif
    </div>
    @if ($errors->has($name))
        <p id="user-{{ $name }}-note" class="bo-error">{{ $errors->first($name) }}</p>
    @elseif (isset($hint))
        <p id="user-{{ $name }}-note" class="bo-hint">{{ $hint }}</p>
    @endif
</div>
