<?php

namespace App\Http\Controllers;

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
        return view('booking.demo-gateway', ['checkout' => PaymentGateway::retrieve($checkout) ?? abort(404)]);
    }

    public function pay(Request $request, string $checkout)
    {
        $session = PaymentGateway::retrieve($checkout) ?? abort(404);

        if ($session->status !== 'paid') {
            $session->status = 'paid';
            $session->payment_id = 'pay_' . Str::random(24);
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
