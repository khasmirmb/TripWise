<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Payment;
use App\Models\Schedules;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function pendingBooking(): Booking
    {
        $payment = Payment::create([
            'payment_amount' => 307.5, 'depart_total' => 300, 'return_total' => 0, 'discount_total' => 0,
            'service_total' => 7.5, 'payment_method' => 'Gcash', 'payment_status' => 'Pending',
        ]);
        $contact = ContactPerson::create([
            'name' => 'Test Buyer', 'phone' => '09123456789', 'email' => 'buyer@example.com', 'address' => 'Zamboanga',
        ]);

        return Booking::create([
            'schedule_id' => Schedules::factory()->create()->id,
            'contact_person_id' => $contact->id,
            'payment_id' => $payment->id,
            'trip_type' => 'One Way',
            'status' => 'Pending',
            'reference_number' => Booking::newReference(),
        ]);
    }

    private function paidEvent(Booking $booking): string
    {
        return json_encode(['type' => 'checkout.paid', 'data' => [
            'id' => 'cs_test', 'status' => 'paid', 'amount' => 307.5, 'method' => 'gcash',
            'metadata' => ['type' => 'booking', 'payment_id' => $booking->payment_id],
            'payment_id' => 'pay_test', 'paid_at' => time(),
        ]]);
    }

    private function deliver(string $payload, string $signature)
    {
        return $this->call('POST', '/webhook/payment', [], [], [], [
            'HTTP_X_GATEWAY_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    public function test_signed_webhook_marks_the_booking_paid_with_no_browser_session(): void
    {
        $booking = $this->pendingBooking();
        $payload = $this->paidEvent($booking);

        $this->deliver($payload, PaymentGateway::sign($payload))->assertOk();
        // Gateways retry: a second delivery must change nothing.
        $this->deliver($payload, PaymentGateway::sign($payload))->assertOk();

        $this->assertSame('Paid', $booking->fresh()->status);
        $this->assertSame('Paid', $booking->payment->fresh()->payment_status);
        $this->assertSame('pay_test', $booking->payment->fresh()->paymongo_id);
        $this->assertSame(1, Payment::count());
    }

    public function test_webhook_with_a_bad_or_stale_signature_is_rejected(): void
    {
        $booking = $this->pendingBooking();
        $payload = $this->paidEvent($booking);

        $this->deliver($payload, 't=' . time() . ',v1=forged')->assertStatus(401);
        $this->deliver($payload, PaymentGateway::sign($payload, time() - 3600))->assertStatus(401);
        $this->deliver($payload . ' ', PaymentGateway::sign($payload))->assertStatus(401); // body tampered after signing

        $this->assertSame('Pending', $booking->fresh()->status);
    }

    public function test_paying_on_the_demo_gateway_saves_the_payment_even_if_the_customer_never_returns(): void
    {
        $booking = $this->pendingBooking();
        $checkout = PaymentGateway::checkout(307.5, 'gcash', ['type' => 'booking', 'payment_id' => $booking->payment_id], '/booking/success', '/booking/payment');

        $this->post("/pay/{$checkout->id}", ['stay' => 1])->assertRedirect();

        $this->assertSame('Paid', $booking->fresh()->status);
        $this->assertSame('Gcash', $booking->payment->fresh()->payment_method);
        $this->assertNotNull($booking->payment->fresh()->payment_date);
    }
}
