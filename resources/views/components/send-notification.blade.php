{{-- Sent about three hours before departure (app:notify-users) --}}
<x-mail-layout
    title="Your ferry leaves at {{ $schedule->departsAt()->format('g:i A') }}"
    :schedule="$schedule"
    button="Open your booking"
    :url="route('booking.manage.show')">
    <p style="margin: 0;">Hello {{ $contactPerson->name }},</p>
    <p style="margin: 8px 0 0;">Be at {{ $schedule->departure_port }} by <strong>{{ $schedule->stepTime('arrive') }}</strong>. Boarding is from {{ $schedule->stepTime('boarding') }} to {{ $schedule->stepTime('closes') }}. Bring your ticket and a valid ID, and the discount ID if you have a student, senior citizen or PWD fare.</p>

    <x-slot:facts>
        <p style="margin: 0;"><strong>{{ $schedule->ferries->name }}</strong>, trip {{ $schedule->schedule_number }}</p>
    </x-slot:facts>

    <x-slot:after>
        <p style="margin: 0;">Your ticket is in your booking confirmation email. You can also open your booking with your reference number and this email address.</p>
    </x-slot:after>
</x-mail-layout>
