<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Stands in for a payment provider's hosted checkout page (see PaymentGateway).
 * Delete this controller, its two routes and booking/demo-gateway.blade.php
 * once a real provider is wired in.
 */
class DemoGatewayController extends Controller
{
    public function show(string $checkout)
    {
        $session = PaymentGateway::retrieve($checkout) ?? abort(404);

        // A new booking holds its places while it is unpaid; a rebooking has places already
        $held = $session->status !== 'paid' && $session->metadata->type === 'booking'
            ? Booking::with('payment', 'schedule')->where('payment_id', $session->metadata->payment_id)->where('status', 'Pending')->get()->map->heldUntil()->min()
            : null;

        return view('booking.demo-gateway', ['checkout' => $session, 'held' => $held]);
    }

    public function pay(Request $request, string $checkout)
    {
        if (! $session = PaymentGateway::retrieve($checkout)) {
            return redirect()->route('booking.payment.show')
                ->withErrors(['payment_method' => 'That checkout has expired or was cancelled. Nothing was charged.']);
        }

        if ($session->status !== 'paid') {
            $session->status = 'paid';
            // One id per checkout, so two clicks that land together are still one payment
            $session->payment_id = 'pay_' . Str::after($session->id, 'cs_');
            $session->paid_at = time();
            Cache::put("checkout:{$session->id}", $session, now()->addDay());
        }

        // Deliver the webhook as a provider would: a signed JSON body the app has to verify.
        // Handed to the handler in-process because `artisan serve` is single-threaded and
        // an HTTP call to ourselves would hang.
        $payload = json_encode(['type' => 'checkout.paid', 'data' => $session]);

        app(PaymentMethod::class)->handleWebhook(Request::create(route('booking.webhook'), 'POST', [], [], [], [
            'HTTP_X_GATEWAY_SIGNATURE' => PaymentGateway::sign($payload),
            'CONTENT_TYPE' => 'application/json',
        ], $payload));

        // "Pay and close the tab": the customer never returns, yet the booking is already saved.
        return $request->has('stay')
            ? back()->with('status', 'Paid. The webhook was delivered, so the booking is saved even though you never returned to the site.')
            : redirect()->away($session->success_url);
    }
}
