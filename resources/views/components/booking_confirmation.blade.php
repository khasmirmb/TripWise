{{-- Sent for each trip of a booking: by the gateway or the counter when paid, or at once when it is to be paid at the port --}}
@php
    $paid = $booking->status === 'Paid';
    $payment = $booking->payment;
    $both = $payment->bookings()->count() > 1;
    $trip = ($return ?? false) ? 'return trip' : 'trip';
    $amount = 'PHP ' . number_format($payment->payment_amount, 2);
    $cell = 'padding: 8px 12px 8px 0; border-bottom: 1px solid #e2e1dc; vertical-align: top;';

    $facts = [
        'Reference number' => $booking->reference_number,
        'Be at the port by' => $booking->schedule->stepTime('arrive'),
        'Boarding' => $booking->schedule->stepTime('boarding') . ' to ' . $booking->schedule->stepTime('closes'),
        'Vessel' => $booking->schedule->ferries->name,
        'Trip number' => $booking->schedule->schedule_number,
        'Passengers' => $booking->passengers->map(fn ($passenger) => "$passenger->first_name $passenger->last_name, $passenger->accommodation")->implode("\n"),
        ($paid ? 'Paid' : 'To pay') . ($both ? ' for both trips' : '') => $amount,
    ];
@endphp
<x-mail-layout
    :title="$paid ? 'Your ' . $trip . ' is booked' : 'Pay to keep your ' . $trip"
    :schedule="$booking->schedule"
    :button="$paid ? 'Download your ticket' : 'Open your booking'"
    :url="$paid ? route('generate.pdf', ['booking' => $booking->id, 'reference' => $booking->reference_number]) : route('booking.manage.show')">
    <p style="margin: 0;">Hello {{ $booking->contactPerson->name }},</p>
    @if ($paid)
    <p style="margin: 8px 0 0;">Your payment is recorded. Show the barcode on your ticket at the gate, on your phone or on paper.</p>
    @else
    <p style="margin: 12px 0 0; padding: 12px 14px; border: 2px solid #17181b;"><strong>Not paid yet. This is not a ticket.</strong><br>
        Pay {{ $amount }} at the port ticket counter by <strong>{{ $booking->heldUntil()->format('g:i A, D, j M Y') }}</strong>. After that the places go back on sale.</p>
    @endif

    <x-slot:facts>
        <table width="100%" cellpadding="0" cellspacing="0">
            @foreach ($facts as $label => $value)
            <tr>
                <td width="40%" style="{{ $cell }} color: #55565a;">{{ $label }}</td>
                <td style="{{ $cell }} font-weight: bold;">{!! nl2br(e($value)) !!}</td>
            </tr>
            @endforeach
            @foreach ($booking->cargoLines() as $line)
            <tr>
                <td width="40%" style="{{ $cell }} color: #55565a;">{{ $line->category === 'vehicle' ? 'Vehicle' : 'Cargo' }}</td>
                <td style="{{ $cell }}"><strong>{{ $line->quantity }} &times; {{ $line->name }}</strong>{{ $line->details ? ", $line->details" : '' }}<br>PHP {{ number_format($line->total, 2) }}</td>
            </tr>
            @endforeach
        </table>
    </x-slot:facts>

    <x-slot:after>
        <p style="margin: 0;">
            @if ($paid)
            To choose seats or change your sailing, open <a href="{{ route('booking.manage.show') }}" style="color: #0f766e;">My booking</a> with your reference number and this email address.
            @else
            Open your booking with your reference number and this email address.
            @endif
            Bring a valid ID to the port.
        </p>
    </x-slot:after>
</x-mail-layout>
