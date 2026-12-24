{{-- Contact person fields. $field, $fieldLabel, $fieldInput, $fieldError and $fieldTick come from booking/passenger.blade.php --}}
@php
    // [name, label, type, wide, attributes, message when empty, message when malformed]
    $contactFields = [
        ['contact-person', 'Contact person', 'text', false, 'autocomplete="name" autocapitalize="words" maxlength="255" placeholder="Full name"', 'Tell us who to contact about this trip.', ''],
        ['phone', 'Mobile number', 'tel', false, 'autocomplete="tel" inputmode="numeric" pattern="09[0-9]{9}" maxlength="11" title="11 digits starting with 09" placeholder="09561234567"', 'Enter a mobile number we can text.', 'Use 11 digits starting with 09, like 09561234567.'],
        ['email', 'Email address', 'email', false, 'autocomplete="email" placeholder="name@email.com"', 'Enter the email address for your e-ticket.', 'That does not look like an email address.'],
        ['confirm-email', 'Confirm email address', 'email', false, 'autocomplete="email" placeholder="name@email.com"', 'Type the email address once more.', 'That does not look like an email address.'],
        ['address', 'Address', 'text', true, 'autocomplete="street-address" autocapitalize="words" maxlength="255" placeholder="Sta. Catalina, Zamboanga City"', 'Enter your address.', ''],
    ];
    // Coming back from the payment step: what was entered for this booking is shown again
    $saved = session('contactPerson', []);
    $saved = ['contact-person' => $saved['name'] ?? '', 'confirm-email' => $saved['email'] ?? ''] + $saved;
@endphp
<div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
    @foreach ($contactFields as [$name, $label, $type, $wide, $attributes, $whenEmpty, $whenMalformed])
        <div data-field @error($name) data-invalid @enderror class="group/field {{ $wide ? 'sm:col-span-2' : '' }}">
            <label class="{{ $field }}">
                <span class="{{ $fieldLabel }}">{{ $label }} <span class="text-error" aria-hidden="true">*</span></span>
                <input type="{{ $type }}" name="{{ $name }}" value="{{ old($name, $saved[$name] ?? '') }}" required {!! $attributes !!}
                    data-required="{{ $whenEmpty }}" data-format="{{ $whenMalformed }}" aria-describedby="{{ $name }}-error"
                    class="{{ $fieldInput }} {{ $type === 'text' ? 'capitalize' : '' }}">
                {!! $fieldTick !!}
            </label>
            <p id="{{ $name }}-error" data-error class="{{ $fieldError }}">@error($name){{ $message }}@enderror</p>
        </div>
    @endforeach
</div>
