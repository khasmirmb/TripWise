<?php

namespace Tests\Feature;

use App\Livewire\PaymentsTable;
use App\Livewire\Till;
use App\Mail\BookingConfirmation;
use App\Mail\ReturnBookingConfirmation;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\User;
use App\Services\CashDesk;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class TillTest extends TestCase
{
    use RefreshDatabase;

    const TICKETING = 2;

    private Schedules $sailing;
    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-25 05:00', 'Asia/Manila'));
        $this->sailing = $this->sailing('2026-12-28');
        $this->cashier = User::factory()->create(['type' => self::TICKETING]);
    }

    /** A sailing with three Economy seats. */
    private function sailing(string $day, array $extra = []): Schedules
    {
        $sailing = Schedules::factory()->create($extra + ['departure_date' => $day, 'arrival_date' => $day, 'departure_time' => '10:00:00', 'arrival_time' => '12:00:00', 'schedule_status' => 'In Progress']);
        $sailing->ferries->fares()->delete();
        Fares::create(['ferry_id' => $sailing->ferry_id, 'type' => 'Economy', 'price' => 500, 'seats' => 3]);

        return $sailing;
    }

    private function book(float $amount = 4510, string $method = 'Otc', array $sailings = [], int $people = 1, string $name = 'Juan Cruz'): Booking
    {
        $contact = ContactPerson::create(['name' => $name, 'phone' => '09123456789', 'email' => 'juan@example.com', 'address' => 'Zamboanga']);
        $payment = Payment::create(['payment_amount' => $amount, 'depart_total' => $amount, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => $method, 'payment_status' => 'Pending', 'payment_date' => null]);

        $legs = collect($sailings ?: [$this->sailing])->map(function ($sailing) use ($contact, $payment, $people) {
            $booking = Booking::create(['schedule_id' => $sailing->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id, 'trip_type' => 'One Way', 'status' => 'Pending', 'reference_number' => Booking::newReference()]);

            for ($i = 0; $i < $people; $i++) {
                $booking->passengers()->create(['first_name' => 'Maria', 'middle_name' => '', 'last_name' => 'Santos', 'birthdate' => '1996-03-14', 'gender' => 'Female', 'accommodation' => 'Economy', 'discount_type' => 'Regular']);
            }

            return $booking;
        });

        return $legs[0];
    }

    private function till(Booking $booking, ?User $by = null)
    {
        return Livewire::withQueryParams(['collect' => $booking->reference_number])->actingAs($by ?? $this->cashier)->test(Till::class);
    }

    public function test_cash_is_taken_with_change_and_put_on_record(): void
    {
        $booking = $this->book();

        $this->till($booking)->assertSee('₱ 4,510.00')->assertSee('4,600')->assertSee('5,000')->assertSee('6,000')
            ->call('pay', 'Otc', '4510.00', '5,000')->assertHasNoErrors()
            ->assertSet('done.change', 490.0)->assertSee('₱ 490.00')->assertSee('PAID')->assertSeeHtmlInOrder(['You took', '₱ 4,510.00', 'today in 1 payment']);

        $payment = $booking->payment->fresh();
        $this->assertSame(['Paid', 'Paid', 'Otc', '2026-12-25'], [$booking->fresh()->status, $payment->payment_status, $payment->payment_method, substr($payment->payment_date, 0, 10)]);

        $event = DB::table('payment_events')->sole();
        $this->assertSame([$payment->id, 'counter', 4510.0], [$event->payment_id, $event->type, (float) $event->amount]);
        $this->assertEquals(['by' => $this->cashier->id, 'cash' => 5000, 'change' => 490], collect(json_decode($event->problem, true))->except('name')->all());
    }

    public function test_exact_cash_is_enough_and_less_is_refused(): void
    {
        $booking = $this->book(150.50);

        $this->till($booking)->call('pay', 'Otc', '150.50', '150.49')->assertHasErrors('pay')->assertSee('₱ 0.01 short')
            ->call('pay', 'Otc', '150.50', '')->assertHasErrors('cash')
            ->call('pay', 'Otc', '150.50', '-500')->assertHasErrors('cash');
        $this->assertSame('Pending', $booking->fresh()->status);

        $this->till($booking)->call('pay', 'Otc', '150.50', '150.50')->assertHasNoErrors()->assertSet('done.change', 0.0);
        $this->assertSame('Paid', $booking->fresh()->status);
    }

    public function test_the_server_decides_the_amount(): void
    {
        $booking = $this->book(4510);
        $till = $this->till($booking);
        $booking->payment->update(['payment_amount' => 4000]);

        $till->call('pay', 'Otc', '1.00', '1')->assertHasErrors('pay');
        $till->call('pay', 'Otc', '4510.00', '4510')->assertHasErrors('pay')->assertSee('The amount changed to ₱ 4,000.00');
        $this->assertSame('Pending', $booking->fresh()->status);
    }

    public function test_money_is_never_taken_twice(): void
    {
        $booking = $this->book();
        [$one, $two] = [$this->till($booking), $this->till($booking, User::factory()->create(['type' => self::TICKETING]))];

        $one->call('pay', 'Otc', '4510.00', '5000')->call('pay', 'Otc', '4510.00', '5000')->assertHasNoErrors();
        $two->call('pay', 'Otc', '4510.00', '5000')->assertHasErrors('pay')->assertSee('already paid');

        $this->assertSame(1, DB::table('payment_events')->count());
    }

    public function test_other_ways_to_pay_need_their_reference_number(): void
    {
        $booking = $this->book();

        $this->till($booking)->call('pay', 'Gcash', '4510.00')->assertHasErrors('reference')
            ->call('pay', 'Bitcoin', '4510.00', '', 'x')->assertHasErrors('method')
            ->call('pay', 'Gcash', '4510.00', '', 'GC-778')->assertHasNoErrors()->assertSee('GC-778');

        // The same receipt shown again for another booking
        $second = $this->book();
        $this->till($second)->call('pay', 'Gcash', '4510.00', '', 'gc 778')->assertHasErrors('pay')->assertSee('already used');
        $this->assertSame('Pending', $second->fresh()->status);

        $this->assertSame(['Gcash', null], [$booking->payment->fresh()->payment_method, $booking->payment->fresh()->paymongo_id]);
        $this->assertStringContainsString('"ref":"GC-778"', DB::table('payment_events')->value('problem'));
    }

    public function test_paying_covers_both_legs_and_is_refused_when_one_of_them_is_full(): void
    {
        $back = $this->sailing('2026-12-30');
        $booking = $this->book(1000, 'Gcash', [$this->sailing, $back]);
        $this->travel(5)->hours(); // the online hold is over
        $rival = $this->book(500, 'Otc', [$back], 3);

        $this->till($booking)->call('pay', 'Otc', '1000.00', '1000')->assertHasErrors('pay')->assertSee('No money was taken');
        $this->assertSame(['Pending', 'Pending'], $booking->legs()->pluck('status')->all());

        $rival->update(['status' => 'Canceled']);
        $this->till($booking)->call('pay', 'Otc', '1000.00', '1000')->assertHasNoErrors();
        $this->assertSame(['Paid', 'Paid'], $booking->legs()->pluck('status')->all());
    }

    public function test_cancelled_refunded_and_departed_bookings_are_refused(): void
    {
        $cancelled = $this->book();
        $cancelled->update(['status' => 'Canceled']);
        $refunded = $this->book();
        $refunded->payment->update(['payment_status' => Payment::REFUND_DUE]);
        $departed = $this->book(500, 'Otc', [$this->sailing('2026-12-24')]);

        foreach ([[$cancelled, 'cancelled'], [$refunded, 'refunded'], [$departed, 'departed']] as [$booking, $why]) {
            $this->till($booking)->assertSee($why)->call('pay', 'Otc', number_format($booking->payment->payment_amount, 2, '.', ''), '9000')->assertHasErrors('pay');
            $this->assertNotSame('Paid', $booking->fresh()->status);
        }
    }

    public function test_the_queue_puts_the_soonest_hold_first_and_a_scan_opens_the_booking(): void
    {
        $soon = $this->book(name: 'Ana Early');
        $this->travel(1)->hours();
        $online = $this->book(method: 'Gcash', name: 'Olive Online');
        $later = $this->book(name: 'Ben Later');

        $till = Livewire::actingAs($this->cashier)->test(Till::class)->assertSeeInOrder(['Ana Early', 'Ben Later', 'Olive Online']);

        $till->set('search', strtolower($later->reference_number))->assertSet('collect', $later->reference_number)->assertSet('search', '');
        $till->call('find', 'ana ear')->assertSet('collect', $soon->reference_number);
        $till->call('find', '0912')->assertSet('collect', $soon->reference_number)->assertSee('Olive Online'); // three match: nothing is chosen for the cashier
        $till->call('choose', 'nope')->assertSee('There is no booking with the reference nope');
        $this->assertNotNull($online);
    }

    public function test_each_role_gets_its_own_part_of_the_page(): void
    {
        $booking = $this->book();
        Payment::create(['payment_amount' => 77777, 'depart_total' => 77777, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => 'Paid', 'payment_date' => '2026-12-25']);

        foreach (User::ROLES as $type => $role) {
            $user = User::factory()->create(['type' => $type]);
            [$collects, $sees] = [$user->may('collect'), $user->may('payments')];
            $this->actingAs($user);

            $page = $this->get(route('admin.record.payment'));
            $ledger = $this->get(route('admin.record.payment', ['tab' => 'received']));

            if (! $collects && ! $sees) {
                $page->assertForbidden();
            } else {
                $collects ? $page->assertSeeLivewire(Till::class)->assertDontSee('77,777') : $page->assertDontSeeLivewire(Till::class);
                $sees ? $ledger->assertSeeLivewire(PaymentsTable::class)->assertSee('77,777') : $ledger->assertDontSeeLivewire(PaymentsTable::class)->assertDontSee('77,777');
            }

            $collects ? $this->till($booking, $user)->assertOk() : $this->till($booking, $user)->assertForbidden();
            if (! $sees) {
                Livewire::test(PaymentsTable::class)->assertForbidden();
            }
        }

        // The dashboard's links open the ledger, a booking's link the till
        $this->actingAs(User::factory()->create(['type' => 1]));
        $this->get(route('admin.record.payment', ['status' => 'Paid', 'month' => '2026-12']))->assertSeeLivewire(PaymentsTable::class);
        $this->get(route('admin.record.payment', ['collect' => $booking->reference_number]))->assertSeeLivewire(Till::class)->assertSee('Take ₱ 4,510.00');
    }

    public function test_the_paid_tickets_are_mailed_once_per_trip_and_only_after_payment(): void
    {
        Mail::fake();
        $round = $this->book(1000, sailings: [$this->sailing, $this->sailing('2026-12-30')]);
        $silent = $this->book(200);
        $silent->contactPerson->update(['email' => '']);

        $till = $this->till($round)->call('pay', 'Otc', '1000.00', '900');
        Mail::assertNothingSent();

        $till->call('pay', 'Otc', '1000.00', '1000')->call('pay', 'Otc', '1000.00', '1000');
        $this->till($silent)->call('pay', 'Otc', '200.00', '200')->assertHasNoErrors();

        Mail::assertSent(BookingConfirmation::class, 1);
        Mail::assertSent(ReturnBookingConfirmation::class, 1);
    }

    public function test_a_cashier_sees_only_what_they_took_today(): void
    {
        $this->till($this->book(100))->call('pay', 'Otc', '100.00', '100');
        $other = User::factory()->create(['type' => self::TICKETING]);
        $this->till($this->book(250), $other)->call('pay', 'Otc', '250.00', '250');

        $this->assertSame([100.0], CashDesk::takenToday($this->cashier)->pluck('amount')->map(fn ($amount) => (float) $amount)->all());

        $this->travel(1)->days();
        $this->assertCount(0, CashDesk::takenToday($this->cashier));
    }
}
