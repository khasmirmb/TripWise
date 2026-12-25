<?php

namespace Tests\Feature;

use App\Livewire\WalkInBooking;
use App\Mail\BookingConfirmation;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class WalkInBookingTest extends TestCase
{
    use RefreshDatabase;

    private Schedules $sailing;
    private CargoRate $car;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();

        // Two Economy seats, one Aircon seat, deck space for one vehicle
        $ferry = Ferries::factory()->create(['vehicle_capacity' => 1]);
        Fares::create(['ferry_id' => $ferry->id, 'type' => 'Economy', 'price' => 200, 'seats' => 2]);
        Fares::create(['ferry_id' => $ferry->id, 'type' => 'Aircon', 'price' => 300, 'seats' => 1]);
        $this->sailing = Schedules::factory()->create(['ferry_id' => $ferry->id, 'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Isabela Port', 'departure_date' => now('Asia/Manila')->addDays(2)->toDateString()]);
        $this->car = CargoRate::create(['name' => 'Car / sedan', 'category' => 'vehicle', 'price' => 1500]);
    }

    private function counter(int $role = 2): Testable
    {
        return Livewire::actingAs(User::factory()->create(['type' => $role]))->test(WalkInBooking::class);
    }

    /** One adult in $class, everything filled in but the payment. */
    private function filled(string $class = 'Aircon', int $role = 2): Testable
    {
        return $this->counter($role)
            ->call('choose', $this->sailing->id, $class)
            ->set('party.0.first', 'ana')->set('party.0.last', 'cruz')
            ->set('party.0.birthday', '03/25/1990')->set('party.0.gender', 'Female')
            ->set('contact.phone', '09171234567')->set('contact.address', 'isabela city');
    }

    public function test_the_page_opens_for_a_ticketing_agent_only_with_the_bookings_ability(): void
    {
        $this->actingAs(User::factory()->create(['type' => 2]))->get(route('admin.booking.add'))
            ->assertOk()->assertSee('Sell a ticket')->assertSee('Isabela')->assertSee('1 of 1 seats left');

        $this->actingAs(User::factory()->create(['type' => 3]))->get(route('admin.booking.add'))->assertForbidden();
        $this->counter(3)->assertForbidden();
    }

    public function test_sells_the_last_seat_once_and_refuses_the_next(): void
    {
        $second = $this->filled(); // opened while the seat was still free

        $first = $this->filled()->assertSee('Save and take payment')->call('sell', true)->assertHasNoErrors();
        $booking = Booking::with('payment', 'contactPerson', 'passengers')->sole();
        $first->assertRedirect(route('admin.record.payment', ['collect' => $booking->reference_number]));

        $second->call('sell', true)->assertHasErrors('scheduleId')->assertNoRedirect()->assertSee('Aircon is sold out');

        // Unpaid until the cashier screen has the money
        $this->assertSame(['Pending', 'Pending', 'Otc'], [$booking->status, $booking->payment->payment_status, $booking->payment->payment_method]);
        $this->assertEquals(300, $booking->payment->payment_amount);
        $this->assertSame('Ana Cruz', $booking->contactPerson->name);
        $this->assertSame('1990-03-25', $booking->passengers[0]->birthdate);
        $this->assertSame(1, Payment::count());
        Mail::assertNothingSent(); // no email address was given
    }

    public function test_selling_twice_from_one_window_makes_one_booking_and_next_starts_clean(): void
    {
        $this->filled('Economy')->set('contact.email', 'ana@example.com')
            ->call('sell')->assertNoRedirect()->call('sell')
            ->assertSee(Booking::sole()->reference_number)->assertSee('Choose seats')->assertSee('Print compact')->assertSee('Print full colour')->assertSee('Next customer')
            ->call('next')->assertSet('soldId', null)->assertSet('party.0.first', '')
            ->assertSet('scheduleId', $this->sailing->id)->assertSet('party.0.class', 'Economy');

        // The last Aircon seat: nothing is left to keep selected for the next customer
        $this->filled()->call('sell')->call('next')->assertSet('scheduleId', null)->assertSet('party.0.class', '');

        $this->assertSame(2, Booking::count());
        Mail::assertSent(BookingConfirmation::class, 1);
    }

    public function test_mixed_classes_and_discounts_are_priced_from_the_database(): void
    {
        // The browser cannot name a price, a total or the finished booking
        $counter = $this->filled('Economy')->set('party.0.price', 1)->set('party.0.discount', 'Senior')
            ->call('addPassenger')
            ->set('party.1.first', 'Ben')->set('party.1.last', 'Cruz')->set('party.1.birthday', '01/02/2005')->set('party.1.gender', 'Male')
            ->set('party.1.class', 'Aircon')->set('party.1.discount', 'Student')
            ->set("cargo.{$this->car->id}", ['quantity' => 1, 'details' => 'ABC 1234', 'price' => 1, 'unit_price' => 1]);

        // 200 - 20% + 300 - 10% + 1500 = 1930, each discount on its own passenger's line
        $counter->assertSee(['Senior citizen discount', '- ₱ 40.00', 'Student discount', '- ₱ 30.00']);

        // Born in 1990 is too young for the senior fare, whatever the cashier taps
        $counter->call('sell', true)->assertHasErrors('party.0.discount');
        $this->assertSame(0, Payment::count());

        $counter->set('party.0.birthday', '03/25/1950')->call('sell', true)->assertHasNoErrors();

        $payment = Payment::sole();
        $this->assertEquals([1930, 500, 70], [$payment->payment_amount, $payment->depart_total, $payment->discount_total]);
        $this->assertEquals(1500, BookingCargo::sole()->unit_price);
        $this->assertSame(['Senior', 'Student'], Booking::sole()->passengers()->orderBy('id')->pluck('discount_type')->all());
    }

    public function test_made_up_classes_and_discounts_are_refused(): void
    {
        $this->filled('Free ride')->call('sell')->assertHasErrors('scheduleId');
        $this->filled('Economy')->set('party.0.discount', 'Everything')->call('sell')->assertHasErrors('party.0.discount');

        $this->assertSame(0, Booking::count());
    }

    public function test_a_departed_or_cancelled_sailing_is_not_offered_and_not_sold(): void
    {
        $departed = $this->filled('Economy');
        $cancelled = $this->filled('Economy');

        $left = now('Asia/Manila')->subMinute();
        $this->sailing->update(['departure_date' => $left->toDateString(), 'departure_time' => $left->format('H:i:s')]);
        $departed->call('sell')->assertHasErrors('scheduleId');

        $this->sailing->update(['departure_date' => now('Asia/Manila')->addDay()->toDateString(), 'schedule_status' => 'Canceled']);
        $cancelled->call('sell')->assertHasErrors('scheduleId');

        $this->counter()->assertSee('No sailings to sell');
        $this->assertSame(0, Booking::count());
    }

    public function test_vehicles_need_a_plate_and_room_on_the_deck(): void
    {
        $line = "cargo.{$this->car->id}";

        $this->filled('Economy')->set("$line.quantity", 1)->call('sell')->assertHasErrors("$line.details");

        $this->filled('Economy')->set("$line.quantity", 2)->set("$line.details", 'ABC 1234, DEF 5678')            ->call('sell')->assertHasErrors('cargo')->assertSee('The cargo deck has 1 space left');
        $this->assertSame(0, Booking::count());

        $this->filled('Economy')->set("$line.quantity", 1)->set("$line.details", 'ABC 1234')->call('sell')->assertHasNoErrors();
        $this->filled('Economy')->set("$line.quantity", 1)->set("$line.details", 'DEF 5678')            ->call('sell')->assertHasErrors('cargo')->assertSee('The cargo deck is full');
        $this->assertSame(1, BookingCargo::vehiclesOn($this->sailing->id));
    }

    public function test_customer_service_can_hold_a_booking_but_not_take_payment(): void
    {
        $this->filled('Economy', 7)->assertDontSee('Save and take payment')->assertSee('Save, they pay later')
            ->call('sell', true)->assertForbidden();
        $this->assertSame(0, Booking::count());

        $this->filled('Economy', 7)->call('sell')->assertHasNoErrors()->assertSee('Booking held');

        $booking = Booking::with('payment')->sole();
        $this->assertSame(['Pending', 'Pending', null], [$booking->status, $booking->payment->payment_status, $booking->payment->payment_date]);

        // The held seat is gone for the next customer until the 24 hours are over
        $this->assertSame(1, Schedules::seatsLeft(collect([$this->sailing->load('ferries.fares')]))[$this->sailing->id]['Economy']);
    }
}
