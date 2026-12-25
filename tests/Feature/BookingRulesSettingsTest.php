<?php

namespace Tests\Feature;

use App\Livewire\NextSailings;
use App\Livewire\SailingPicker;
use App\Livewire\TripSearch;
use App\Livewire\WalkInBooking;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Fee;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Setting;
use App\Models\User;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** The Booking rules and Payments tabs of Settings, obeyed by the public flow, the server and the counter. */
class BookingRulesSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const ZAM = 'Zamboanga Port';
    private const ISA = 'Isabela Port';

    private Ferries $ferry;
    private Schedules $sailing;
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
        $this->economy = Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Economy', 'price' => 200, 'seats' => 40]);
        $this->sailing = $this->sailing('2026-12-28', '08:00:00');
    }

    private function sailing(string $date, string $time): Schedules
    {
        return Schedules::factory()->create([
            'ferry_id' => $this->ferry->id, 'departure_port' => self::ZAM, 'arrival_port' => self::ISA,
            'departure_date' => $date, 'arrival_date' => $date, 'departure_time' => $time, 'arrival_time' => '23:00:00',
        ])->fresh();
    }

    private function booking(string $method, string $status = 'Pending'): Booking
    {
        $booking = Booking::create([
            'schedule_id' => $this->sailing->id, 'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
            'contact_person_id' => ContactPerson::create(['name' => 'Juan', 'phone' => '09123456789', 'email' => 'juan@example.com', 'address' => 'Jolo'])->id,
            'payment_id' => Payment::create(['payment_amount' => 200, 'depart_total' => 200, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => $method, 'payment_status' => $status])->id,
        ]);
        Passenger::create(['booking_id' => $booking->id, 'first_name' => 'Ana', 'last_name' => 'Cruz', 'birthdate' => '1990-01-01', 'gender' => 'Female', 'accommodation' => 'Economy', 'discount_type' => 'Regular']);

        return $booking->fresh();
    }

    private function holds(Booking $booking): bool
    {
        $holds = Booking::holding()->whereKey($booking->id)->exists();
        $this->assertSame($booking->fresh()->heldUntil()->isFuture(), $holds, 'heldUntil() and holding() disagree');

        return $holds;
    }

    private function search(int $party = 1, ?string $date = null)
    {
        return $this->from('/booking/search')->post('/booking/schedule', [
            'type' => 'One Way', 'origin' => self::ZAM, 'destination' => self::ISA, 'depart_date' => $date ?? $this->sailing->departure_date, 'passenger' => $party,
        ]);
    }

    /** Walk the real pages up to the payment step; the response is the payment page. */
    private function reachPayment()
    {
        $this->search()->assertOk();
        Livewire::test(SailingPicker::class)->call('select', 'depart', $this->sailing->id, $this->economy->id)
            ->call('proceed')->assertHasNoErrors()->assertRedirect(route('booking.passenger.show'));

        return $this->post('/booking/payment', [
            'contact-person' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'confirm-email' => 'juan@example.com', 'address' => 'Zamboanga City',
            'firstname1' => 'Ana', 'lastname1' => 'Cruz', 'gender1' => 'Female', 'birthday1' => '1990-01-01', 'discount1' => 'Regular',
        ])->assertOk()->assertViewIs('booking.payment');
    }

    private function pay(string $method)
    {
        return $this->from('/booking/payment')->post('/booking/process', ['payment_method' => $method]);
    }

    public function test_the_defaults_are_todays_rules_even_before_the_settings_table_exists(): void
    {
        Schema::drop('settings');
        app()->forgetInstance('site-settings');

        $this->assertSame([30, 1440, 20, 0], [Booking::holdMinutes(), Booking::counterHoldMinutes(), Setting::get('max_passengers'), Setting::get('cutoff_minutes')]);
        $this->assertSame(PaymentGateway::METHODS, PaymentGateway::methods());
        $this->assertTrue(PaymentGateway::counterOn());
        $this->assertNull(Setting::lastChange('hold_counter_hours'));

        $counter = $this->booking('Otc');
        $online = $this->booking('Gcash');
        $this->travel(31)->minutes();
        $this->assertSame([true, false], [$this->holds($counter), $this->holds($online)]);

        $this->reachPayment()->assertSee('Over the counter')->assertSee('GCash')->assertSee('Pay within 30 minutes');
    }

    public function test_lengths_of_time_read_naturally(): void
    {
        $this->assertSame(
            ['5 minutes', '30 minutes', '1 hour', '90 minutes', '24 hours', '36 hours', '2 days', '7 days'],
            array_map(Booking::inWords(...), [5, 30, 60, 90, 1440, 2160, 2880, 10080]),
        );
    }

    public function test_the_online_hold_is_the_time_to_pay_and_the_life_of_the_checkout(): void
    {
        Setting::put(['hold_online_minutes' => 60]);
        $this->reachPayment()->assertSee('Pay within 1 hour');
        $this->pay('gcash')->assertRedirect();
        $booking = Booking::sole();
        $checkout = session('checkout_id');

        $this->travel(59)->minutes();
        $this->assertTrue($this->holds($booking));
        $this->assertNotNull(PaymentGateway::retrieve($checkout));

        $this->travel(2)->minutes();
        $this->assertFalse($this->holds($booking));
        $this->assertNull(PaymentGateway::retrieve($checkout));
    }

    public function test_a_new_hold_is_for_new_bookings_and_older_ones_keep_what_they_were_promised(): void
    {
        $old = $this->booking('Otc');
        $promised = $old->heldUntil();
        $lapsed = $this->booking('Gcash');

        $this->travel(2)->hours();
        Setting::put(['hold_counter_hours' => 1, 'hold_online_minutes' => 120]);
        $new = $this->booking('Otc');
        $online = $this->booking('Gcash');

        $this->assertTrue($promised->eq($old->fresh()->heldUntil()));
        $this->assertFalse($this->holds($lapsed), 'a longer hold must not bring back a booking whose seats were released');

        $this->travel(61)->minutes();
        $this->assertSame([true, false, true], [$this->holds($old), $this->holds($new), $this->holds($online)]);

        // Saving the same number again is not a change
        Setting::put(['hold_counter_hours' => 1]);
        $this->assertFalse($this->holds($new));

        $this->travelTo($promised->copy()->addMinute());
        $this->assertFalse($this->holds($old));
    }

    public function test_a_hold_typed_wrong_and_put_right_cancels_nobody(): void
    {
        $booking = $this->booking('Otc');
        $this->travel(5)->hours();
        Setting::put(['hold_counter_hours' => 2]);
        $this->travel(1)->minutes();
        Setting::put(['hold_counter_hours' => null]); // back to the default

        $this->artisan('app:expire-bookings');
        $this->assertSame('Pending', $booking->fresh()->status);
        $this->assertTrue($this->holds($booking));
        $this->assertTrue($booking->created_at->copy()->addDay()->eq($booking->fresh()->heldUntil()));
    }

    public function test_the_counter_hold_is_in_the_guide_and_on_the_payment_page(): void
    {
        Setting::put(['hold_counter_hours' => 48]);

        $this->get('/guideline/booking')->assertOk()->assertSee('within 2 days');
        $this->reachPayment()->assertSee('Pay at the port by ' . now('Asia/Manila')->addHours(48)->format('D, M j, g:i A'));
    }

    public function test_the_most_passengers_online_and_at_the_counter(): void
    {
        Setting::put(['max_passengers' => 2]);

        $this->search(3)->assertSessionHasErrors('passenger');
        $this->search(2)->assertOk();
        Livewire::test(TripSearch::class)->set('passengers', 9)->assertSet('passengers', 2);

        Setting::put(['max_passengers' => 30]);
        $this->search(30)->assertOk();

        Setting::put(['max_passengers' => 2]);
        $this->actingAs(User::factory()->create(['type' => 1]));
        Livewire::test(WalkInBooking::class)->call('addPassenger')->call('addPassenger')->call('addPassenger')->assertCount('party', 2);
    }

    public function test_online_booking_stops_before_departure_and_the_counter_does_not(): void
    {
        $this->sailing = $this->sailing('2026-12-25', '14:00:00');
        $this->reachPayment();
        Setting::put(['cutoff_minutes' => 60]);

        $this->travel(59)->minutes();
        $this->assertTrue($this->sailing->isOpenOnline());
        $this->assertTrue(Schedules::openOnline()->whereKey($this->sailing->id)->exists());

        $this->travel(1)->minutes();
        $this->assertFalse($this->sailing->isOpenOnline());
        $this->assertFalse(Schedules::openOnline()->whereKey($this->sailing->id)->exists());
        $this->assertTrue($this->sailing->isOpen());

        // Someone who was already on the payment page
        $this->pay('counter')->assertRedirect(route('booking.schedule.show'))->assertSessionHas('error');
        $this->assertSame(0, Booking::count());
        Livewire::test(SailingPicker::class)->call('select', 'depart', $this->sailing->id, $this->economy->id)->assertHasErrors('depart');
        Livewire::test(NextSailings::class)->assertViewHas('sailings', fn ($sailings) => ! $sailings->contains($this->sailing));

        // The counter still sells it
        $this->actingAs(User::factory()->create(['type' => 1]));
        Livewire::test(WalkInBooking::class)->assertViewHas('sailings', fn ($sailings) => $sailings->contains($this->sailing));
    }

    public function test_a_cut_off_that_reaches_past_midnight(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 23:30', 'Asia/Manila'));
        $soon = $this->sailing('2026-12-26', '00:15:00');
        $later = $this->sailing('2026-12-26', '00:45:00');
        Setting::put(['cutoff_minutes' => 60]);

        $this->assertSame([$later->id, $this->sailing->id], Schedules::openOnline()->pluck('id')->all());
        $this->assertSame([false, true], [$soon->isOpenOnline(), $later->isOpenOnline()]);

        Setting::put(['cutoff_minutes' => 30]);
        $this->assertSame([$soon->id, $later->id, $this->sailing->id], Schedules::openOnline()->pluck('id')->all());
        $this->assertTrue($soon->isOpenOnline());
    }

    public function test_a_way_to_pay_that_is_off_is_not_offered_and_is_refused(): void
    {
        Setting::put(['pay_gcash' => false, 'pay_counter' => false]);

        $page = $this->reachPayment()->assertDontSee('value="gcash"', false)->assertDontSee('value="counter"', false)->assertSee('value="paymaya"', false);
        $page->assertSee('Continue to Maya'); // the first one left is chosen
        $this->get('/guideline/booking')->assertOk()->assertDontSee('GCash')->assertDontSee('Over the counter')->assertSee('Pay online with Maya, GrabPay or a card');
        $this->get('/')->assertOk()->assertDontSee('GCash');

        foreach (['gcash', 'counter'] as $method) {
            $this->pay($method)->assertRedirect('/booking/payment')->assertSessionHasErrors(['payment_method' => 'That way to pay is not available right now. Please choose another one.']);
        }
        $this->assertSame(0, Booking::count());

        $this->pay('paymaya')->assertSessionHasNoErrors();
        $this->assertSame('Paymaya', Payment::sole()->payment_method);
    }

    public function test_a_payment_already_started_still_settles_after_its_method_is_switched_off(): void
    {
        $this->reachPayment();
        $this->pay('gcash');
        $checkout = session('checkout_id');
        Setting::put(['pay_gcash' => false, 'cutoff_minutes' => 1440]);
        $this->sailing->update(['departure_date' => '2026-12-25', 'arrival_date' => '2026-12-25', 'departure_time' => '18:00:00']);

        $this->post("/pay/$checkout");
        $this->assertSame('Paid', Booking::sole()->status);
    }

    public function test_the_charge_of_a_method_is_what_the_customer_pays(): void
    {
        Setting::put(['charge_gcash' => 5]);

        $this->reachPayment()->assertSee('+ 5%');
        $this->pay('gcash');
        $this->assertEquals([10, 210], [Payment::sole()->service_total, Payment::sole()->payment_amount]);
    }

    public function test_rebooking_offers_and_takes_only_what_is_switched_on(): void
    {
        Fee::create(['rebooking_fee' => 100]);
        $to = $this->sailing('2026-12-25', '14:00:00');
        $booking = $this->booking('Gcash', 'Paid');
        $list = route('booking.rebook', [$booking->id, $booking->reference_number, $this->sailing->schedule_number]);
        $summary = fn () => $this->get(route('booking.rebook.payment', [$booking->id, $booking->reference_number, $this->sailing->schedule_number]) . "?schedule={$to->id}");
        $pay = fn (string $method) => $this->from($list)->post(route('booking.rebook.payment-process', [$booking->id, $to->id]), ['payment_method' => $method, 'reference' => $booking->reference_number]);

        Setting::put(['pay_gcash' => false]);
        $summary()->assertOk()->assertDontSee('value="gcash"', false)->assertSee('value="paymaya"', false)->assertSee('Continue to Maya');
        $pay('gcash')->assertSessionHasErrors('payment_method');

        // Inside the cut-off the sailing is no longer offered or taken
        Setting::put(['cutoff_minutes' => 180]);
        $this->get($list)->assertOk()->assertViewHas('sched_list', fn ($sailings) => $sailings->isEmpty());
        $summary()->assertRedirect($list)->assertSessionHas('error');
        $pay('paymaya')->assertSessionHas('error');

        // Only the counter left: the fee cannot be paid online, and the page says where to go
        Setting::put(['cutoff_minutes' => 0, 'pay_paymaya' => false, 'pay_grab_pay' => false, 'pay_card' => false]);
        $this->get($list)->assertOk()->assertSee('Please ask at the port ticket counter');
        $summary()->assertRedirect($list)->assertSessionHas('error');
        $this->get('/guideline/rebooking')->assertOk();
        $this->reachPayment()->assertSee('Confirm booking');
    }
}
