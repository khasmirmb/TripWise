<?php

namespace Tests\Feature;

use App\Livewire\SailingPicker;
use App\Models\DiscountCheck;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Walks the middle of the booking flow (search, choose a sailing, passenger form) and pins
 * what each step leaves in the session, so the pages can be restyled without changing it.
 */
class BookingFlowTest extends TestCase
{
    use RefreshDatabase;

    private const ZAM = 'Zamboanga Port';
    private const ISA = 'Isabela Port';

    private Schedules $out;
    private Schedules $back;
    private Fares $economy;
    private Fares $aircon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila'));

        Ports::create(['name' => self::ZAM, 'location' => 'Zamboanga City']);
        Ports::create(['name' => self::ISA, 'location' => 'Isabela']);

        $ferry = Ferries::factory()->create();
        $this->economy = Fares::create(['ferry_id' => $ferry->id, 'type' => 'Economy', 'price' => 150, 'seats' => 40]);
        $this->aircon = Fares::create(['ferry_id' => $ferry->id, 'type' => 'Aircon', 'price' => 220, 'seats' => 40]);

        $sailing = fn ($from, $to, $date) => Schedules::factory()->create([
            'ferry_id' => $ferry->id, 'departure_port' => $from, 'arrival_port' => $to,
            'departure_date' => $date, 'arrival_date' => $date, 'departure_time' => '08:00:00', 'arrival_time' => '10:00:00',
        ]);
        $this->out = $sailing(self::ZAM, self::ISA, '2026-12-26');
        $this->back = $sailing(self::ISA, self::ZAM, '2026-12-28');
    }

    private function search(array $extra = [])
    {
        return $this->post(route('booking.schedule.show'), $extra + [
            'type' => 'One Way', 'origin' => self::ZAM, 'destination' => self::ISA,
            'depart_date' => '2026-12-26', 'passenger' => 2,
        ]);
    }

    /** Every field the passenger page posts, in page order. */
    private function fieldNames(string $html): array
    {
        preg_match('/<form[^>]*action="' . preg_quote(route('booking.payment.show'), '/') . '"[^>]*method="POST".*?<\/form>/s', $html, $form);
        preg_match_all('/<(?:input|select|textarea)\b[^>]*?\sname="([^"]+)"/', $form[0] ?? '', $names);

        return array_values(array_unique($names[1]));
    }

    private function passengerForm(int $count): array
    {
        $form = ['contact-person' => 'juan dela cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'confirm-email' => 'juan@example.com', 'address' => 'Sta. Catalina, Zamboanga City'];

        for ($x = 1; $x <= $count; $x++) {
            $form += ["firstname{$x}" => "ana{$x}", "middlename{$x}" => $x === 1 ? 'reyes' : '', "lastname{$x}" => 'cruz', "gender{$x}" => $x === 1 ? 'Female' : 'Male', "birthday{$x}" => '1990-01-0' . $x];
        }

        return $form;
    }

    public function test_one_way_search_sailing_and_passenger_form(): void
    {
        $this->search()->assertOk()->assertViewIs('booking.schedule')->assertSeeLivewire('sailing-picker')
            ->assertSee('wire:poll.30s', false)->assertSee('150.00')->assertSee('220.00')
            ->assertSessionHas(['passenger' => 2, 'origin' => self::ZAM, 'destination' => self::ISA, 'trip_type' => 'One Way'])
            ->assertSessionMissing('dep_sched_id');

        $picker = Livewire::test(SailingPicker::class);

        // nothing chosen yet, a fare of another ferry, a sailing of another route: all refused
        $picker->call('proceed')->assertHasErrors('proceed')->assertNoRedirect();
        $picker->call('select', 'depart', $this->back->id, $this->economy->id)->assertHasErrors('depart');
        $picker->call('select', 'depart', $this->out->id, 999)->assertHasErrors('depart');
        $this->assertNull(session('dep_sched_id'));

        $picker->call('select', 'depart', $this->out->id, $this->aircon->id)->assertHasNoErrors();
        $this->assertSame(
            ['dep_sched_id' => $this->out->id, 'dep_sched_type' => 'Aircon', 'dep_sched_price' => 220, 'dep_total' => 440, 'totalDiscount' => 0],
            array_map(fn ($v) => is_numeric($v) ? $v + 0 : $v, session()->only(['dep_sched_id', 'dep_sched_type', 'dep_sched_price', 'dep_total', 'totalDiscount']))
        );
        $this->assertNull(session('ret_sched_id'));

        $picker->call('proceed')->assertHasNoErrors()->assertRedirect(route('booking.passenger.show'));

        $html = $this->get(route('booking.passenger.show'))->assertOk()->assertViewIs('booking.passenger')->getContent();
        $this->assertSame([
            '_token', 'contact-person', 'phone', 'email', 'confirm-email', 'address',
            'firstname1', 'middlename1', 'lastname1', 'gender1', 'birthday1', 'fare_type1',
            'firstname2', 'middlename2', 'lastname2', 'gender2', 'birthday2', 'fare_type2',
        ], $this->fieldNames($html));
        $this->assertSame('26 December 2026', session('depart_date'));
        $this->assertNull(session('return_date'));

        // a bad form comes back with the errors and what was typed
        $bad = ['phone' => '123', 'gender2' => 'Other', 'firstname1' => ''] + $this->passengerForm(2);
        $this->from(route('booking.passenger.show'))->post(route('booking.payment.show'), $bad)
            ->assertRedirect(route('booking.passenger.show'))->assertSessionHasErrors(['phone', 'gender2', 'firstname1'])->assertSessionMissing('passengers');
        $this->get(route('booking.passenger.show'))->assertOk()
            ->assertSee('The first name for passenger 1 field is required.')->assertSee('value="juan@example.com"', false)->assertSee('value="ana2"', false);

        $this->post(route('booking.payment.show'), $this->passengerForm(2))->assertSessionHasNoErrors();
        $this->assertSame([
            ['firstname' => 'Ana1', 'middlename' => 'Reyes', 'lastname' => 'Cruz', 'gender' => 'Female', 'birthday' => '1990-01-01', 'classification' => 'Regular'],
            ['firstname' => 'Ana2', 'middlename' => '', 'lastname' => 'Cruz', 'gender' => 'Male', 'birthday' => '1990-01-02', 'classification' => 'Regular'],
        ], session('passengers'));
        $this->assertSame(['name' => 'Juan dela cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'address' => 'Sta. Catalina, Zamboanga City'], session('contactPerson'));

        // Going back from payment shows what was entered
        $this->get(route('booking.passenger.show'))->assertOk()
            ->assertSee('value="Juan dela cruz"', false)->assertSee('value="Ana2"', false)->assertSee('value="1990-01-02"', false);
    }

    public function test_round_trip_needs_both_legs_and_a_return_after_arrival(): void
    {
        $this->search(['type' => 'Round Trip', 'return_date' => '2026-12-27', 'passenger' => 1])->assertOk()
            ->assertSessionHas('trip_type', 'Round Trip')->assertSee('Return');

        $picker = Livewire::test(SailingPicker::class);

        $picker->call('select', 'depart', $this->out->id, $this->economy->id)->assertHasNoErrors();
        $picker->call('proceed')->assertHasErrors('proceed')->assertNoRedirect(); // no return sailing yet
        $picker->call('select', 'return', $this->out->id, $this->economy->id)->assertHasErrors('return'); // wrong direction

        $picker->call('select', 'return', $this->back->id, $this->aircon->id)->assertHasNoErrors();
        $this->assertEquals(
            ['dep_sched_id' => $this->out->id, 'dep_sched_type' => 'Economy', 'dep_sched_price' => 150, 'dep_total' => 150,
                'ret_sched_id' => $this->back->id, 'ret_sched_type' => 'Aircon', 'ret_sched_price' => 220, 'ret_total' => 220, 'totalDiscount' => 0],
            session()->only(['dep_sched_id', 'dep_sched_type', 'dep_sched_price', 'dep_total', 'ret_sched_id', 'ret_sched_type', 'ret_sched_price', 'ret_total', 'totalDiscount'])
        );

        // a return that leaves before the departure sailing has arrived is refused
        $this->back->update(['departure_date' => '2026-12-26', 'arrival_date' => '2026-12-26', 'departure_time' => '09:00:00', 'arrival_time' => '11:00:00']);
        $picker->call('proceed')->assertHasErrors('proceed')->assertNoRedirect();
        $this->back->update(['departure_date' => '2026-12-28', 'arrival_date' => '2026-12-28']);

        $picker->call('proceed')->assertHasNoErrors()->assertRedirect(route('booking.passenger.show'));

        $html = $this->get(route('booking.passenger.show'))->assertOk()->getContent();
        $this->assertSame(['_token', 'contact-person', 'phone', 'email', 'confirm-email', 'address', 'firstname1', 'middlename1', 'lastname1', 'gender1', 'birthday1', 'fare_type1'], $this->fieldNames($html));
        $this->assertSame('28 December 2026', session('return_date'));

        $this->post(route('booking.payment.show'), $this->passengerForm(1))->assertSessionHasNoErrors();
        $this->assertCount(1, session('passengers'));
    }

    public function test_a_party_too_big_for_a_class_cannot_take_it(): void
    {
        $this->economy->update(['seats' => 1]);
        $this->search();

        Livewire::test(SailingPicker::class)
            ->call('select', 'depart', $this->out->id, $this->economy->id)->assertHasErrors('depart');

        $this->assertNull(session('dep_sched_id'));
    }

    public function test_a_day_without_a_sailing_for_the_party_cannot_be_chosen(): void
    {
        $later = $this->out->replicate();
        $later->fill(['departure_date' => '2026-12-29', 'arrival_date' => '2026-12-29'])->save();
        $this->search();

        $day = fn ($html, $label) => preg_match('/<button[^>]*aria-label="' . $label . '[^"]*"[^>]*>/', $html, $tag) ? $tag[0] : null;
        $picker = Livewire::test(SailingPicker::class);

        $this->assertStringContainsString('disabled', $day($picker->html(), 'Sunday, December 27, 2026, no sailings'));
        $this->assertDoesNotMatchRegularExpression('/\sdisabled[\s>=]/', $day($picker->html(), 'Tuesday, December 29, 2026, from ₱ 150, 1 sailing'));

        // An empty day, a day outside the list and nonsense leave the day on screen as it was
        $picker->call('showDay', 'depart', '2026-12-29')->assertSet('day.depart', '2026-12-29')->assertSee('Tuesday, December 29</h3>', false);
        foreach (['2026-12-27', '2027-06-01', 'tomorrow'] as $date) {
            $picker->call('showDay', 'depart', $date)->assertSet('day.depart', '2026-12-29');
        }

        // Back on the page with a sailing chosen, its day is the one on screen
        $picker->call('select', 'depart', $later->id, $this->economy->id)->assertHasNoErrors();
        Livewire::test(SailingPicker::class)->assertSee('Tuesday, December 29</h3>', false);

        // The ferry sails with a seat in each class: room for two who sit apart, none once one is gone
        Fares::query()->update(['seats' => 1]);
        $picker->call('$refresh');
        $this->assertDoesNotMatchRegularExpression('/\sdisabled[\s>=]/', $day($picker->html(), 'Saturday, December 26, 2026, from'));
        $this->aircon->update(['seats' => 0]);
        $picker->call('showDay', 'depart', '2026-12-26')->assertSet('day.depart', '2026-12-29');
        $this->assertStringContainsString('disabled', $day($picker->html(), 'Saturday, December 26, 2026, no room for 2'));
    }

    public function test_a_party_can_mix_classes_one_way(): void
    {
        Mail::fake();
        $this->search();
        $economy = ['depart', $this->out->id, $this->economy->id];
        $aircon = ['depart', $this->out->id, $this->aircon->id];
        $picker = Livewire::test(SailingPicker::class);

        // One place chosen: said plainly, and no way on
        $picker->call('step', ...[...$economy, true])->assertHasNoErrors()->assertSee('1 passenger is still without a class')->assertDontSee('Continue to passengers');
        $picker->call('proceed')->assertHasErrors('proceed')->assertNoRedirect();
        $this->get(route('booking.passenger.show'))->assertRedirect(route('booking.schedule.show'));

        $picker->call('step', ...[...$aircon, true])->assertSee('1 Economy and 1 Aircon')->assertSee('₱ 370.00')->assertSee('Continue to passengers');
        $this->assertSame(['Economy', 'Aircon'], session('dep_classes'));

        // Never more than the party: one more in a class moves someone over, and the card itself takes everybody
        $picker->call('step', ...[...$aircon, true]);
        $this->assertSame([null, 'Aircon'], [session('dep_classes'), session('dep_sched_type')]);
        $picker->call('step', ...[...$aircon, true])->call('step', ...[...$economy, false]);
        $this->assertEquals(440, session('dep_total'));
        $picker->call('step', ...[...$aircon, false])->call('step', ...[...$aircon, false]);
        $this->assertNull(session('dep_sched_id'));
        $picker->call('select', ...$economy)->call('step', ...[...$aircon, true])->call('proceed')->assertRedirect(route('booking.passenger.show'));

        $this->assertContains('class_dep2', $this->fieldNames($this->get(route('booking.passenger.show'))->assertOk()->getContent()));

        // Two in Aircon when one was chosen, or a class that is not on the trip: refused
        $form = $this->passengerForm(2);
        $post = fn (array $with) => $this->from(route('booking.passenger.show'))->post(route('booking.payment.show'), $with + $form);
        $post(['class_dep1' => 'Aircon', 'class_dep2' => 'Aircon'])->assertSessionHasErrors('class_dep1');
        $post(['class_dep1' => 'Economy', 'class_dep2' => 'Free'])->assertSessionHasErrors('class_dep2');
        $this->assertNull(session('passengers'));

        // The two swap
        $post(['class_dep1' => 'Aircon', 'class_dep2' => 'Economy'])->assertOk()->assertSee('1 Aircon, 1 Economy')->assertSee('₱ 370.00');
        $this->post('/booking/process', ['payment_method' => 'counter'])->assertRedirect(route('booking.otc'));

        $this->assertSame(['Aircon', 'Economy'], Passenger::orderBy('id')->pluck('accommodation')->all());
        $this->assertEquals([370, 370], [Payment::sole()->depart_total, Payment::sole()->payment_amount]);
        $this->assertSame(['Economy' => 39, 'Aircon' => 39], Schedules::seatsLeft(collect([$this->out->load('ferries.fares')]))[$this->out->id]);
        $this->get('/booking/otc')->assertOk()->assertSee('Aircon')->assertSee('Economy');
    }

    public function test_a_round_trip_with_other_classes_per_leg_discounts_each_persons_own_fare(): void
    {
        Mail::fake();
        $this->search(['type' => 'Round Trip', 'return_date' => '2026-12-27']);
        Livewire::test(SailingPicker::class)
            ->call('step', 'depart', $this->out->id, $this->economy->id, true)->assertSet('stage', 'depart')
            ->call('step', 'depart', $this->out->id, $this->aircon->id, true)->assertSet('stage', 'return')
            ->call('select', 'return', $this->back->id, $this->economy->id)
            ->call('proceed')->assertRedirect(route('booking.passenger.show'));

        $fields = $this->fieldNames($this->get(route('booking.passenger.show'))->assertOk()->getContent());
        $this->assertContains('class_dep1', $fields);
        $this->assertNotContains('class_ret1', $fields);

        // The PWD sits in Aircon going out and in Economy coming back: 20% off 220 and off 150
        DiscountCheck::fake(1, 'PWD', 'ana1', 'cruz');
        $this->post(route('booking.payment.show'), ['fare_type1' => 'PWD', 'class_dep1' => 'Aircon', 'class_dep2' => 'Economy'] + $this->passengerForm(2))
            ->assertOk()->assertSeeInOrder(['PWD, Ana1 C., 20% off', '- ₱ 74.00'])->assertSee('Departure: Aircon, Return: Economy');
        $this->post('/booking/process', ['payment_method' => 'gcash'])->assertRedirectContains('/pay/');

        $payment = Payment::sole();
        $this->assertEquals([370, 300, 74], [$payment->depart_total, $payment->return_total, $payment->discount_total]);
        $this->assertSame(['PWD, Ana1 C., 20% off' => 74.0], $payment->discountLines());
        $this->assertSame(['Aircon', 'Economy', 'Economy', 'Economy'], Passenger::orderBy('id')->pluck('accommodation')->all());
        $this->assertEquals(74, DiscountCheck::sole()->amount);
    }

    public function test_a_mixed_party_needs_a_seat_in_every_class_it_picked(): void
    {
        $this->aircon->update(['seats' => 1]);
        $this->search(['passenger' => 3]);
        $picker = Livewire::test(SailingPicker::class);
        $picker->call('step', 'depart', $this->out->id, $this->aircon->id, true)->assertHasNoErrors();
        $picker->call('step', 'depart', $this->out->id, $this->aircon->id, true)->assertHasErrors('depart');
        $picker->call('step', 'depart', $this->out->id, $this->economy->id, true)->call('step', 'depart', $this->out->id, $this->economy->id, true)->call('proceed')->assertHasNoErrors();
        $this->post(route('booking.payment.show'), $this->passengerForm(3))->assertOk();

        // The last Aircon seat goes while they are typing
        $this->aircon->update(['seats' => 0]);
        Livewire::test(SailingPicker::class)->assertSee('Aircon on the 8:00 AM sailing is now sold out')->call('proceed')->assertHasErrors('proceed');
        $this->post('/booking/process', ['payment_method' => 'counter'])->assertRedirect(route('booking.schedule.show'))
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'no Aircon seats left'));
        $this->assertSame(0, Payment::count() + Passenger::count());
    }

    public function test_demo_gateway_page_renders_for_every_method(): void
    {
        foreach (PaymentGateway::METHODS as $method) {
            $checkout = PaymentGateway::checkout(1234.5, $method, ['type' => 'booking', 'payment_id' => 1], 'http://localhost/ok', 'http://localhost/cancelled');

            $this->get(route('gateway.show', $checkout->id))->assertOk()
                ->assertSee('no real money moves', false)->assertSee('1,234.50')->assertSee($checkout->id)
                ->assertSee('action="' . route('gateway.pay', $checkout->id) . '"', false)->assertSee('name="_token"', false)
                ->assertSee('name="stay" value="1"', false)->assertSee('href="http://localhost/cancelled"', false);
        }

        $this->get(route('gateway.show', 'cs_unknown'))->assertNotFound();
    }
}
