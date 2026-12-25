<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmation;
use App\Mail\ReturnBookingConfirmation;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\User;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CargoBookingTest extends TestCase
{
    use RefreshDatabase;

    private Ferries $ferry;
    private Schedules $depart;
    private Schedules $return;
    private CargoRate $car;
    private CargoRate $box;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();

        // Fare 200 per passenger, deck space for 3 vehicles
        $this->ferry = Ferries::factory()->create(['vehicle_capacity' => 3]);
        Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Economy', 'price' => 200, 'seats' => 40]);
        $day = fn (int $days) => ['departure_date' => $date = now('Asia/Manila')->addDays($days)->toDateString(), 'arrival_date' => $date];
        $this->depart = Schedules::factory()->create($day(2) + ['ferry_id' => $this->ferry->id, 'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Isabela Port']);
        $this->return = Schedules::factory()->create($day(4) + ['ferry_id' => $this->ferry->id, 'departure_port' => 'Isabela Port', 'arrival_port' => 'Zamboanga Port']);
        $this->car = CargoRate::create(['name' => 'Car / sedan', 'category' => 'vehicle', 'price' => 1500]);
        $this->box = CargoRate::create(['name' => 'Box or parcel', 'category' => 'cargo', 'price' => 150]);
    }

    /** The session as it is when a party of two reaches the payment step. */
    private function trip(array $cargo, bool $round = false): array
    {
        $passenger = fn ($name) => ['firstname' => $name, 'middlename' => 'Reyes', 'lastname' => 'Cruz', 'gender' => 'Female', 'birthday' => '1990-01-01', 'classification' => 'Regular'];

        return [
            'trip_type' => $round ? 'Round Trip' : 'One Way',
            'origin' => 'Zamboanga Port', 'destination' => 'Isabela Port', 'passenger' => 2,
            'depart_date' => '1 January 2027', 'return_date' => $round ? '2 January 2027' : null,
            'dep_sched_id' => $this->depart->id, 'dep_sched_type' => 'Economy', 'dep_sched_price' => 200,
            'ret_sched_id' => $round ? $this->return->id : null, 'ret_sched_type' => $round ? 'Economy' : null, 'ret_sched_price' => $round ? 200 : null,
            'passengers' => [$passenger('Ana'), $passenger('Bea')],
            'contactPerson' => ['name' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'address' => 'Zamboanga City'],
            'cargo' => $cargo,
        ];
    }

    private function carAndBoxes(): array
    {
        return [
            $this->car->id => ['quantity' => 1, 'details' => 'ABC 1234'],
            $this->box->id => ['quantity' => 2, 'details' => null],
        ];
    }

    /** A booking that already holds cargo deck space on a sailing. */
    private function bookingWithCars(Schedules $schedule, int $cars, string $status = 'Pending'): Booking
    {
        $payment = Payment::create([
            'payment_amount' => 1900, 'depart_total' => 400, 'return_total' => 0, 'discount_total' => 0,
            'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => $status,
        ]);
        $contact = ContactPerson::create(['name' => 'Other Buyer', 'phone' => '09123456789', 'email' => 'other@example.com', 'address' => 'Zamboanga']);
        $booking = Booking::create([
            'schedule_id' => $schedule->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id,
            'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
        ]);
        $booking->cargo()->create(['cargo_rate_id' => $this->car->id, 'name' => 'Car / sedan', 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => $cars, 'details' => 'XYZ 999']);

        return $booking;
    }

    private function search(array $cargo)
    {
        return $this->from('/booking/search')->post('/booking/schedule', [
            'type' => 'One Way', 'origin' => 'Zamboanga Port', 'destination' => 'Isabela Port',
            'depart_date' => now('Asia/Manila')->toDateString(), 'passenger' => 2, 'cargo' => $cargo,
        ]);
    }

    public function test_search_form_offers_the_rates_and_stores_a_valid_selection(): void
    {
        Ports::factory()->create(['name' => 'Zamboanga Port']);
        Ports::factory()->create(['name' => 'Isabela Port']);
        CargoRate::create(['name' => 'Retired rate', 'category' => 'cargo', 'price' => 1, 'is_active' => false]);

        $this->withViewErrors([])->view('booking.partials.cargo-fields')
            ->assertSee('Car / sedan')->assertSee('₱ 1,500.00 per trip')->assertSee('Box or parcel')
            ->assertSee('name="cargo[' . $this->car->id . '][quantity]"', false)
            ->assertSee('name="cargo[' . $this->car->id . '][details]"', false)
            ->assertDontSee('Retired rate');

        // A price sent by the browser is ignored: only quantity and details are kept
        $this->search([
            $this->car->id => ['quantity' => 1, 'details' => 'ABC 1234', 'price' => 1, 'unit_price' => 1],
            $this->box->id => ['quantity' => 2, 'details' => ''],
        ])->assertOk();

        $this->assertSame($this->carAndBoxes(), session('cargo'));

        // Searching again without cargo drops the earlier selection
        $this->search([$this->box->id => ['quantity' => 0]])->assertOk();
        $this->assertSame([], session('cargo'));
    }

    public function test_search_rejects_a_missing_plate_number_and_quantities_over_the_limits(): void
    {
        Ports::factory()->create(['name' => 'Zamboanga Port']);
        Ports::factory()->create(['name' => 'Isabela Port']);
        $sack = CargoRate::create(['name' => 'Sack', 'category' => 'cargo', 'price' => 200]);
        $retired = CargoRate::create(['name' => 'Retired rate', 'category' => 'cargo', 'price' => 1, 'is_active' => false]);

        $this->search([$this->car->id => ['quantity' => 1, 'details' => '']])
            ->assertSessionHasErrors("cargo.{$this->car->id}.details");

        $this->search([$this->box->id => ['quantity' => 6]])
            ->assertSessionHasErrors("cargo.{$this->box->id}.quantity");

        // 5 + 5 + 1 = 11 items, each line within its own limit
        $this->search([
            $this->car->id => ['quantity' => 5, 'details' => 'ABC 1234'],
            $this->box->id => ['quantity' => 5],
            $sack->id => ['quantity' => 1],
        ])->assertSessionHasErrors('cargo');

        $this->search([$retired->id => ['quantity' => 1]])->assertSessionHasErrors('cargo');
        $this->search([999 => ['quantity' => 1]])->assertSessionHasErrors('cargo');
        // A key the database would match to a real rate, but the price lookup would not
        $this->search(['0' . $this->box->id => ['quantity' => 1]])->assertSessionHasErrors('cargo');
        $this->search([$this->box->id => ['quantity' => -1]])->assertSessionHasErrors("cargo.{$this->box->id}.quantity");

        // The form comes back open with what was typed and the message next to the field
        $this->withViewErrors(["cargo.{$this->car->id}.details" => 'Enter the plate number for: Car / sedan.'])
            ->view('booking.partials.cargo-fields')
            ->assertSee('Enter the plate number for: Car / sedan.');
    }

    public function test_one_way_totals_bookings_and_every_page_that_lists_cargo(): void
    {
        // 2 passengers x 200 + 1 car x 1500 + 2 boxes x 150 = 2200
        $this->withSession($this->trip($this->carAndBoxes()))->get('/booking/payment')->assertOk()
            ->assertSee('Vehicles and cargo')->assertSee('Car / sedan')->assertSee('ABC 1234')->assertSee('Box or parcel')
            ->assertSee('₱ 1,800.00')->assertSee('₱ 2,200.00');

        // Amounts posted with the form change nothing: everything is priced from the database
        $this->post('/booking/process', [
            'payment_method' => 'counter', 'amount' => 1, 'cargo_total' => 1,
            'cargo' => [$this->car->id => ['quantity' => 1, 'unit_price' => 1]],
        ])->assertRedirect(route('booking.otc'));

        $booking = Booking::with('cargo', 'payment')->sole();
        $this->assertEquals(2200, $booking->payment->payment_amount);
        $this->assertEquals(0, $booking->payment->service_total);
        $this->assertSame(
            [['Car / sedan', 'vehicle', 1500.0, 1, 'ABC 1234'], ['Box or parcel', 'cargo', 150.0, 2, null]],
            $booking->cargo->map(fn ($line) => [$line->name, $line->category, (float) $line->unit_price, (int) $line->quantity, $line->details])->all()
        );

        // Confirmation page
        $this->get('/booking/otc')->assertOk()->assertSee('Car / sedan')->assertSee('ABC 1234')->assertSee('₱ 1,500.00');
        $this->assertNull(session('cargo'));

        // Confirmation email
        Mail::assertSent(BookingConfirmation::class);
        (new BookingConfirmation($booking))->assertSeeInHtml('Car / sedan')->assertSeeInHtml('ABC 1234');

        // Manage booking
        $this->post('/booking/manage/find', ['booking_reference' => $booking->reference_number, 'email' => 'juan@example.com'])
            ->assertOk()->assertSee('Vehicles and cargo')->assertSee('Box or parcel');

        // Ticket: the real route builds the PDF, the view itself is checked for the lines
        $this->get(route('generate.pdf', ['booking' => $booking->id, 'reference' => $booking->reference_number]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $schedule = $booking->schedule;
        $schedule->name = $this->ferry->name;
        $this->view('components.generate-pdf', [
            'barcode' => '', 'payment' => $booking->payment, 'contactPerson' => $booking->contactPerson,
            'booking' => $booking, 'schedule' => $schedule, 'passengers' => $booking->passengers,
        ])->assertSee('Vehicles and Cargo')->assertSee('ABC 1234')->assertSee('PHP 1,800.00');

        // A later price change does not rewrite the booking
        $this->car->update(['price' => 9999]);
        $this->assertEquals(1500, $booking->cargo()->first()->unit_price);
    }

    public function test_round_trip_charges_cargo_on_both_legs_and_the_gateway_amount_includes_it(): void
    {
        $car = [$this->car->id => ['quantity' => 1, 'details' => 'ABC 1234']];

        // Fares 2 legs x 2 passengers x 200 = 800, car both ways = 3000
        $this->withSession($this->trip($car, round: true))->get('/booking/payment')->assertOk()
            ->assertSee('charged on both the departure and the return')->assertSee('₱ 3,000.00')->assertSee('₱ 3,800.00');

        $this->post('/booking/process', ['payment_method' => 'gcash'])->assertRedirect();

        // Coming back from a cancelled checkout and trying again replaces the attempt, cargo included
        $this->post('/booking/process', ['payment_method' => 'gcash'])->assertRedirect();

        $payment = Payment::sole();
        $this->assertEquals(95, $payment->service_total); // 2.5% of 3800
        $this->assertEquals(3895, $payment->payment_amount);
        $this->assertEquals(3895, PaymentGateway::retrieve(session('checkout_id'))->amount);

        $this->assertSame(2, Booking::count());
        $this->assertSame(2, BookingCargo::count());
        $this->assertEqualsCanonicalizing(
            [$this->depart->id, $this->return->id],
            BookingCargo::with('booking')->get()->map(fn ($line) => $line->booking->schedule_id)->all()
        );

        // Paying on the demo gateway still settles both legs
        $this->post('/pay/' . session('checkout_id'))->assertRedirect(route('booking.success'));
        $this->get('/booking/success')->assertRedirect(route('booking.online'));

        $this->assertSame(['Paid', 'Paid'], Booking::orderBy('id')->pluck('status')->all());
        $this->assertSame('Paid', $payment->fresh()->payment_status);

        Mail::assertSent(ReturnBookingConfirmation::class);
        (new ReturnBookingConfirmation(Booking::orderByDesc('id')->first()))->assertSeeInHtml('Car / sedan');
    }

    public function test_a_full_vehicle_deck_rejects_the_booking(): void
    {
        $existing = $this->bookingWithCars($this->depart, 2); // 2 of 3 spaces taken, not paid yet

        $twoCars = [$this->car->id => ['quantity' => 2, 'details' => 'ABC 1234, DEF 5678']];

        $this->withSession($this->trip($twoCars))->from('/booking/payment')
            ->post('/booking/process', ['payment_method' => 'counter'])
            ->assertRedirect('/booking/payment')->assertSessionHasErrors('cargo');

        // Nothing of the rejected booking was kept
        $this->assertSame(1, Booking::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, BookingCargo::count());

        // The message reaches the customer on the payment page
        $this->get('/booking/payment')->assertOk()->assertSee('The cargo deck has 1 space left; these 2 vehicles need 2.');

        // One car still fits; boxes never use deck space
        $this->withSession(['cargo' => [$this->car->id => ['quantity' => 1, 'details' => 'ABC 1234'], $this->box->id => ['quantity' => 5, 'details' => null]]])
            ->post('/booking/process', ['payment_method' => 'counter'])->assertRedirect(route('booking.otc'));
        $this->assertSame(3, BookingCargo::vehiclesOn($this->depart->id));

        // A cancelled booking gives its space back
        $existing->update(['status' => 'Canceled']);
        $this->assertSame(1, BookingCargo::vehiclesOn($this->depart->id));
    }

    public function test_rebooking_keeps_the_cargo_and_needs_deck_space_on_the_new_sailing(): void
    {
        $booking = $this->bookingWithCars($this->depart, 1, 'Paid');
        $full = Schedules::factory()->create(['ferry_id' => $this->ferry->id, 'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Isabela Port']);
        $free = Schedules::factory()->create(['ferry_id' => $this->ferry->id, 'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Isabela Port']);
        $this->bookingWithCars($full, 3, 'Paid');

        $rebook = fn (Schedules $to) => $this->from('/booking/manage')->post(
            route('booking.rebook.payment-process', ['booking' => $booking->id, 'schedule' => $to->id]),
            ['payment_method' => 'gcash', 'reference' => $booking->reference_number]
        );

        $rebook($full)->assertRedirect('/booking/manage')->assertSessionHas('error', 'Your vehicles or cargo do not fit on that sailing. The cargo deck is full. Please choose another sailing.');

        $rebook($free)->assertRedirect();
        $this->post('/pay/' . session('checkout_id'))->assertRedirect(route('booking.rebook.success'));

        // The booking moved; its cargo row went with it, price untouched
        $this->assertSame($free->id, $booking->fresh()->schedule_id);
        $this->assertSame(1, BookingCargo::vehiclesOn($free->id));
        $this->assertSame(0, BookingCargo::vehiclesOn($this->depart->id));
        $this->assertEquals(1500, $booking->cargo()->sole()->unit_price);
    }

    public function test_a_line_can_be_removed_on_the_payment_page(): void
    {
        $this->withSession($this->trip($this->carAndBoxes()))
            ->post('/booking/cargo/remove', ['rate' => $this->car->id])
            ->assertRedirect(route('booking.payment.show'));

        $this->assertSame([$this->box->id => ['quantity' => 2, 'details' => null]], session('cargo'));

        // 2 passengers x 200 + 2 boxes x 150
        $this->get('/booking/payment')->assertOk()->assertDontSee('Car / sedan')->assertSee('Box or parcel')->assertSee('₱ 700.00');
    }

    public function test_back_office_shows_cargo_and_manages_rates_and_deck_capacity(): void
    {
        $this->bookingWithCars($this->depart, 2);
        $this->actingAs(User::factory()->create(['type' => 1]));

        // Booking detail (the preview dialog of the bookings table)
        $this->get('/admin/bookings')->assertOk()->assertSee('Vehicles and cargo')->assertSee('Car / sedan')->assertSee('XYZ 999');

        // Settings: list, add, edit, switch off
        $this->get('/admin/settings/rates')->assertOk()->assertSee('Vehicle and cargo rates')->assertSee('Car / sedan')->assertSee('₱ 1,500.00');

        $this->post(route('admin.cargo-rate.add'), ['name' => 'Motorcycle', 'category' => 'vehicle', 'price' => 350])->assertSessionHas('success');
        $this->assertDatabaseHas('cargo_rates', ['name' => 'Motorcycle', 'category' => 'vehicle', 'price' => 350, 'is_active' => true]);

        $this->post(route('admin.cargo-rate.edit'), ['id' => $this->car->id, 'name' => 'Sedan', 'price' => 1750])->assertSessionHas('success');
        $this->assertDatabaseHas('cargo_rates', ['id' => $this->car->id, 'name' => 'Sedan', 'price' => 1750, 'is_active' => false]);

        $this->from('/admin/settings')->post(route('admin.cargo-rate.add'), ['name' => '', 'category' => 'boat', 'price' => -1])
            ->assertSessionHasErrorsIn('cargoRate', ['name', 'category', 'price']);

        // Ferry: cargo deck capacity
        $this->get(route('admin.ferry.edit', $this->ferry->id))->assertOk()->assertSee('Vehicles and cargo')->assertSee('name="vehicle_deck"', false);
        $this->post(route('admin.ferry.edit-process', $this->ferry->id), ['name' => $this->ferry->name, 'vehicle_capacity' => 7])->assertRedirect(route('admin.ferry'));
        $this->assertSame(7, (int) $this->ferry->fresh()->vehicle_capacity);
    }

    /**
     * The owner migrates the real database later: until then nothing may fail on the missing tables.
     * Own process, because CargoRate::ready() remembers a "yes" for the rest of a process.
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_every_page_still_works_before_the_cargo_migration_has_run(): void
    {
        Schema::drop('booking_cargo');
        Schema::drop('cargo_rates');

        $this->assertSame('', trim((string) $this->withViewErrors([])->view('booking.partials.cargo-fields')));

        // A selection left in the session is ignored rather than priced
        $this->withSession($this->trip([1 => ['quantity' => 1, 'details' => 'ABC 1234']]))
            ->get('/booking/payment')->assertOk()->assertDontSee('Vehicles and cargo')->assertSee('₱ 400.00');
        $this->post('/booking/process', ['payment_method' => 'counter'])->assertRedirect(route('booking.otc'));

        $booking = Booking::sole();
        $this->get('/booking/otc')->assertOk();
        $this->post('/booking/manage/find', ['booking_reference' => $booking->reference_number, 'email' => 'juan@example.com'])->assertOk();
        $this->get(route('generate.pdf', ['booking' => $booking->id, 'reference' => $booking->reference_number]))->assertOk();
        (new BookingConfirmation($booking))->assertSeeInHtml($booking->reference_number);

        $this->actingAs(User::factory()->create(['type' => 1]));
        $this->get('/admin/bookings')->assertOk()->assertSee($booking->reference_number);
        $this->get('/admin/settings')->assertOk()->assertDontSee('Vehicle and cargo rates');
        $this->get(route('admin.ferry.edit', $this->ferry->id))->assertOk()->assertDontSee('Cargo Deck capacity');
        $this->post(route('admin.ferry.edit-process', $this->ferry->id), ['name' => $this->ferry->name])->assertRedirect(route('admin.ferry'));
    }

    public function test_seeder_can_run_alone_and_twice(): void
    {
        CargoRate::query()->delete();
        $this->withViewErrors([])->view('booking.partials.cargo-fields')->assertSee('Ask at the port ticket counter');

        $this->seed(\Database\Seeders\CargoRates::class);
        CargoRate::where('name', 'Motorcycle')->update(['price' => 400]); // the owner edits a rate
        $this->seed(\Database\Seeders\CargoRates::class);

        $this->assertSame(8, CargoRate::count());
        $this->assertSame(5,CargoRate::where('category', 'vehicle')->count());
        $this->assertEquals(400, CargoRate::where('name', 'Motorcycle')->value('price'));
        $this->withViewErrors([])->view('booking.partials.cargo-fields')->assertSeeInOrder(['2-wheeler', 'Motorcycle', '3-wheeler', 'Tricycle', '4-wheeler', 'Car / sedan', '6-wheeler','Light truck', 'Sack']);
    }
}
