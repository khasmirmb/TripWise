{{-- One labelled field of the staff pages. Expects $name, $label, $type; optional $value, $autocomplete, $autofocus.
     Password fields get a show/hide button and a Caps Lock warning --}}
@php
    $isPassword = $type === 'password';
    $id = 'auth-' . $name;
@endphp
<div @if ($isPassword) x-data="{ shown: false, caps: false }" @endif>
    <label for="{{ $id }}" class="block font-semibold">{{ $label }}</label>
    <div class="relative mt-2">
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" required
            @isset($value) value="{{ $value }}" @endisset
            @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset
            @if ($autofocus ?? false) autofocus @endif
            @if ($type === 'email') placeholder="name@email.com" @endif
            @if ($isPassword) :type="shown ? 'text' : 'password'" @keydown="caps = $event.getModifierState?.('CapsLock') ?? false" @keyup="caps = $event.getModifierState?.('CapsLock') ?? false" @blur="caps = false" @endif
            @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror
            class="h-14 w-full rounded-xl border-2 bg-base-100 px-4 text-lg transition-colors duration-150 ease-out placeholder:text-base-content/35 hover:border-base-content/50 focus:border-base-content focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-primary {{ $isPassword ? 'pr-14' : '' }} @error($name) border-error @else border-base-300 @enderror">
        @if ($isPassword)
        <button type="button" x-cloak @click="shown = ! shown" :aria-pressed="shown" :aria-label="shown ? 'Hide password' : 'Show password'"
            class="absolute right-2 top-1/2 flex size-10 -translate-y-1/2 items-center justify-center rounded-lg text-base-content/60 transition duration-150 ease-out hover:bg-base-200 hover:text-base-content active:scale-90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">
            <svg x-show="! shown" class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>
            <svg x-show="shown" class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>
        </button>
        @endif
    </div>
    @error($name) <p id="{{ $id }}-error" class="mt-2 font-medium text-error">{{ $message }}</p> @enderror
    @if ($isPassword)
    <p x-cloak x-show="caps" role="status" class="mt-2 flex items-center gap-2 font-medium text-warning">
        <svg class="size-5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 10.5 12 3m0 0 7.5 7.5M12 3v18" /></svg>
        Caps Lock is on
    </p>
    @endif
</div>
