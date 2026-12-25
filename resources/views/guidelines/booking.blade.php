@php
    use App\Models\Booking;
    use App\Models\CargoRate;
    use App\Models\Passenger;
    use App\Models\Setting;
    use App\Services\PaymentGateway;

    // The text follows Settings: it only promises what a customer can really do today
    $cargo = CargoRate::ready() && CargoRate::where('is_active', true)->exists();
    $online = collect(['gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'a card'])->only(PaymentGateway::methods())->join(', ', ' or ');
    $counter = 'at the port ticket office with no service charge, within ' . Booking::inWords(Booking::counterHoldMinutes()) . ' and before the ferry leaves. After that an unpaid booking gives its places back.';
    $paying = implode(' ', array_filter([
        $online ? "Pay online with $online. The service charge is shown before you pay, and your places are held for " . Booking::inWords(Booking::holdMinutes()) . ' while you do.' : '',
        PaymentGateway::counterOn() ? ($online ? 'Or pay ' : 'Pay ') . $counter : '',
    ]));
    $discounted = collect(Passenger::discounts())->filter()->keys()->map(fn ($type) => Passenger::FARE_TYPES[$type]['label'])->join(', ', ' or ');
@endphp
@include('guidelines.steps', [
    'title' => 'Booking guide',
    'intro' => 'Six steps from searching a sailing to holding your e-ticket. Try each one here before you book.',
    'kind' => 'booking',
    // [stop on the route line, heading, text, mock in guidelines/mocks]
    'steps' => [
        ['Search', 'Search your trip', 'Choose one way or round trip, open the From and To lists to pick your ports, then pick a day and how many passengers are going.' . ($cargo ? ' Bringing a vehicle or cargo? Add it on the same form.' : ''), 'search'],
        ['Sailing', 'Choose a sailing', 'The sailings for your date are listed with their classes and fares. Pick the one you want and it is added to your trip. If a sailing is already full, you are told before you continue.', 'sailing'],
        ['Details', 'Add contact and passenger details', 'Name a contact person and fill in every passenger. Check the contact email twice: your booking reference and trip updates are sent to it.' . ($discounted ? " Is someone travelling as $discounted? The discount comes off that person's own fare, and their companions pay the regular one." : ''), 'passengers'],
        ['Payment', 'Review and choose how to pay', $paying, 'pay'],
        ['Seats', 'Choose your seats', 'Once the booking is paid, pick a seat for every passenger in the class you booked. If you pay over the counter, open My booking after paying to choose them.', 'seats'],
        ['E-ticket', 'Get your e-ticket', 'With seats chosen, your e-ticket is ready to download and show at boarding. Keep the reference number from your confirmation email: with the contact email, it opens My booking. Be at the port ' . Booking::inWords(Setting::get('arrive_minutes')) . ' before departure. Boarding starts ' . Booking::inWords(Setting::get('boarding_opens_minutes')) . ' before.', 'ticket'],
    ],
    'cta' => ['Search trips', route('booking.search.show')],
])
