<?php

namespace Tests\Feature;

use App\Mail\TripNotification;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BookingExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->at('2026-12-25 05:00'); // still the 24th in UTC, which is how timestamps are stored
    }

    /** Move the clock to a Manila time. */
    private function at(string $manila): void
    {
        Carbon::setTestNow(Carbon::parse($manila, 'Asia/Manila')->utc());
    }

    private function sailing(string $departs, string $arrives, string $status = 'In Progress'): Schedules
    {
        [$date, $time] = explode(' ', $departs);
        [$arrivalDate, $arrivalTime] = explode(' ', $arrives);

        return Schedules::factory()->create([
            'departure_date' => $date, 'departure_time' => $time, 'arrival_date' => $arrivalDate, 'arrival_time' => $arrivalTime, 'schedule_status' => $status,
        ]);
    }

    /** One payment with a booking on each sailing, made now, each with one seated passenger. */
    private function book(array $sailings, string $method = 'Gcash', string $status = 'Pending', string $email = 'juan@example.com'): Payment
    {
        $payment = Payment::create([
            'payment_amount' => 500, 'depart_total' => 500, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0,
            'payment_method' => $method, 'payment_status' => $status,
        ]);
        $contact = ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09123456789', 'email' => $email, 'address' => 'Zamboanga']);

        foreach ($sailings as $sailing) {
            $seat = Seat::create(['ferry_id' => $sailing->ferry_id, 'schedule_id' => $sailing->id, 'seat_number' => 'E' . (Seat::count() + 1), 'class' => 'Economy', 'seat_status' => 'booked']);

            Booking::create([
                'schedule_id' => $sailing->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id,
                'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
            ])->passengers()->create([
                'first_name' => 'Juan', 'last_name' => 'Cruz', 'birthdate' => '1990-01-01', 'gender' => 'Male',
                'accommodation' => 'Economy', 'discount_type' => 'Regular', 'seat_id' => $seat->id,
            ]);
        }

        return $payment;
    }

    private function statuses(Payment $payment): array
    {
        return [$payment->fresh()->payment_status, ...$payment->bookings()->orderBy('id')->pluck('status')];
    }

    private function expire(): void
    {
        $this->artisan('app:expire-bookings')->assertSuccessful();
    }

    public function test_an_online_booking_expires_exactly_when_its_30_minutes_are_up(): void
    {
        $payment = $this->book([$this->sailing('2026-12-28 08:00', '2026-12-28 10:00')]);

        $this->at('2026-12-25 05:29:59');
        $this->expire();
        $this->assertSame(['Pending', 'Pending'], $this->statuses($payment));
        $this->assertSame(1, Booking::holding()->count());

        $this->at('2026-12-25 05:30:00');
        $this->assertSame(0, Booking::holding()->count());
        $this->expire();
        $this->assertSame(['Canceled', 'Canceled'], $this->statuses($payment));
        $this->assertDatabaseHas('seats', ['seat_status' => 'available']);
        $this->assertDatabaseHas('passengers', ['seat_id' => null]);
    }

    public function test_a_counter_booking_keeps_its_place_for_24_hours(): void
    {
        $payment = $this->book([$this->sailing('2026-12-28 08:00', '2026-12-28 10:00')], 'Otc');

        $this->at('2026-12-26 04:59:59');
        $this->expire();
        $this->assertSame(['Pending', 'Pending'], $this->statuses($payment));

        $this->at('2026-12-26 05:00:00');
        $this->expire();
        $this->assertSame(['Canceled', 'Canceled'], $this->statuses($payment));
    }

    public function test_departure_in_manila_time_ends_the_hold_early(): void
    {
        $payment = $this->book([$this->sailing('2026-12-25 07:00', '2026-12-25 09:00')], 'Otc');

        $this->at('2026-12-25 06:59:59');
        $this->expire();
        $this->assertSame(['Pending', 'Pending'], $this->statuses($payment));

        $this->at('2026-12-25 07:00:00');
        $this->expire();
        $this->assertSame(['Canceled', 'Canceled'], $this->statuses($payment));
    }

    public function test_both_legs_of_a_round_trip_go_together(): void
    {
        $out = $this->sailing('2026-12-25 07:00', '2026-12-25 09:00');
        $back = $this->sailing('2026-12-28 07:00', '2026-12-28 09:00');
        $payment = $this->book([$out, $back], 'Otc');
        $other = $this->book([$back], 'Otc');

        $this->at('2026-12-25 07:00'); // only the first leg has left
        $this->expire();

        $this->assertSame(['Canceled', 'Canceled', 'Canceled'], $this->statuses($payment));
        $this->assertSame(['Pending', 'Pending'], $this->statuses($other));
        $this->assertSame(1, Seat::where('seat_status', 'booked')->count());
    }

    public function test_paid_and_half_paid_bookings_are_never_cancelled(): void
    {
        $sailing = $this->sailing('2026-12-25 07:00', '2026-12-25 09:00');
        $paid = $this->book([$sailing], status: 'Paid');
        $halfPaid = $this->book([$sailing, $sailing]);
        $halfPaid->bookings()->first()->update(['status' => 'Paid']);

        $received = $this->book([$sailing]); // money came in, staff set it back to pending
        $received->update(['paymongo_id' => 'pay_9']);

        $this->at('2026-12-27 07:00');
        $this->expire();

        $this->assertSame(['Pending', 'Pending'], $this->statuses($received));
        $this->assertSame(['Paid', 'Paid'], $this->statuses($paid));
        $this->assertSame(['Pending', 'Paid', 'Pending'], $this->statuses($halfPaid));
    }

    public function test_a_payment_that_settles_while_the_command_runs_wins(): void
    {
        $payment = $this->book([$this->sailing('2026-12-28 08:00', '2026-12-28 10:00')]);
        $this->at('2026-12-25 05:30');

        config(['services.payment.webhook_secret' => 'test']);
        $session = PaymentGateway::checkout(500, 'gcash', ['type' => 'booking', 'payment_id' => $payment->id], '/', '/');

        // Settle between the command picking the payment and locking it
        $settled = false;
        DB::listen(function ($query) use ($session, &$settled) {
            if (! $settled && str_contains($query->sql, 'select "id" from "payments"')) {
                $settled = true;
                PaymentGateway::settle((object) (['status' => 'paid', 'payment_id' => 'pay_1', 'paid_at' => now()->timestamp] + (array) $session));
            }
        });
        $this->expire();

        $this->assertTrue($settled);
        $this->assertSame(['Paid', 'Paid'], $this->statuses($payment));
        $this->assertDatabaseHas('seats', ['seat_status' => 'booked']);
    }

    public function test_sailings_complete_on_arrival_in_manila_time(): void
    {
        $day = $this->sailing('2026-12-25 07:00', '2026-12-25 09:00');
        $overnight = $this->sailing('2026-12-25 20:00', '2026-12-26 04:00');
        $cancelled = $this->sailing('2026-12-24 07:00', '2026-12-24 09:00', 'Canceled');
        $states = function () use ($day, $overnight, $cancelled) {
            $this->artisan('app:complete-sailings')->assertSuccessful();

            return [$day->fresh()->schedule_status, $overnight->fresh()->schedule_status, $cancelled->fresh()->schedule_status];
        };

        $this->at('2026-12-25 08:59:59');
        $this->assertSame(['In Progress', 'In Progress', 'Canceled'], $states());

        $this->at('2026-12-25 09:00:00');
        $this->assertSame(['Completed', 'In Progress', 'Canceled'], $states());

        $this->at('2026-12-26 03:59:59');
        $this->assertSame(['Completed', 'In Progress', 'Canceled'], $states());

        $this->at('2026-12-26 04:00:00');
        $this->assertSame(['Completed', 'Completed', 'Canceled'], $states());
    }

    public function test_the_reminder_goes_out_once_from_3_hours_before_departure(): void
    {
        $this->book([$this->sailing('2026-12-26 01:00', '2026-12-26 03:00')], status: 'Paid');

        $this->at('2026-12-25 21:59:59');
        $this->artisan('app:notify-users');
        Mail::assertNothingSent();

        $this->at('2026-12-25 22:00:00');
        $this->artisan('app:notify-users');
        $this->artisan('app:notify-users');
        $this->at('2026-12-25 23:30:00');
        $this->artisan('app:notify-users');
        Mail::assertSent(TripNotification::class, 1);
    }

    public function test_no_reminder_for_a_cancelled_departed_unpaid_or_unreachable_trip(): void
    {
        $soon = $this->sailing('2026-12-25 07:00', '2026-12-25 09:00');
        $this->book([$this->sailing('2026-12-25 07:00', '2026-12-25 09:00', 'Canceled')], status: 'Paid');
        $this->book([$this->sailing('2026-12-25 05:00', '2026-12-25 09:00')], status: 'Paid');
        $this->book([$soon]);
        $this->book([$soon], status: 'Canceled');
        $this->book([$soon], status: 'Paid', email: '');
        $this->book([$soon], status: 'Paid', email: 'not an email');
        $this->book([$soon], status: 'Paid', email: 'ana@example.com');

        $this->artisan('app:notify-users')->assertSuccessful();

        Mail::assertSent(TripNotification::class, 1);
        Mail::assertSent(TripNotification::class, fn ($mail) => $mail->hasTo('ana@example.com'));
        $this->assertSame(1, Booking::whereNotNull('notified_at')->count());
    }

    public function test_a_booking_moved_to_another_sailing_is_reminded_again(): void
    {
        $payment = $this->book([$this->sailing('2026-12-25 07:00', '2026-12-25 09:00')], status: 'Paid');
        $this->artisan('app:notify-users');

        $payment->bookings()->first()->update(['schedule_id' => $this->sailing('2026-12-26 07:00', '2026-12-26 09:00')->id]);
        $this->artisan('app:notify-users');
        Mail::assertSent(TripNotification::class, 1);

        $this->at('2026-12-26 04:30');
        $this->artisan('app:notify-users');
        $this->artisan('app:notify-users');
        Mail::assertSent(TripNotification::class, 2);
    }

    public function test_a_reminder_that_failed_to_send_is_tried_again(): void
    {
        $this->book([$this->sailing('2026-12-25 07:00', '2026-12-25 09:00')], status: 'Paid');

        $mailer = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('mail server down'));
        $this->artisan('app:notify-users')->assertSuccessful();
        $this->assertNull(Booking::first()->notified_at);

        Mail::swap($mailer);
        $this->artisan('app:notify-users');
        Mail::assertSent(TripNotification::class, 1);
    }

    public function test_the_jobs_are_on_the_schedule(): void
    {
        $events = collect(app(Schedule::class)->events());

        foreach (['app:expire-bookings' => '*/5 * * * *', 'app:complete-sailings' => '*/5 * * * *', 'app:notify-users' => '* * * * *'] as $command => $cron) {
            $event = $events->first(fn ($event) => str_contains((string) $event->command, $command));

            $this->assertSame($cron, $event?->expression, $command);
            $this->assertTrue($event->withoutOverlapping);
        }
    }
}
