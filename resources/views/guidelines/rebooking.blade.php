@include('guidelines.steps', [
    'title' => 'Rebooking guide',
    'intro' => 'Move a paid booking to another sailing of the same vessel on the same route. A rebooking fee applies.',
    'kind' => 'rebooking',
    // [stop on the route line, heading, text, mock in guidelines/mocks]
    'steps' => [
        ['Find', 'Find your booking', 'Open My booking and enter your booking reference with the contact email used for the booking.', 'find'],
        ['Check', 'Check that it can be rebooked', 'Only a paid booking can be rebooked, and only before the ferry leaves. Once the trip has departed, or a passenger has boarded, it can no longer be moved.', 'review'],
        ['New sailing', 'Choose a new sailing', 'Pick another sailing of the same vessel on the same route. Your passengers, class and any vehicles or cargo move with you, so the new sailing needs room for all of them.', 'resail'],
        ['Fee', 'Pay the rebooking fee', 'Review the new trip and the fee, then choose a payment method. Each method adds its own service charge, shown before you pay. Your booking does not change until the payment is confirmed.', 'pay'],
        ['Seats', 'Choose seats on the new sailing', 'Your old seats are released with the old sailing. After the payment is confirmed, choose seats again on the new one.', 'seats'],
        ['New ticket', 'Download the new e-ticket', 'The rebooked trip gets a new reference number, emailed to the contact address. Use the new one the next time you manage this booking.', 'ticket'],
    ],
    'cta' => ['Find my booking', route('booking.manage.show')],
])
