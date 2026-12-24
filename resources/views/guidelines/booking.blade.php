@include('guidelines.steps', [
    'title' => 'Booking guide',
    'intro' => 'Six steps from searching a sailing to holding your e-ticket. Try each one here before you book.',
    'kind' => 'booking',
    // [stop on the route line, heading, text, mock in guidelines/mocks]
    'steps' => [
        ['Search', 'Search your trip', 'Choose one way or round trip, your ports, the travel date and how many passengers are going. Then search.', 'search'],
        ['Sailing', 'Choose a sailing', 'The sailings for your date are listed with their classes and fares. Pick the one you want and it is added to your trip. If a sailing is already full, you are told before you continue.', 'sailing'],
        ['Details', 'Add contact and passenger details', 'Name a contact person and fill in every passenger. Check the contact email twice: your booking reference and trip updates are sent to it.', 'passengers'],
        ['Payment', 'Review and choose how to pay', 'Pay online with GCash, Maya, GrabPay or a card. Each method adds its own service charge, shown before you pay. Or choose over the counter and pay at the port ticket office with no service charge.', 'pay'],
        ['Seats', 'Choose your seats', 'Once the booking is paid, pick a seat for every passenger in the class you booked. If you pay over the counter, open Manage booking after paying to choose them.', 'seats'],
        ['E-ticket', 'Get your e-ticket', 'With seats chosen, your e-ticket is ready to download and show at boarding. Keep the reference number from your confirmation email: with the contact email, it opens Manage booking.', 'ticket'],
    ],
    'cta' => ['Search trips', route('booking.search.show')],
])
