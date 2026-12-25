<?php

/** What both ticket PDFs say: the colourful one customers download and the compact one the counter prints. */

// Only a paid booking on a sailing that runs may look like a ticket or carry the boarding barcode
$sailingOff = in_array($schedule->schedule_status, ['Canceled', 'Cancelled']);
$valid = $booking->status === 'Paid' && ! $sailingOff;
$pending = $booking->status === 'Pending' && ! $sailingOff;

$heldUntil = $booking->heldUntil();
$held = $pending && $heldUntil->isFuture();
$payAtPort = $held && $payment->payment_method === 'Otc';
$deadline = $heldUntil->format('g:i A, D, j M Y');
$amount = 'PHP ' . number_format($payment->payment_amount, 2);

[$title, $notice] = match (true) {
    $valid => ['Boarding pass', null],
    $sailingOff => ['Sailing cancelled, not a ticket', 'This sailing will not run, so nobody can board with this page. Ask at the port ticket counter about your booking.'],
    $payAtPort => ['Booking details, not a ticket', "Pay $amount at the port ticket counter by $deadline. After that the places go back on sale."],
    $held => ['Booking details, not a ticket', "Finish paying $amount online by $deadline. After that the places go back on sale."],
    $pending => ['Booking details, not a ticket', "This booking was not paid by $deadline, so its places are no longer held. Book again, or ask at the port ticket counter."],
    default => ['Cancelled booking, not a ticket', 'This booking was cancelled. Nobody can board with this page.'],
};

$name = fn ($passenger) => implode(' ', array_filter([
    $passenger->first_name,
    $passenger->middle_name ? mb_substr($passenger->middle_name, 0, 1) . '.' : null,
    $passenger->last_name,
]));

// The payment covers every leg of the trip, so its breakdown shows the cargo of all of them
$cargoTotal = $payment->bookings->sum(fn ($leg) => $leg->cargoLines()->sum('total'));
$lines = array_filter([
    'Departure fares' => $payment->depart_total,
    'Return fares' => $payment->return_total,
    'Vehicles and cargo' => $cargoTotal,
    ...array_map(fn ($saved) => -$saved, $payment->discountLines()),
    'Service charge' => $payment->service_total,
], fn ($value) => $value != 0);

$paidBy = ['Otc' => 'ticket counter', 'Paymaya' => 'Maya', 'Grab_pay' => 'GrabPay', 'Gcash' => 'GCash'][$payment->payment_method] ?? $payment->payment_method;
$footer = "$title, $booking->reference_number. Made on " . now('Asia/Manila')->format('j M Y, g:i A') . '.' . ($valid ? ' The gate checks the booking again when you board.' : '');
