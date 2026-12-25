{{-- Sent when staff approve, refuse or change one passenger's discount (App\Mail\DiscountDecided) --}}
@php
    $who = "{$check->first_name} {$check->last_name}";
    $fare = \App\Models\Passenger::FARE_TYPES[$check->type]['label'];
    $amount = 'PHP ' . number_format($check->amount, 2);
@endphp
<x-mail-layout
    :title="$approved ? 'The discount is approved' : 'The regular fare applies'"
    :schedule="$booking->schedule"
    button="Open your booking"
    :url="route('booking.manage.show')">
    <p style="margin: 0;">Hello {{ $booking->contactPerson->name }},</p>
    @if ($approved)
    <p style="margin: 8px 0 0;">{{ $who }} now has the {{ $fare }} discount: <strong>{{ $amount }}</strong> off.
        {{ $refund ? 'You already paid, so we owe you this amount. Our office will send it back.' : 'The total of your booking is lower by this amount.' }}</p>
    <p style="margin: 8px 0 0;">Bring the ID to the port. It is checked again at the gate.</p>
    @else
    <p style="margin: 8px 0 0;">{{ $who }} travels at the regular fare, not the {{ $fare }} fare.</p>
    <p style="margin: 8px 0 0;">Reason: {{ $check->reason }}</p>
    @endif

    <x-slot:facts>
        <p style="margin: 0;">Reference number <strong>{{ $booking->reference_number }}</strong></p>
    </x-slot:facts>
</x-mail-layout>
