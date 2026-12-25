<?php

namespace Tests\Feature;

use App\Livewire\NextSailings;
use App\Livewire\SailingPicker;
use App\Livewire\TripSearch;
use App\Mail\BookingConfirmation;
use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\Setting;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What the public booking flow must refuse: seats that are gone, sailings that closed,
 * values the browser made up, and the same trip paid for twice.
 */
class CheckoutIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private const ZAM = 'Zamboanga Port';
    private const ISA = 'Isabela Port';

    private Ferries $ferry;
    private Schedules $out;
    private Schedules $back;
    private Fares $economy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila'));

        Ports::create(['name' => self::ZAM, 'location' => 'Zamboanga City']);
        Ports::create(['name' => self::ISA, 'location' => 'Isabela']);

        $this->ferry = Ferries::factory()->create(['vehicle_capacity' => 3]);
        $this->economy = Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Economy', 'price' => 150, 'seats' => 4]);
        $this->out = $this->sailing(self::ZAM, self::ISA, '2026-12-26');
        $this->back = $this->sailing(self::ISA, self::ZAM, '2026-12-28');
    }

    private function sailing(string $from, string $to, string $date): Schedules
    {
        return Schedules::factory()->create([
            'ferry_id' => $this->ferry->id, 'departure_port' => $from, 'arrival_port' => $to,
            'departure_date' => $date, 'arrival_date' => $date, 'departure_time' => '08:00:00', 'arrival_time' => '10:00:00',
        ]);
    }

    private function search(array $with = [])
    {
        return $this->from('/booking/search')->post('/booking/schedule', $with + [
            'type' => 'One Way', 'origin' => self::ZAM, 'destination' => self::ISA, 'depart_date' => '2026-12-26', 'passenger' => 2,
        ]);
    }

    private function details(int $count, array $with = []): array
    {
        $form = $with + ['contact-person' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'confirm-email' => 'juan@example.com', 'address' => 'Zamboanga City'];

        for ($x = 1; $x <= $count; $x++) {
            $form += ["firstname{$x}" => "Ana{$x}", "lastname{$x}" => 'Cruz', "gender{$x}" => 'Female', "birthday{$x}" => '1990-01-01'];
        }

        return $form;
    }

    /** Walk the real pages up to the payment step. */
    private function reachPayment(int $party = 2, bool $round = false, array $cargo = []): void
    {
        $this->search(['passenger' => $party, 'cargo' => $cargo] + ($round ? ['type' => 'Round Trip', 'return_date' => '2026-12-28'] : []))->assertOk();
        $picker = Livewire::test(SailingPicker::class)->call('select', 'depart', $this->out->id, $this->economy->id);

        if ($round) {
            $picker->call('select', 'return', $this->back->id, $this->economy->id);
        }

        $picker->call('proceed')->assertHasNoErrors()->assertRedirect(route('booking.passenger.show'));
        $this->get('/booking/passenger')->assertOk();
        $this->post('/booking/payment', $this->details($party))->assertOk()->assertViewIs('booking.payment');
    }

    private function pay(string $method = 'counter')
    {
        return $this->from('/booking/payment')->post('/booking/process', ['payment_method' => $method]);
    }

    /** Someone else's booking on a sailing. */
    private function otherBooking(Schedules $sailing, int $party, string $status = 'Paid'): Booking
    {
        $booking = Booking::create([
            'schedule_id' => $sailing->id, 'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
            'contact_person_id' => ContactPerson::create(['name' => 'Other', 'phone' => '09123456789', 'email' => 'other@example.com', 'address' => 'Jolo'])->id,
            'payment_id' => Payment::create(['payment_amount' => 1, 'depart_total' => 1, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => $status])->id,
        ]);

        for ($i = 0; $i < $party; $i++) {
            Passenger::create(['booking_id' => $booking->id, 'first_name' => 'Other', 'last_name' => 'Cruz', 'birthdate' => '1990-01-01', 'gender' => 'Male', 'accommodation' => 'Economy', 'discount_type' => 'Regular']);
        }

        return $booking;
    }

    private function assertNothingSaved(int $others = 0): void
    {
        $this->assertSame([$others, $others, $others], [Booking::count(), Payment::count(), ContactPerson::count()]);
    }

    // 1. The last check happens when the booking is saved

    public function test_seats_sold_while_the_customer_was_typing_are_not_sold_twice(): void
    {
        $this->reachPayment(party: 2);
        $this->otherBooking($this->out, 3); // 1 of 4 left

        $this->pay()->assertRedirect(route('booking.schedule.show'))
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'only 1 Economy seat left, not enough for your party of 2'));
        $this->assertNothingSaved(others: 1);

        // The message is on the page they land on, with the trip still there to change
        $this->get('/booking/schedule')->assertOk()->assertSee('not enough for your party of 2')->assertSeeLivewire('sailing-picker');
    }

    public function test_a_full_return_sailing_refuses_the_whole_round_trip(): void
    {
        $this->reachPayment(party: 2, round: true);
        $this->otherBooking($this->back, 4, 'Pending');

        $this->pay('gcash')->assertRedirect(route('booking.schedule.show'))
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'Isabela Port to Zamboanga Port') && str_contains($message, 'no Economy seats left'));
        $this->assertNothingSaved(others: 1);
    }

    public function test_a_sailing_sells_the_seats_it_was_given_not_the_ferrys_deck_of_today(): void
    {
        foreach (['booked', 'available', 'available'] as $i => $status) {
            Seat::create(['ferry_id' => $this->ferry->id, 'schedule_id' => $this->out->id, 'seat_number' => "E$i", 'class' => 'Economy', 'seat_status' => $status]);
        }
        $this->economy->update(['seats' => 40]); // the deck grew after this sailing was made
        $cabin = Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Cabin', 'price' => 500, 'seats' => 10]); // and got a new class
        $this->otherBooking($this->out, 1); // paid, seat not chosen yet

        $left = Schedules::seatsLeft(Schedules::with('ferries.fares')->findMany([$this->out->id, $this->back->id]));
        $this->assertSame(['Economy' => 1, 'Cabin' => 0], $left[$this->out->id]);
        $this->assertSame(['Economy' => 40, 'Cabin' => 10], $left[$this->back->id]); // no seats made yet: the deck counts

        $this->search(['passenger' => 1])->assertOk();
        Livewire::test(SailingPicker::class)
            ->call('select', 'depart', $this->out->id, $cabin->id)->assertHasErrors('depart')
            ->call('select', 'depart', $this->out->id, $this->economy->id)->assertHasNoErrors();
    }

    public function test_exactly_the_last_seats_can_be_booked(): void
    {
        $this->otherBooking($this->out, 2);
        $this->reachPayment(party: 2);

        $this->pay()->assertRedirect(route('booking.otc'));
        $this->assertSame(0, Schedules::seatsLeft(Schedules::with('ferries.fares')->findMany([$this->out->id]))[$this->out->id]['Economy']);
    }

    public function test_a_sailing_that_was_cancelled_or_has_left_cannot_be_paid_for(): void
    {
        $this->reachPayment();

        foreach (['Canceled', 'Completed'] as $status) {
            $this->out->update(['schedule_status' => $status]);
            $this->pay()->assertRedirect(route('booking.schedule.show'))->assertSessionHas('error');
            $this->get('/booking/passenger')->assertRedirect(route('booking.schedule.show'));
            $this->get('/booking/payment')->assertRedirect(route('booking.schedule.show'));
        }

        $this->out->update(['schedule_status' => 'In Progress']);
        Carbon::setTestNow(Carbon::parse('2026-12-26 08:00', 'Asia/Manila'));
        $this->pay()->assertRedirect(route('booking.schedule.show'))->assertSessionHas('error');

        $this->assertNothingSaved();
    }

    public function test_a_new_try_after_a_cancelled_checkout_does_not_count_against_itself(): void
    {
        $this->reachPayment(party: 4); // the whole class
        $this->pay('gcash')->assertRedirectContains('/pay/cs_');
        $first = session('checkout_id');

        // The customer's own hold does not lock them out of the sailing either
        Livewire::test(SailingPicker::class)->call('select', 'depart', $this->out->id, $this->economy->id)->assertHasNoErrors();

        $this->pay('gcash')->assertRedirectContains('/pay/cs_');
        $this->assertNull(PaymentGateway::retrieve($first)); // the replaced attempt cannot be paid any more
        $this->assertNotNull(PaymentGateway::retrieve(session('checkout_id')));

        $this->pay('counter')->assertRedirect(route('booking.otc'));
        $this->assertSame([1, 1, 4, 1], [Booking::count(), Payment::count(), Passenger::count(), ContactPerson::count()]);
        $this->assertSame('Otc', Payment::sole()->payment_method);
    }

    public function test_a_failed_new_try_keeps_the_earlier_attempt(): void
    {
        $this->reachPayment();
        $this->pay('gcash')->assertRedirectContains('/pay/');
        $reference = Booking::sole()->reference_number;

        $this->out->update(['schedule_status' => 'Canceled']);
        $this->pay('gcash')->assertRedirect(route('booking.schedule.show'));

        $this->assertSame($reference, Booking::sole()->reference_number);
        $this->assertNotNull(PaymentGateway::retrieve(session('checkout_id')));
    }

    // 2. Nothing the browser sends sets a price, a class, a party or a date

    public function test_search_refuses_impossible_trips(): void
    {
        foreach ([
            [['destination' => self::ZAM], 'destination'],
            [['origin' => 'Atlantis Port'], 'origin'],
            [['origin' => [self::ZAM]], 'origin'],
            [['type' => 'Free Trip'], 'type'],
            [['depart_date' => '2026-12-24'], 'depart_date'],
            [['type' => 'Round Trip'], 'return_date'],
            [['type' => 'Round Trip', 'return_date' => '2026-12-25'], 'return_date'],
            [['passenger' => 0], 'passenger'],
            [['passenger' => -2], 'passenger'],
            [['passenger' => 21], 'passenger'],
            [['passenger' => '1.5'], 'passenger'],
        ] as [$with, $field]) {
            $this->search($with)->assertRedirect('/booking/search')->assertSessionHasErrors($field);
        }

        $this->assertNull(session('passenger'));
    }

    public function test_yesterday_is_judged_by_manila_time(): void
    {
        // Still December 24 in UTC
        Carbon::setTestNow(Carbon::parse('2026-12-25 02:00', 'Asia/Manila'));

        $this->search(['depart_date' => '2026-12-24'])->assertSessionHasErrors('depart_date');
        $this->search(['depart_date' => '2026-12-25'])->assertOk();

        // and a baby born today is not born in the future
        Livewire::test(SailingPicker::class)->call('select', 'depart', $this->out->id, $this->economy->id);
        $this->post('/booking/payment', $this->details(2, ['birthday2' => '2026-12-25']))->assertSessionHasNoErrors();
    }

    public function test_a_one_way_search_drops_the_return_leg_of_an_earlier_round_trip(): void
    {
        $this->reachPayment(round: true);
        $this->search(['return_date' => '2026-12-28'])->assertOk();

        $picker = Livewire::test(SailingPicker::class);
        $picker->call('select', 'depart', $this->out->id, $this->economy->id)->assertHasNoErrors();
        $this->assertNull(session('ret_sched_id'));

        $this->pay()->assertRedirect(route('booking.otc'));
        $this->assertSame($this->out->id, Booking::sole()->schedule_id);
        $this->assertEquals(300, Payment::sole()->payment_amount);

        // A tab still showing the round trip cannot add a return to a one-way trip
        $picker->call('select', 'return', $this->back->id, $this->economy->id)->assertNotFound();
        $this->assertNull(session('ret_sched_id'));
    }

    public function test_a_round_trip_cannot_be_booked_without_its_return(): void
    {
        $this->reachPayment(round: true);
        session()->forget('ret_sched_id');

        $this->pay()->assertRedirect(route('booking.schedule.show'))->assertSessionHas('error', 'Please choose a return sailing.');
        $this->assertNothingSaved();
    }

    public function test_a_choice_left_from_another_search_is_refused(): void
    {
        $this->reachPayment();
        session(['origin' => self::ISA, 'destination' => self::ZAM]); // the route changed, the sailing did not

        $this->pay()->assertRedirect(route('booking.schedule.show'));
        $this->assertNothingSaved();
    }

    public function test_the_party_booked_is_the_party_searched_for(): void
    {
        $this->reachPayment(party: 1);

        // A bigger party in the same session: the details of one passenger are not enough
        $this->search(['passenger' => 3])->assertOk();
        Livewire::test(SailingPicker::class)->call('select', 'depart', $this->out->id, $this->economy->id);
        $this->get('/booking/payment')->assertRedirect(route('booking.passenger.show'));
        $this->pay()->assertRedirect(route('booking.passenger.show'))->assertSessionHas('error');
        $this->post('/booking/payment', $this->details(2))->assertSessionHasErrors(['firstname3', 'birthday3']);

        // Extra passengers in the form are not taken along
        $this->post('/booking/payment', $this->details(5))->assertOk();
        $this->assertCount(3, session('passengers'));
        $this->assertNothingSaved();
    }

    public function test_discounts_and_prices_claimed_by_the_browser_change_nothing(): void
    {
        $this->reachPayment();
        $this->post('/booking/payment', $this->details(2, [
            'discountToggle1' => 'on', 'dis_type1' => 'Senior', 'classification1' => 'PWD', 'classification' => 'PWD',
            'dep_sched_price' => 1, 'passenger' => 1, 'totalDiscount' => 299,
        ]))->assertOk()->assertSee('300.00');

        // The fare is read again when paying, not remembered from an earlier page
        $this->economy->update(['price' => 175]);
        $this->from('/booking/payment')->post('/booking/process', ['payment_method' => 'counter', 'total_amount' => 1, 'dep_total' => 1, 'dep_sched_type' => 'Free'])
            ->assertRedirect(route('booking.otc'));

        $payment = Payment::sole();
        $this->assertEquals([350, 350, 0, 0], [$payment->payment_amount, $payment->depart_total, $payment->discount_total, $payment->service_total]);
        $this->assertSame(['Regular', 'Regular'], Passenger::pluck('discount_type')->all());
        $this->assertSame(['Economy', 'Economy'], Passenger::pluck('accommodation')->all());
    }

    public function test_birthdates_must_be_real_past_days(): void
    {
        $this->reachPayment();

        foreach (['2026-12-26', '1899-12-31', 'yesterday', '2026-02-30', ''] as $birthday) {
            $this->from('/booking/passenger')->post('/booking/payment', $this->details(2, ['birthday2' => $birthday]))
                ->assertRedirect('/booking/passenger')->assertSessionHasErrors('birthday2');
        }
    }

    public function test_an_infant_takes_a_seat_and_pays_like_everyone(): void
    {
        $this->reachPayment();
        $this->post('/booking/payment', $this->details(2, ['birthday2' => '2026-12-01']))->assertOk();
        $this->pay()->assertRedirect(route('booking.otc'));

        $this->assertEquals(300, Payment::sole()->payment_amount);
        $this->assertSame(2, Schedules::seatsLeft(Schedules::with('ferries.fares')->findMany([$this->out->id]))[$this->out->id]['Economy']);
    }

    public function test_a_retired_cargo_rate_is_not_dropped_without_telling_the_customer(): void
    {
        $box = CargoRate::create(['name' => 'Box', 'category' => 'cargo', 'price' => 100]);
        $this->reachPayment(cargo: [$box->id => ['quantity' => 1]]);
        $box->update(['is_active' => false]);

        $this->pay()->assertRedirect('/booking/payment')->assertSessionHasErrors('cargo');
        $this->assertNothingSaved();
        $this->pay()->assertRedirect(route('booking.otc'));
        $this->assertEquals(300, Payment::sole()->payment_amount);
    }

    // 3. Refresh, Back and expired sessions

    public function test_the_sailings_page_survives_a_refresh(): void
    {
        $this->search(['type' => 'Round Trip', 'return_date' => '2026-12-28'])->assertOk();
        Livewire::test(SailingPicker::class)->call('select', 'depart', $this->out->id, $this->economy->id);

        $this->get('/booking/schedule')->assertOk()->assertViewIs('booking.schedule')
            ->assertViewHasAll(['depart_date' => '2026-12-26', 'return_date' => '2026-12-28', 'passenger' => 2, 'trip_type' => 'Round Trip']);
        $this->assertSame($this->out->id, session('dep_sched_id')); // a refresh keeps the choice
    }

    public function test_every_step_sends_an_expired_session_to_the_search(): void
    {
        foreach (['/booking/schedule', '/booking/passenger', '/booking/payment'] as $page) {
            $this->get($page)->assertRedirect(route('booking.search.show'))->assertSessionHas('error');
        }
        $this->post('/booking/payment', $this->details(1))->assertRedirect(route('booking.search.show'))->assertSessionHas('error');
        $this->post('/booking/cargo/remove', ['rate' => 1])->assertRedirect(route('booking.payment.show'));
        $this->pay()->assertRedirect(route('booking.search.show'))->assertSessionHas('error');
        $this->assertNothingSaved();
    }

    public function test_the_picker_leaves_for_the_search_when_the_session_runs_out(): void
    {
        $this->search()->assertOk();
        $picker = Livewire::test(SailingPicker::class)->assertSee('2 passengers');
        session()->flush();

        $picker->call('$refresh')->assertRedirect(route('booking.search.show'))->assertDontSee('0 passengers');
        $picker->call('select', 'depart', $this->out->id, $this->economy->id)->assertRedirect(route('booking.search.show'));
        $picker->call('proceed')->assertRedirect(route('booking.search.show'));
        $this->assertNull(session('dep_sched_id'));
    }

    // 4. Only sailings that are really going are offered

    public function test_cancelled_and_completed_sailings_are_not_offered_anywhere(): void
    {
        foreach (['Canceled', 'Completed'] as $status) {
            Schedules::query()->update(['schedule_status' => $status]);

            $this->assertSame(0, Schedules::upcoming()->count());
            Livewire::test(NextSailings::class)->assertViewHas('sailings', fn ($sailings) => $sailings->isEmpty());
            Livewire::test(TripSearch::class)->set('origin', self::ZAM)->assertSet('origin', ''); // no route to choose
            $this->search()->assertRedirect('/booking/search')->assertSessionHas('error', 'No schedule found for the selected trip.');
        }
    }

    // 5. One trip, one booking, and no ferry full of bookings nobody pays

    public function test_one_address_can_only_hold_two_full_parties_unpaid_at_the_port(): void
    {
        Setting::put(['max_passengers' => 2]); // so 4 places
        $this->economy->update(['seats' => 40]);

        $this->reachPayment(party: 2, round: true); // 2 places on each of 2 sailings
        $this->pay()->assertRedirect(route('booking.otc'));
        $first = Payment::sole();

        // Another browser on the same connection: refused at the counter, nothing saved, free to pay online
        session()->flush();
        $this->reachPayment(party: 1);
        $this->pay()->assertRedirect('/booking/payment')
            ->assertSessionHasErrors(['payment_method' => '4 places booked from this connection are still to be paid at the port, and 4 is the most at one time. Pay for this trip online, or pay for an earlier booking first.']);
        $this->assertSame(1, Payment::count());
        $this->pay('gcash')->assertRedirectContains('/pay/cs_');

        // Someone else is not held back
        session()->flush();
        $this->reachPayment(party: 1);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->pay()->assertRedirect(route('booking.otc'));

        // Paying the earlier booking frees its places
        $first->update(['payment_status' => 'Paid']);
        $first->bookings()->update(['status' => 'Paid']);
        session()->flush();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->reachPayment(party: 1);
        $this->pay()->assertRedirect(route('booking.otc'));
    }

    public function test_checkout_allows_30_submits_an_hour(): void
    {
        for ($i = 0; $i < 31; $i++) {
            Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila')->addSeconds($i * 90)); // never 10 in a minute
            $response = $this->pay();
            $i < 30 ? $response->assertRedirect(route('booking.search.show')) : $response->assertStatus(429);
        }
    }

    public function test_submitting_the_payment_twice_makes_one_booking(): void
    {
        $this->reachPayment();

        $this->pay()->assertRedirect(route('booking.otc'));
        $this->pay()->assertRedirect(route('booking.otc'));
        $this->pay('gcash')->assertRedirect(route('booking.otc')); // nor with another method

        // Overlapping requests: the second still has the session from before the first
        $booking = Booking::sole();
        session()->forget(['payment_id', 'contact_person_id', 'depart_book_id', 'checkout_id']);
        $this->pay()->assertRedirect(route('booking.otc'));

        $this->assertSame($booking->id, Booking::sole()->id);
        $this->assertSame($booking->id, session('depart_book_id'));
        $this->assertSame(1, Payment::count());
        Mail::assertSent(BookingConfirmation::class, 1);

        // Back to the form after the confirmation page, and once more
        $this->get('/booking/otc')->assertOk();
        $this->pay()->assertRedirect(route('booking.otc'));
        $this->assertSame(1, Booking::count());
    }

    public function test_overlapping_online_submits_leave_one_booking_and_one_checkout(): void
    {
        $this->reachPayment();
        $this->pay('gcash');
        $first = session('checkout_id');
        session()->forget(['payment_id', 'depart_book_id', 'checkout_id']);
        $this->pay('gcash')->assertRedirectContains('/pay/');

        $this->assertSame([1, 1], [Booking::count(), Payment::count()]);
        $this->assertNull(PaymentGateway::retrieve($first));

        // Paid, then submitted again from an old tab
        $this->post('/pay/' . session('checkout_id'))->assertRedirect();
        $this->assertSame('Paid', Payment::sole()->payment_status);
        $this->pay('gcash')->assertRedirect(route('booking.online'));
        $this->assertSame(1, Booking::count());
    }

    public function test_the_next_trip_of_the_same_customer_is_a_new_booking(): void
    {
        $this->reachPayment();
        $this->pay()->assertRedirect(route('booking.otc'));
        $this->reachPayment();
        $this->pay()->assertRedirect(route('booking.otc'));

        $this->assertSame(2, Booking::count());
    }
}
