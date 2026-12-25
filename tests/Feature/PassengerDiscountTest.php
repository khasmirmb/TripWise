<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\DiscountCheck;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** A discount belongs to the one passenger who qualifies: their fare on each leg, nobody else's and nothing else. */
class PassengerDiscountTest extends TestCase
{
    use RefreshDatabase;

    private const ZAM = 'Zamboanga Port';
    private const ISA = 'Isabela Port';

    private Schedules $out;
    private Schedules $back;
    private CargoRate $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila'));

        Ports::create(['name' => self::ZAM, 'location' => 'Zamboanga City']);
        Ports::create(['name' => self::ISA, 'location' => 'Isabela']);
        $this->box = CargoRate::create(['name' => 'Box', 'category' => 'cargo', 'price' => 100]);

        $ferry = Ferries::factory()->create(['vehicle_capacity' => 3]);
        Fares::create(['ferry_id' => $ferry->id, 'type' => 'Economy', 'price' => 307.50, 'seats' => 40]);
        $sailing = fn ($from, $to, $date) => Schedules::factory()->create([
            'ferry_id' => $ferry->id, 'departure_port' => $from, 'arrival_port' => $to,
            'departure_date' => $date, 'arrival_date' => $date, 'departure_time' => '08:00:00', 'arrival_time' => '10:00:00',
        ]);
        $this->out = $sailing(self::ZAM, self::ISA, '2026-12-26');
        $this->back = $sailing(self::ISA, self::ZAM, '2026-12-28');
    }

    private function choose(int $party, bool $round = false, array $cargo = []): void
    {
        session()->flush();
        session([
            'trip_type' => $round ? 'Round Trip' : 'One Way', 'origin' => self::ZAM, 'destination' => self::ISA, 'passenger' => $party, 'cargo' => $cargo,
            'dep_sched_id' => $this->out->id, 'dep_sched_type' => 'Economy',
            'ret_sched_id' => $round ? $this->back->id : null, 'ret_sched_type' => $round ? 'Economy' : null,
        ]);
    }

    /** Post the passenger page for a party of [first name, birthday, fare type]; every discounted one has an ID in state $id. */
    private function details(array $party, array $with = [], ?string $id = DiscountCheck::MATCHED)
    {
        foreach ($party as $i => [$first, , $type]) {
            if ($id && in_array($type, ['Senior', 'PWD', 'Student'], true)) {
                DiscountCheck::fake($i + 1, $type, $first, 'santos', $id);
            }
        }

        $form = ['contact-person' => 'Juan Santos', 'phone' => '09561234567', 'email' => 'juan@example.com', 'confirm-email' => 'juan@example.com', 'address' => 'Zamboanga City'];

        foreach ($party as $i => [$first, $birthday, $type]) {
            $x = $i + 1;
            $form += ["firstname{$x}" => $first, "lastname{$x}" => 'santos', "gender{$x}" => 'Female', "birthday{$x}" => $birthday, "fare_type{$x}" => $type];
        }

        return $this->from('/booking/passenger')->post('/booking/payment', $with + $form);
    }

    private const FAMILY = [
        ['juan', '1990-01-01', 'Regular'],
        ['maria', '1950-05-05', 'Senior'],
        ['pedro', '1995-03-03', 'PWD'],
        ['liza', '2015-07-07', 'Regular'],
    ];

    public function test_a_family_of_four_pays_less_only_for_its_senior_and_its_pwd(): void
    {
        $this->choose(4, cargo: [$this->box->id => ['quantity' => 1]]);
        $this->get('/booking/passenger')->assertOk()->assertSee('Senior citizen')->assertSee('₱ 246.00')->assertSee('20% off');

        $this->details(self::FAMILY)->assertOk()
            ->assertSeeInOrder(['Senior citizen, Maria S., 20% off', '- ₱ 61.50', 'PWD, Pedro S., 20% off', '- ₱ 61.50'])
            ->assertSee('the fare difference is paid there')
            ->assertDontSee('Juan S., ')->assertDontSee('Liza S., ');

        $this->post('/booking/process', ['payment_method' => 'counter'])->assertRedirect(route('booking.otc'));

        // 4 × 307.50 + 100 cargo - 2 × 61.50
        $payment = Payment::sole();
        $this->assertEquals([1207, 1230, 0, 123, 0], [$payment->payment_amount, $payment->depart_total, $payment->return_total, $payment->discount_total, $payment->service_total]);
        $this->assertSame(['Regular', 'Senior', 'PWD', 'Regular'], Passenger::orderBy('id')->pluck('discount_type')->all());
        $this->get('/booking/otc')->assertOk()->assertSee('Senior citizen fare')->assertSee('Without it, the fare difference is paid at the port.');
    }

    public function test_a_round_trip_takes_the_discount_off_both_legs_and_not_off_the_service_charge(): void
    {
        $this->choose(4, round: true, cargo: [$this->box->id => ['quantity' => 1]]);
        $this->details(self::FAMILY)->assertOk()->assertSeeInOrder(['Senior citizen, Maria S., 20% off', '- ₱ 123.00', 'PWD, Pedro S., 20% off', '- ₱ 123.00']);
        $this->post('/booking/process', ['payment_method' => 'gcash'])->assertRedirectContains('/pay/');

        $due = 2 * 1230 + 2 * 100 - 2 * 123;
        $payment = Payment::sole();
        $this->assertEquals([1230, 1230, 246], [$payment->depart_total, $payment->return_total, $payment->discount_total]);
        $this->assertEquals(round($due * 0.025, 2), $payment->service_total);
        $this->assertEquals($due + $payment->service_total, $payment->payment_amount);
        $this->assertSame(2, Passenger::where('discount_type', 'Senior')->count()); // one row per leg

        $booking = Booking::orderBy('id')->first();
        $this->post(route('booking.manage.find'), ['booking_reference' => $booking->reference_number, 'email' => 'juan@example.com'])
            ->assertOk()->assertSeeInOrder(['Senior citizen, Maria S., 20% off', '- ₱ 123.00', 'PWD, Pedro S., 20% off', '- ₱ 123.00']);
    }

    public function test_made_up_types_and_two_discounts_for_one_person_are_refused(): void
    {
        $this->choose(1);

        foreach (['Everything', 'senior', ['Senior', 'PWD'], 'Senior,PWD'] as $type) {
            $this->details([['maria', '1950-05-05', $type]])->assertRedirect('/booking/passenger')->assertSessionHasErrors('fare_type1')->assertSessionMissing('passengers');
        }

        // No type at all is the full fare, and an amount sent along counts for nothing
        $this->details([['maria', '1950-05-05', null]], ['totalDiscount' => 300, 'discounts' => ['x' => 300], 'discount_total' => 300])->assertOk()->assertDontSee('% off');
        $this->post('/booking/process', ['payment_method' => 'counter', 'totalDiscount' => 300])->assertRedirect(route('booking.otc'));
        $this->assertEquals([307.5, 0], [Payment::sole()->payment_amount, Payment::sole()->discount_total]);
    }

    public function test_a_senior_is_sixty_on_the_day_of_travel(): void
    {
        $this->choose(1);

        // The sailing leaves on 26 December 2026: 60 that day, and one day too young
        $this->details([['maria', '1966-12-26', 'Senior']])->assertOk()->assertSee('Senior citizen, Maria S., 20% off');
        $this->details([['maria', '1966-12-27', 'Senior']])->assertRedirect(route('booking.passenger.show'))->assertSessionHasErrors('fare_type1');

        // Nor by going around the form
        $this->get('/booking/payment')->assertRedirect(route('booking.passenger.show'));
        $this->post('/booking/process', ['payment_method' => 'counter'])->assertRedirect(route('booking.passenger.show'))->assertSessionHasErrors('fare_type1');
        $this->assertSame(0, Payment::count());

        // A later sailing makes the same person old enough; then back to the earlier one
        $this->out->update(['departure_date' => '2026-12-27', 'arrival_date' => '2026-12-27']);
        $this->details([['maria', '1966-12-27', 'Senior']])->assertOk();
        $this->out->update(['departure_date' => '2026-12-26', 'arrival_date' => '2026-12-26']);
        $this->post('/booking/process', ['payment_method' => 'counter'])->assertSessionHasErrors('fare_type1');
        $this->assertSame(0, Booking::count());

        // PWD and student fares have no age
        $this->details([['maria', '1990-01-01', 'PWD']])->assertOk()->assertSee('PWD, Maria S., 20% off');
    }

    public function test_a_discount_needs_an_id_that_was_read_or_sent_to_staff(): void
    {
        $party = [['juan', '1990-01-01', 'Regular'], ['maria', '1950-05-05', 'Senior']];
        $this->choose(2);

        $this->details($party, id: null)->assertRedirect('/booking/passenger')->assertSessionHasErrors('fare_type2');
        $this->details($party, id: DiscountCheck::UNREAD)->assertSessionHasErrors('fare_type2')->assertSessionMissing('passengers');

        // With staff: the full fare now, and the amount that may come back is on the page
        $this->details($party, id: DiscountCheck::WAITING)->assertOk()
            ->assertSee('Senior citizen discount being checked')->assertSee('₱ 61.50')->assertSee('back if approved')->assertDontSee('20% off');
        $this->post('/booking/process', ['payment_method' => 'counter'])->assertRedirect(route('booking.otc'));

        $this->assertEquals([615, 0], [Payment::sole()->payment_amount, Payment::sole()->discount_total]);
        $maria = Passenger::where('first_name', 'Maria')->sole();
        $this->assertSame('Regular', $maria->discount_type);
        $this->assertSame(['state' => DiscountCheck::WAITING, 'amount' => 61.5], DiscountCheck::where('passenger_id', $maria->id)->sole()->only('state', 'amount'));
    }

    public function test_an_id_of_someone_else_or_for_another_fare_gives_no_discount(): void
    {
        $this->choose(1);
        DiscountCheck::fake(1, 'Senior', 'maria', 'santos');

        $this->details([['rosa', '1950-05-05', 'Senior']], id: null)->assertSessionHasErrors('fare_type1');
        $this->details([['maria', '1950-05-05', 'PWD']], id: null)->assertSessionHasErrors('fare_type1');
        $this->details([['maria', '1950-05-05', 'Senior']], id: null)->assertOk()->assertSee('Senior citizen, Maria S., 20% off');
    }

    public function test_changed_rates_apply_to_new_bookings_only(): void
    {
        $this->choose(2);
        $this->details([['juan', '1990-01-01', 'Regular'], ['maria', '1950-05-05', 'Senior']])->assertOk();
        $this->post('/booking/process', ['payment_method' => 'counter']);
        $old = Payment::sole();

        Setting::put(['discount_senior' => 50, 'discount_student' => 0]);

        $old->refresh();
        $this->assertEquals([553.5, 61.5], [$old->payment_amount, $old->discount_total]);
        $this->assertSame(['Senior citizen, Maria S., 20% off' => 61.5], $old->discountLines());

        $this->choose(2);
        $this->details([['juan', '1990-01-01', 'Regular'], ['maria', '1950-05-05', 'Senior']])->assertOk()->assertSee('Senior citizen, Maria S., 50% off');
        $this->post('/booking/process', ['payment_method' => 'counter']);
        $this->assertEquals(153.75, Payment::latest('id')->first()->discount_total);

        // A discount set to 0% is not on offer
        $this->details([['juan', '2010-01-01', 'Student'], ['maria', '1950-05-05', 'Senior']])->assertSessionHasErrors('fare_type1');
    }

    public function test_an_old_booking_that_mixes_discounts_names_everyone_without_guessing_the_rates(): void
    {
        $this->choose(4);
        $this->details(self::FAMILY)->assertOk();
        $this->post('/booking/process', ['payment_method' => 'counter']);
        Setting::put(['discount_senior' => 25]);

        $this->assertSame(['Discount, Maria S. and Pedro S.' => 123.0], Payment::sole()->discountLines());
    }

    public function test_two_people_with_the_same_short_name_keep_their_own_lines(): void
    {
        $lines = Passenger::discountLines([['Senior', 'maria', 'santos', [100]], ['Senior', 'maria', 'sali', [100]]]);

        $this->assertSame(['Senior citizen, Maria S., 20% off' => 20.0, 'Senior citizen, Maria S., 20% off (passenger 2)' => 20.0], $lines);
    }
}
