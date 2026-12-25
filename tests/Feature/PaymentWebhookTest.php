<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmation;
use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Ferries $ferry;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();

        $this->ferry = Ferries::factory()->create(['vehicle_capacity' => 1]);
        Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Economy', 'price' => 300, 'seats' => 1]);
    }

    private function sailing(): Schedules
    {
        return Schedules::factory()->create([
            'ferry_id' => $this->ferry->id, 'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Isabela Port',
            'schedule_status' => 'In Progress',
        ]);
    }

    /** One Economy passenger; the ferry has one Economy seat and room for one vehicle. */
    private function pendingBooking(?Schedules $sailing = null, string $status = 'Pending'): Booking
    {
        $payment = Payment::create([
            'payment_amount' => 307.5, 'depart_total' => 300, 'return_total' => 0, 'discount_total' => 0,
            'service_total' => 7.5, 'payment_method' => 'Gcash', 'payment_status' => $status,
        ]);
        $contact = ContactPerson::create([
            'name' => 'Test Buyer', 'phone' => '09123456789', 'email' => 'buyer@example.com', 'address' => 'Zamboanga',
        ]);

        $booking = Booking::create([
            'schedule_id' => ($sailing ?? $this->sailing())->id,
            'contact_person_id' => $contact->id,
            'payment_id' => $payment->id,
            'trip_type' => 'One Way',
            'status' => $status,
            'reference_number' => Booking::newReference(),
        ]);
        $booking->passengers()->create([
            'first_name' => 'Ana', 'middle_name' => '', 'last_name' => 'Cruz', 'gender' => 'Female',
            'birthdate' => '1990-01-01', 'accommodation' => 'Economy', 'discount_type' => 'Regular',
        ]);

        return $booking;
    }

    private function checkout(Booking $booking): object
    {
        return PaymentGateway::checkout(307.5, 'gcash', ['type' => 'booking', 'payment_id' => $booking->payment_id], route('booking.success'), route('booking.payment.show'));
    }

    private function rebookCheckout(Booking $booking, Schedules $to): object
    {
        return PaymentGateway::checkout(102.5, 'gcash', [
            'type' => 'rebook', 'payment_id' => $booking->payment_id, 'booking_id' => $booking->id, 'schedule_id' => $to->id,
        ], route('booking.rebook.success'), route('booking.manage.show'));
    }

    /** The event body a gateway sends once this checkout is paid. */
    private function paidEvent(object $checkout, string $paymentId = 'pay_test', array $change = []): string
    {
        return json_encode(['type' => 'checkout.paid', 'data' => $change + ['status' => 'paid', 'payment_id' => $paymentId, 'paid_at' => time()] + (array) $checkout]);
    }

    private function deliver(string $payload, ?string $signature = null)
    {
        return $this->call('POST', '/webhook/payment', [], [], [], [
            'HTTP_X_GATEWAY_SIGNATURE' => $signature ?? PaymentGateway::sign($payload),
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    /** The money is on the booking's own payment row, marked to be returned, and the messages say why. */
    private function assertRefundDueOn(Booking $booking, string $why): void
    {
        $payment = $booking->payment->fresh();

        $this->assertSame('Canceled', $booking->fresh()->status);
        $this->assertSame(Payment::REFUND_DUE, $payment->payment_status);
        $this->assertSame('pay_test', $payment->paymongo_id);
        $this->assertNotNull($payment->payment_date);
        $this->assertEquals(307.5, $payment->payment_amount);
        $this->assertReason($why, 'PHP 307.50', $booking);
        Mail::assertNothingSent();
    }

    private function assertReason(string $why, string $amount, Booking $booking): void
    {
        $message = Message::sole();

        $this->assertSame("Refund due: $amount", $message->subject);
        $this->assertStringContainsString($why, $message->message);
        $this->assertStringContainsString($booking->reference_number, $message->message);
        $this->assertSame('buyer@example.com', $message->email);
        $this->assertFalse($message->read);
    }

    /** Money beside a booking that keeps its own payment: a separate row for exactly that amount. */
    private function assertSeparateRefund(float $amount, string $gatewayId): void
    {
        $refund = Payment::where('payment_status', Payment::REFUND_DUE)->sole();

        $this->assertEquals($amount, $refund->payment_amount);
        $this->assertSame($gatewayId, $refund->paymongo_id);
        $this->assertSame(0, $refund->bookings()->count());
    }

    public function test_signed_webhook_marks_the_booking_paid_with_no_browser_session(): void
    {
        $booking = $this->pendingBooking();
        $payload = $this->paidEvent($this->checkout($booking));

        $this->deliver($payload)->assertOk();
        // Gateways retry: a second delivery must change nothing.
        $this->deliver($payload)->assertOk();

        $this->assertSame('Paid', $booking->fresh()->status);
        $this->assertSame('Paid', $booking->payment->fresh()->payment_status);
        $this->assertSame('pay_test', $booking->payment->fresh()->paymongo_id);
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, DB::table('payment_events')->count());
        Mail::assertSent(BookingConfirmation::class, 1);
    }

    public function test_webhook_with_a_bad_or_stale_signature_is_rejected(): void
    {
        $booking = $this->pendingBooking();
        $payload = $this->paidEvent($this->checkout($booking));

        $this->deliver($payload, 't=' . time() . ',v1=forged')->assertStatus(401);
        $this->deliver($payload, '')->assertStatus(401);
        $this->deliver($payload, PaymentGateway::sign($payload, time() - 3600))->assertStatus(401);
        $this->deliver($payload, PaymentGateway::sign($payload, time() + 3600))->assertStatus(401);
        $this->deliver($payload . ' ', PaymentGateway::sign($payload))->assertStatus(401); // body tampered after signing

        // An old signature with a new time on it
        $this->deliver($payload, preg_replace('/t=\d+/', 't=' . time(), PaymentGateway::sign($payload, time() - 3600)))->assertStatus(401);

        $this->assertSame('Pending', $booking->fresh()->status);
    }

    public function test_the_app_key_signs_webhooks_on_a_developers_machine_only(): void
    {
        $secretIn = function (string $env) {
            $before = [$_ENV['APP_ENV'] ?? null, $_SERVER['APP_ENV'] ?? null];
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $env;

            try {
                return (require config_path('services.php'))['payment']['webhook_secret'];
            } finally {
                [$_ENV['APP_ENV'], $_SERVER['APP_ENV']] = $before;
            }
        };

        if (env('PAYMENT_WEBHOOK_SECRET')) {
            $this->markTestSkipped('PAYMENT_WEBHOOK_SECRET is set on this machine, so there is no fallback to check.');
        }

        $this->assertSame(env('APP_KEY'), $secretIn('local'));
        $this->assertNull($secretIn('production'));
        $this->assertNull($secretIn('staging'));
    }

    public function test_without_a_secret_nothing_is_accepted_and_no_checkout_opens(): void
    {
        $booking = $this->pendingBooking();
        $payload = $this->paidEvent($this->checkout($booking));
        config(['services.payment.webhook_secret' => null]);

        $this->deliver($payload)->assertStatus(401);
        $this->assertSame('Pending', $booking->fresh()->status);

        $this->expectException(\RuntimeException::class);
        $this->checkout($booking);
    }

    public function test_replaying_any_earlier_event_after_rebookings_changes_nothing(): void
    {
        $booking = $this->pendingBooking();
        $first = $this->paidEvent($this->checkout($booking), 'pay_first');
        $this->deliver($first)->assertOk();

        [$second, $third] = [$this->sailing(), $this->sailing()];
        $toSecond = $this->paidEvent($this->rebookCheckout($booking, $second), 'pay_second');
        $this->deliver($toSecond)->assertOk();
        $this->assertSame($second->id, $booking->fresh()->schedule_id);

        $toThird = $this->paidEvent($this->rebookCheckout($booking, $third), 'pay_third');
        $this->deliver($toThird)->assertOk();

        $before = [$booking->fresh()->getAttributes(), $booking->payment->fresh()->getAttributes()];
        $this->assertSame($third->id, $before[0]['schedule_id']);
        $this->assertEquals(307.5 + 2 * 102.5, $before[1]['payment_amount']);

        foreach ([$first, $toSecond, $toThird] as $replay) {
            $this->deliver($replay)->assertOk();
        }

        $this->assertSame($before, [$booking->fresh()->getAttributes(), $booking->payment->fresh()->getAttributes()]);
        $this->assertSame(1, Payment::count());
        $this->assertSame(0, Message::count());
        $this->assertSame(['pay_first', 'pay_second', 'pay_third'], DB::table('payment_events')->orderBy('id')->pluck('gateway_payment_id')->all());
        Mail::assertSent(BookingConfirmation::class, 3);
    }

    public function test_payments_still_settle_before_the_events_table_is_migrated(): void
    {
        Schema::drop('payment_events');

        $booking = $this->pendingBooking();
        $payload = $this->paidEvent($this->checkout($booking));
        $this->deliver($payload)->assertOk();
        $this->deliver($payload)->assertOk();
        $this->assertSame('Paid', $booking->fresh()->status);

        $to = $this->sailing();
        $this->deliver($this->paidEvent($this->rebookCheckout($booking, $to), 'pay_rebook'))->assertOk();
        $this->assertSame($to->id, $booking->fresh()->schedule_id);

        // The original event again: cannot be told from a double payment yet, so it must not raise a false refund
        $this->deliver($payload)->assertOk();
        $this->assertSame('pay_rebook', $booking->payment->fresh()->paymongo_id);
        $this->assertSame(1, Payment::count());
        $this->assertSame(0, Message::count());
    }

    public function test_a_wrong_amount_or_currency_does_not_pay_the_booking(): void
    {
        $booking = $this->pendingBooking();
        $checkout = $this->checkout($booking);

        $this->deliver($this->paidEvent($checkout, 'pay_short', ['amount' => 1]))->assertOk();
        $this->assertSame('Pending', $booking->fresh()->status);
        $this->assertSame('Pending', $booking->payment->fresh()->payment_status);
        $this->assertSeparateRefund(1, 'pay_short');
        $this->assertReason('The amount or currency is not what was owed (₱ 307.50)', 'PHP 1.00', $booking);

        // The ledger is in pesos, so 307.50 dollars must not show there as 307.50 pesos
        $this->deliver($this->paidEvent($checkout, 'pay_usd', ['currency' => 'USD']))->assertOk();
        $this->assertSame('Pending', $booking->fresh()->status);
        $this->assertEquals(0, Payment::where('paymongo_id', 'pay_usd')->sole()->payment_amount);
        $this->assertSame('Refund due: USD 307.50', Message::latest('id')->first()->subject);

        // The right amount still pays it
        $this->deliver($this->paidEvent($checkout))->assertOk();
        $this->assertSame('Paid', $booking->fresh()->status);
    }

    public function test_an_event_of_another_checkout_does_not_pay_the_booking(): void
    {
        $mine = $this->pendingBooking();
        $theirs = $this->pendingBooking();
        $checkout = $this->checkout($mine);

        // A checkout opened for one booking, pointed at another
        $this->deliver($this->paidEvent($checkout, 'pay_moved', ['metadata' => ['type' => 'booking', 'payment_id' => $theirs->payment_id]]))->assertOk();
        // A checkout we never opened
        $this->deliver($this->paidEvent($checkout, 'pay_unknown', ['id' => 'cs_unknown']))->assertOk();

        $this->assertSame(['Pending', 'Pending'], Booking::orderBy('id')->pluck('status')->all());
        $this->assertSame(['pay_moved', 'pay_unknown'], Payment::where('payment_status', Payment::REFUND_DUE)->orderBy('id')->pluck('paymongo_id')->all());
        $this->assertStringContainsString('did not come from a checkout we opened', Message::first()->message);
    }

    public function test_money_for_a_booking_that_no_longer_exists_is_still_recorded(): void
    {
        $booking = $this->pendingBooking();
        $payload = $this->paidEvent($this->checkout($booking));

        // What a new attempt does to the unpaid one it replaces (PaymentController::paymentProcess)
        $payment = $booking->payment;
        $booking->passengers()->delete();
        $booking->delete();
        $payment->delete();

        $this->deliver($payload)->assertOk();
        $this->deliver($payload)->assertOk();

        $this->assertSeparateRefund(307.5, 'pay_test');
        $this->assertStringContainsString('There is no booking for this payment.', Message::sole()->message);
    }

    public function test_a_second_payment_for_a_paid_booking_is_owed_back(): void
    {
        $booking = $this->pendingBooking();
        $this->deliver($this->paidEvent($this->checkout($booking)))->assertOk();
        $this->deliver($this->paidEvent($this->checkout($booking), 'pay_again'))->assertOk();

        $this->assertSame('Paid', $booking->fresh()->status);
        $this->assertSame('Paid', $booking->payment->fresh()->payment_status);
        $this->assertSame('pay_test', $booking->payment->fresh()->paymongo_id);
        $this->assertSeparateRefund(307.5, 'pay_again');
        $this->assertReason('This booking had already been paid for.', 'PHP 307.50', $booking);
        // The ledger ties the extra money to the booking's payment
        $this->assertSame($booking->payment_id, DB::table('payment_events')->where('gateway_payment_id', 'pay_again')->value('payment_id'));
        $this->assertSame('This booking had already been paid for.', DB::table('payment_events')->where('gateway_payment_id', 'pay_again')->value('problem'));
        $this->assertNull(DB::table('payment_events')->where('gateway_payment_id', 'pay_test')->value('problem'));
    }

    public function test_money_for_a_cancelled_booking_is_owed_back(): void
    {
        $booking = $this->pendingBooking();
        $payload = $this->paidEvent($this->checkout($booking));
        $booking->update(['status' => 'Canceled']);
        $booking->payment->update(['payment_status' => 'Canceled']);

        $this->deliver($payload)->assertOk();
        $this->deliver($payload)->assertOk(); // told once, not twice

        $this->assertRefundDueOn($booking, 'The booking was cancelled, or its time to pay had run out');
    }

    public function test_money_for_a_cancelled_or_departed_sailing_is_owed_back(): void
    {
        $booking = $this->pendingBooking();
        $payload = $this->paidEvent($this->checkout($booking));
        $booking->schedule->update(['departure_date' => now()->subDay()->toDateString()]);

        $this->deliver($payload)->assertOk();

        $this->assertRefundDueOn($booking, 'has left or was cancelled');
    }

    public function test_late_money_is_honoured_while_there_is_room_and_owed_back_when_there_is_none(): void
    {
        $sailing = $this->sailing();
        $lapsed = $this->pendingBooking($sailing);
        $payload = $this->paidEvent($this->checkout($lapsed));
        Booking::whereKey($lapsed->id)->update(['created_at' => now()->subHours(2)]);

        $other = $this->pendingBooking($sailing, 'Paid'); // took the only seat in the meantime
        $this->deliver($payload)->assertOk();
        $this->assertRefundDueOn($lapsed, 'no longer has 1 Economy seat(s) free');
        $this->assertSame('Paid', $other->fresh()->status);

        $late = $this->pendingBooking();
        $payload = $this->paidEvent($this->checkout($late), 'pay_late');
        Booking::whereKey($late->id)->update(['created_at' => now()->subHours(2)]);
        $this->deliver($payload)->assertOk();
        $this->assertSame('Paid', $late->fresh()->status);
    }

    public function test_money_for_a_full_vehicle_deck_is_owed_back(): void
    {
        Fares::query()->update(['seats' => 40]);
        $rate = CargoRate::create(['name' => 'Car / sedan', 'category' => 'vehicle', 'price' => 1500]);
        $withCar = function (Schedules $sailing, string $status = 'Pending') use ($rate) {
            $booking = $this->pendingBooking($sailing, $status);
            $booking->cargo()->create(['cargo_rate_id' => $rate->id, 'name' => $rate->name, 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => 1]);

            return $booking;
        };

        // Its own car does not count against it
        $fits = $withCar($this->sailing());
        $this->deliver($this->paidEvent($this->checkout($fits), 'pay_fits'))->assertOk();
        $this->assertSame('Paid', $fits->fresh()->status);
        Mail::fake();

        $sailing = $this->sailing();
        $lapsed = $withCar($sailing);
        Booking::whereKey($lapsed->id)->update(['created_at' => now()->subHours(2)]);
        $withCar($sailing, 'Paid');

        $this->deliver($this->paidEvent($this->checkout($lapsed)))->assertOk();
        $this->assertRefundDueOn($lapsed, 'has no room left for the vehicles or cargo. The cargo deck is full.');
    }

    public function test_a_round_trip_is_refused_whole_when_one_leg_is_gone(): void
    {
        $depart = $this->pendingBooking();
        $return = $depart->replicate()->fill(['schedule_id' => $this->sailing()->id, 'reference_number' => Booking::newReference()]);
        $return->save();
        $return->schedule->update(['departure_date' => now()->subDay()->toDateString()]);

        $this->deliver($this->paidEvent($this->checkout($depart)))->assertOk();

        $this->assertRefundDueOn($depart, 'has left or was cancelled');
        $this->assertSame('Canceled', $return->fresh()->status);
        $this->assertStringContainsString($return->reference_number, Message::sole()->message);
    }

    public function test_a_rebooking_fee_for_a_full_sailing_is_owed_back_and_the_trip_stays(): void
    {
        $booking = $this->pendingBooking(null, 'Paid');
        $seat = Seat::create(['ferry_id' => $this->ferry->id, 'schedule_id' => $booking->schedule_id, 'seat_number' => 'E1', 'class' => 'Economy', 'seat_status' => 'booked']);
        $booking->passengers()->update(['seat_id' => $seat->id]);
        $to = $this->sailing();
        $checkout = $this->rebookCheckout($booking, $to);
        $this->pendingBooking($to, 'Paid'); // fills the sailing before the fee arrives

        $this->deliver($this->paidEvent($checkout))->assertOk();

        $this->assertSame($booking->getAttributes()['schedule_id'], $booking->fresh()->schedule_id);
        $this->assertSame($booking->reference_number, $booking->fresh()->reference_number);
        $this->assertSame('Paid', $booking->fresh()->status);
        $this->assertSame($seat->id, $booking->passengers()->first()->seat_id);
        $this->assertSame('booked', $seat->fresh()->seat_status);
        $this->assertEquals(307.5, $booking->payment->fresh()->payment_amount);
        $this->assertSeparateRefund(102.5, 'pay_test');
        $this->assertReason('enough Economy seats left', 'PHP 102.50', $booking);
    }

    public function test_saving_the_booking_form_does_not_hide_a_refund_that_is_due(): void
    {
        $payment = $this->pendingBooking()->payment;
        $payment->update(['payment_status' => Payment::REFUND_DUE]);

        $payment->update(['payment_status' => 'Canceled']); // what the form writes for a cancelled booking
        $this->assertSame(Payment::REFUND_DUE, $payment->fresh()->payment_status);

        $payment->update(['payment_status' => 'Refunded']);
        $this->assertSame('Refunded', $payment->fresh()->payment_status);
    }

    public function test_paying_on_the_demo_gateway_saves_the_payment_even_if_the_customer_never_returns(): void
    {
        $booking = $this->pendingBooking();
        $checkout = $this->checkout($booking);

        $this->post("/pay/{$checkout->id}", ['stay' => 1])->assertRedirect();

        $this->assertSame('Paid', $booking->fresh()->status);
        $this->assertSame('Gcash', $booking->payment->fresh()->payment_method);
        $this->assertNotNull($booking->payment->fresh()->payment_date);
    }

    public function test_a_double_click_on_the_demo_gateway_is_one_payment(): void
    {
        $booking = $this->pendingBooking();
        $checkout = $this->checkout($booking);
        $unpaid = clone $checkout;

        $this->post("/pay/{$checkout->id}")->assertRedirect(route('booking.success'));
        $paidAs = $booking->payment->fresh()->paymongo_id;
        $this->post("/pay/{$checkout->id}")->assertRedirect(route('booking.success'));

        // The second click read the checkout before the first one had saved it as paid
        cache()->put("checkout:{$checkout->id}", $unpaid, 60);
        $this->post("/pay/{$checkout->id}")->assertRedirect(route('booking.success'));

        $this->assertSame($paidAs, $booking->payment->fresh()->paymongo_id);
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, DB::table('payment_events')->count());
        Mail::assertSent(BookingConfirmation::class, 1);
    }

    public function test_an_expired_or_cancelled_checkout_cannot_be_paid(): void
    {
        $booking = $this->pendingBooking();

        $expired = $this->checkout($booking);
        $this->travel(Booking::holdMinutes() + 1)->minutes();
        $this->get("/pay/{$expired->id}")->assertNotFound();
        $this->post("/pay/{$expired->id}")->assertRedirect(route('booking.payment.show'))->assertSessionHasErrors('payment_method');

        $cancelled = $this->checkout($booking);
        PaymentGateway::cancel($cancelled->id);
        $this->post("/pay/{$cancelled->id}")->assertRedirect(route('booking.payment.show'))->assertSessionHasErrors('payment_method');

        $this->assertSame('Pending', $booking->fresh()->status);
        $this->assertSame(0, DB::table('payment_events')->count());
    }

    public function test_someone_elses_checkout_shows_nothing_personal_and_opens_no_booking(): void
    {
        $booking = $this->pendingBooking();
        $checkout = $this->checkout($booking);

        $this->get("/pay/{$checkout->id}")->assertOk()
            ->assertDontSee('buyer@example.com')->assertDontSee('Test Buyer')->assertDontSee($booking->reference_number);

        // Paying it for them is harmless: the payer's own session has no booking to open
        $this->post("/pay/{$checkout->id}")->assertRedirect(route('booking.success'));
        $this->get(route('booking.success'))->assertRedirect(route('booking.payment.show'));
        $this->get(route('booking.online'))->assertRedirect(route('booking.search.show'));
        $this->get(route('booking.otc'))->assertRedirect(route('booking.search.show'));
    }

    public function test_the_result_pages_never_mark_an_unpaid_booking_paid(): void
    {
        $booking = $this->pendingBooking();
        $own = ['checkout_id' => $this->checkout($booking)->id, 'depart_book_id' => $booking->id];

        $this->withSession($own)->get(route('booking.success'))->assertRedirect(route('booking.payment.show'))->assertSessionHasErrors('payment_method');
        $this->withSession($own)->get(route('booking.online'))->assertRedirect(route('booking.payment.show'));
        // An online booking is not one to pay at the port
        $this->withSession($own)->get(route('booking.otc'))->assertRedirect(route('booking.online'));
        $this->assertSame('Pending', $booking->fresh()->status);

        $booking->payment->update(['payment_method' => 'Otc']);
        $this->withSession($own)->get(route('booking.otc'))->assertOk()->assertSee($booking->reference_number);
        $this->assertSame('Pending', $booking->fresh()->status);
        $this->assertSame('Pending', $booking->payment->fresh()->payment_status);
    }

    public function test_a_customer_whose_trip_is_gone_is_told_about_the_refund_and_not_asked_to_pay_again(): void
    {
        $booking = $this->pendingBooking();
        $checkout = $this->checkout($booking);
        $own = ['checkout_id' => $checkout->id, 'depart_book_id' => $booking->id];
        $booking->update(['status' => 'Canceled']);

        $this->withSession($own)->post("/pay/{$checkout->id}")->assertRedirect(route('booking.success'));

        foreach (['booking.success', 'booking.online'] as $page) {
            $this->withSession($own)->get(route($page))->assertRedirect(route('booking.manage.show'))
                ->assertSessionHas('error', fn ($text) => str_contains($text, 'refund') && str_contains($text, $booking->payment->fresh()->paymongo_id));
        }
    }
}
