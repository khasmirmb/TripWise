{{-- The contact lines customers see. An empty field leaves no gap --}}
<p class="mb-3 font-display text-xl font-bold">What customers see</p>
<div class="rounded-3xl border-2 border-base-content bg-base-100 p-6">
    <p class="font-display text-2xl font-extrabold tracking-tight">{{ config('app.name', 'TripWise') }}</p>
    <dl class="mt-4 space-y-4">
        @foreach (['contact_phone' => 'Call', 'contact_email' => 'Email', 'contact_address' => 'Visit', 'office_hours' => 'Open'] as $key => $label)
            @continue(! isset($fields[$key]))
            <div x-show="f.{{ $key }}.trim()">
                <dt class="text-sm font-semibold text-base-content/60">{{ $label }}</dt>
                <dd class="break-words text-lg font-semibold" x-text="f.{{ $key }}"></dd>
            </div>
        @endforeach
    </dl>
    <p class="text-base-content/70" x-show="! Object.values(f).some(text => text.trim())">Nothing filled in, so customers can only use the message form on the contact page.</p>
</div>
