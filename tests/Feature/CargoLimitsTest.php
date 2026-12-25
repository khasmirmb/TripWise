<?php

namespace Tests\Feature;

use App\Livewire\SailingPicker;
use App\Livewire\WalkInBooking;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\User;
use App\Services\CargoSpace;
use App\Services\PaymentGateway;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CargoLimitsTest extends TestCase
{
    use RefreshDatabase;

    private Ferries $ferry;
    private Schedules $sailing;
    private Schedules $later;
    /** @var array<string, CargoRate> */
    private array $rate;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite()->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $this->ferry = Ferries::factory()->create(['name' => 'MV Test', 'vehicle_capacity' => 4, 'deck_max_kg' => 9000, 'vehicle_max_kg' => 8000, 'hold_max_items' => 6, 'hold_max_kg' => 100]);
        Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Economy', 'price' => 200, 'seats' => 40]);
        [$this->sailing, $this->later] = array_map(fn ($days) => $this->sail($days), [2, 3]);

        foreach ([['Motorcycle', 'vehicle', 0.5, 150], ['Car / sedan', 'vehicle', 1, 1500], ['Light truck', 'vehicle', 2, 6000], ['Bus', 'vehicle', 3, 12000], ['Sack', 'cargo', 0, 30]] as [$name, $category, $spaces, $kg]) {
            $this->rate[$name] = CargoRate::create(['name' => $name, 'category' => $category, 'price' => 100, 'deck_spaces' => $spaces, 'weight_kg' => $kg]);
        }
    }

    private function sail(int $days): Schedules
    {
        $date = now('Asia/Manila')->addDays($days)->toDateString();
        $sailing = Schedules::factory()->create(['ferry_id' => $this->ferry->id, 'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Isabela Port', 'departure_date' => $date, 'arrival_date' => $date]);

        foreach (range(1, 40) as $n) {
            Seat::create(['ferry_id' => $sailing->ferry_id, 'schedule_id' => $sailing->id, 'seat_number' => "E$n", 'class' => 'Economy', 'seat_status' => 'available']);
        }

        return $sailing;
    }

    /** @param array $lines [rate name => quantity] */
    private function book(Schedules $sailing, array $lines, string $status = 'Paid', array $payment = []): Booking
    {
        $booking = Booking::create([
            'schedule_id' => $sailing->id, 'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
            'contact_person_id' => ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09123456789', 'email' => 'juan@example.com', 'address' => 'Zamboanga'])->id,
            'payment_id' => Payment::create($payment + ['payment_amount' => 300, 'depart_total' => 200, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => $status])->id,
        ]);
        $booking->passengers()->create(['first_name' => 'Ana', 'middle_name' => '', 'last_name' => 'Cruz', 'gender' => 'Female', 'birthdate' => '1990-01-01', 'accommodation' => 'Economy', 'discount_type' => 'Regular']);

        foreach ($lines as $name => $quantity) {
            $booking->cargo()->save($this->rate[$name]->line($quantity, 'ABC 1234'));
        }

        return $booking;
    }

    /** @param array $lines [rate name => quantity, or [quantity, declared kg]] */
    private function selection(array $lines): array
    {
        return collect($lines)->mapWithKeys(fn ($line, $name) => [$this->rate[$name]->id => ['quantity' => ((array) $line)[0], 'details' => 'ABC 1234'] + (isset($line[1]) ? ['kg' => $line[1]] : [])])->all();
    }

    private function trip(array $lines): array
    {
        return [
            'trip_type' => 'One Way', 'origin' => 'Zamboanga Port', 'destination' => 'Isabela Port', 'passenger' => 1,
            'search_dates' => ['depart' => $this->sailing->departure_date, 'return' => null],
            'dep_sched_id' => $this->sailing->id, 'dep_sched_type' => 'Economy', 'dep_sched_price' => 200,
            'passengers' => [['firstname' => 'Ana', 'middlename' => '', 'lastname' => 'Cruz', 'gender' => 'Female', 'birthday' => '1990-01-01', 'classification' => 'Regular']],
            'contactPerson' => ['name' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'address' => 'Zamboanga City'],
            'cargo' => $this->selection($lines),
        ];
    }

    /** Books a trip with these lines on the public site; returns why it was refused, or null when it was booked. */
    private function buy(array $lines): ?string
    {
        $before = Booking::count();
        session()->flush();
        $this->withSession($this->trip($lines))->from('/booking/payment')->post('/booking/process', ['payment_method' => 'counter']);
        $why = session('errors')?->first('cargo');

        $this->assertSame($before + ($why ? 0 : 1), Booking::count(), (string) $why);

        return $why === null ? null : str_replace([
            'Your vehicles or cargo do not fit on the Zamboanga Port to Isabela Port sailing. ',
            ' Take something off your trip or choose another sailing.',
        ], '', $why);
    }

    private function room(): array
    {
        return BookingCargo::room(collect([$this->sailing->fresh('ferries')]))[$this->sailing->id];
    }

    public function test_room_counts_spaces_and_kg_of_many_sailings_in_one_query(): void
    {
        $this->book($this->sailing, ['Motorcycle' => 3, 'Car / sedan' => 1, 'Sack' => 2]);
        $this->book($this->sailing, ['Light truck' => 1], 'Canceled');
        $own = $this->book($this->later, ['Light truck' => 1], 'Pending');
        $sailings = Schedules::with('ferries')->get();
        BookingCargo::room($sailings); // reads the settings once

        DB::enableQueryLog();
        $room = BookingCargo::room($sailings);
        $this->assertCount(1, DB::getQueryLog());

        $this->assertSame(['used' => 2.5, 'limit' => 4.0, 'left' => 1.5], $room[$this->sailing->id]['deck']['spaces']);
        $this->assertSame(['used' => 1950.0, 'limit' => 9000.0, 'left' => 7050.0], $room[$this->sailing->id]['deck']['kg']);
        $this->assertSame([2.0, 60.0], [$room[$this->sailing->id]['hold']['items']['used'], $room[$this->sailing->id]['hold']['kg']['used']]);
        $this->assertSame(2.0, $room[$this->later->id]['deck']['spaces']['used']);
        $this->assertSame(0.0, BookingCargo::room($sailings, $own)[$this->later->id]['deck']['spaces']['used']);
    }

    public function test_online_booking_keeps_every_limit(): void
    {
        $this->assertSame('MV Test takes vehicles of up to 8,000 kg each; one bus weighs 12,000 kg.', $this->buy(['Bus' => 1]));
        $this->assertSame('The cargo deck has 9,000 kg left; these 2 vehicles weigh 12,000 kg.', $this->buy(['Light truck' => 2]));
        $this->assertSame('The cargo hold has 100 kg left; these 4 items weigh 120 kg.', $this->buy(['Sack' => 4]));

        // What the customer weighed counts instead of the listed weight, and is stored with it
        $this->assertNull($this->buy(['Sack' => [4, 90]]));
        $this->assertEquals([90, 30], [BookingCargo::sole()->declared_kg, BookingCargo::sole()->weight_kg]);
        $this->assertSame('The cargo hold has room for 2 more items, not for 3.', $this->buy(['Sack' => [3, 3]]));

        $this->assertNull($this->buy(['Light truck' => 1]));
        $this->assertSame('The cargo deck has 3,000 kg left; this light truck weighs 6,000 kg.', $this->buy(['Light truck' => 1]));
        $this->assertNull($this->buy(['Car / sedan' => 1, 'Motorcycle' => 1]));

        // Half a space is left: two bookings want it, the first gets it
        $this->assertSame('The cargo deck has 0.5 spaces left; this car / sedan needs 1.', $this->buy(['Car / sedan' => 1]));
        $this->assertNull($this->buy(['Motorcycle' => 1]));
        $this->assertSame('The cargo deck is full.', $this->buy(['Motorcycle' => 1]));
        $this->assertSame(4.0, $this->room()['deck']['spaces']['used']);
    }

    public function test_the_sailing_list_says_why_a_load_does_not_fit_and_refuses_it(): void
    {
        $this->book($this->sailing, ['Light truck' => 1]);
        session($this->trip(['Light truck' => 1]));
        session()->forget(['dep_sched_id', 'dep_sched_type']);
        $fare = $this->ferry->fares()->sole();

        Livewire::test(SailingPicker::class)
            ->assertSee('The cargo deck has 3,000 kg left; this light truck weighs 6,000 kg.')
            ->call('select', 'depart', $this->sailing->id, $fare->id)->assertHasErrors('depart')
            ->call('showDay', 'depart', $this->later->departure_date)->assertSee('4 deck spaces, 9,000 kg on the cargo deck')
            ->call('select', 'depart', $this->later->id, $fare->id)->assertHasNoErrors();

        // Filled up since it was chosen
        $this->book($this->later, ['Light truck' => 1]);
        Livewire::test(SailingPicker::class)->call('proceed')->assertHasErrors('proceed')->assertNoRedirect();
    }

    public function test_the_counter_keeps_the_limits(): void
    {
        $sell = fn (array $lines) => Livewire::actingAs(User::factory()->create(['type' => 2]))->test(WalkInBooking::class)
            ->call('choose', $this->sailing->id, 'Economy')
            ->set('party.0.first', 'ana')->set('party.0.last', 'cruz')->set('party.0.birthday', '03/25/1990')->set('party.0.gender', 'Female')
            ->set('contact.phone', '09171234567')->set('contact.address', 'isabela city')
            ->set('cargo', $this->selection($lines))->call('sell');

        $sell(['Bus' => 1])->assertHasErrors('cargo')->assertSee('one bus weighs 12,000 kg');
        $sell(['Sack' => 4])->assertHasErrors('cargo')->assertSee('these 4 items weigh 120 kg');
        $this->assertSame(0, Booking::count());

        $sell(['Light truck' => 1, 'Sack' => 3])->assertHasNoErrors();
        $sell(['Light truck' => 1])->assertHasErrors('cargo');
        $this->assertSame(1, Booking::count());
    }

    public function test_moving_a_booking_needs_room_at_the_desk_and_online(): void
    {
        $booking = $this->book($this->sailing, ['Light truck' => 1]);
        $this->assertNull($booking->rebookBlockedBecause($this->later->fresh()));

        $this->book($this->later, ['Light truck' => 1]);
        $this->assertStringContainsString('The cargo deck has 3,000 kg left; this light truck weighs 6,000 kg.', $booking->fresh()->rebookBlockedBecause($this->later->fresh()));

        $this->actingAs(User::factory()->create(['type' => 1]))
            ->post(route('admin.booking.edit-process', ['booking' => $booking->id]), ['schedule' => $this->later->id])
            ->assertSessionHasErrors(['schedule' => 'The cargo deck has 3,000 kg left; this light truck weighs 6,000 kg.']);
        $this->assertSame($this->sailing->id, $booking->fresh()->schedule_id);
    }

    public function test_late_money_for_a_load_that_no_longer_fits_is_owed_back(): void
    {
        $booking = $this->book($this->sailing, ['Light truck' => 1], 'Pending', ['payment_method' => 'Gcash']);
        Booking::whereKey($booking->id)->update(['created_at' => now()->subHours(3)]);
        $this->book($this->sailing, ['Light truck' => 1]);

        $checkout = PaymentGateway::checkout(300, 'gcash', ['type' => 'booking', 'payment_id' => $booking->payment_id], route('booking.success'), route('booking.payment.show'));
        $payload = json_encode(['type' => 'checkout.paid', 'data' => ['status' => 'paid', 'payment_id' => 'pay_late', 'paid_at' => time()] + (array) $checkout]);
        $this->call('POST', '/webhook/payment', [], [], [], ['HTTP_X_GATEWAY_SIGNATURE' => PaymentGateway::sign($payload), 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();

        $this->assertSame(['Canceled', Payment::REFUND_DUE], [$booking->fresh()->status, $booking->payment->fresh()->payment_status]);
    }

    public function test_a_sailing_cannot_change_to_a_ferry_that_cannot_carry_its_load(): void
    {
        $this->book($this->sailing, ['Light truck' => 1]);
        $small = Ferries::factory()->create(['name' => 'MV Small', 'vehicle_capacity' => 4, 'vehicle_max_kg' => 5000]);
        Fares::create(['ferry_id' => $small->id, 'type' => 'Economy', 'price' => 200, 'seats' => 40]);
        Ports::insert([['name' => 'Zamboanga Port', 'location' => 'Zamboanga'], ['name' => 'Isabela Port', 'location' => 'Isabela']]);

        $this->actingAs(User::factory()->create(['type' => 1]))->post(route('admin.schedule.edit-process', $this->sailing), [
            'vessel' => $small->id, 'origin' => 'Zamboanga Port', 'destination' => 'Isabela Port', 'start_date' => $this->sailing->departure_date,
            'departure_time' => '09:00', 'arrival_time' => '11:00', 'schedule_status' => 'In Progress', 'confirm_bookings' => 1,
        ])->assertSessionHasErrors(['vessel' => 'MV Small cannot carry the vehicles and cargo booked on this sailing. MV Small takes vehicles of up to 5,000 kg each; one light truck weighs 6,000 kg.']);
        $this->assertSame($this->ferry->id, $this->sailing->fresh()->ferry_id);
    }

    public function test_no_limits_and_no_vehicle_deck(): void
    {
        $this->ferry->update(['deck_max_kg' => null, 'vehicle_max_kg' => null, 'hold_max_items' => null, 'hold_max_kg' => null]);
        $this->assertNull($this->buy(['Bus' => 1, 'Sack' => 5]));
        $this->assertNull($this->room()['deck']['kg']['left']);

        $this->ferry->update(['vehicle_capacity' => 0]);
        $this->assertSame('MV Test takes no vehicles.', $this->buy(['Motorcycle' => 1]));
        $this->assertNull($this->buy(['Sack' => 5]));
        $this->assertSame([['Cargo Deck', 'Takes no vehicles']], CargoSpace::says($this->ferry->fresh()));
    }

    /** Saves the ferry with these fields through the form; returns the errors, or null. */
    private function saveFerry(array $data): ?array
    {
        session()->forget('errors');
        $this->actingAs(User::factory()->create(['type' => 1]))
            ->post(route('admin.ferry.edit-process', $this->ferry->id), ['name' => 'MV Test'] + $data);

        return session('errors')?->getMessages();
    }

    public function test_the_drawn_deck_is_the_number_of_spaces(): void
    {
        $this->assertNull($this->saveFerry(['vehicle_deck' => '["MVX","VTV"]', 'deck_max_kg' => '20000', 'hold_max_kg' => '']));
        $ferry = $this->ferry->fresh();
        $this->assertSame([5, 20000, null], [(int) $ferry->vehicle_capacity, (int) $ferry->deck_max_kg, $ferry->hold_max_kg]);
        $this->assertSame(['MVX', 'VTV'], CargoSpace::drawing($ferry));
        $this->assertSame('about 5 cars, or 2 cars and 1 light truck', CargoSpace::example($ferry, [
            ['one' => 'car', 'many' => 'cars', 'spaces' => 1.0, 'kg' => 1500], ['one' => 'light truck', 'many' => 'light trucks', 'spaces' => 2.0, 'kg' => 6000],
        ]));
        $this->get(route('admin.ferry.edit', $ferry->id))->assertOk()->assertSee('Vehicles and cargo')->assertSee('name="vehicle_deck"', false);

        // Only the number was changed: the plain deck is drawn again
        $this->assertNull($this->saveFerry(['vehicle_capacity' => 7]));
        $this->assertSame(7, substr_count(implode('', CargoSpace::drawing($this->ferry->fresh())), 'V'));

        foreach (['["XX"]', '["VV","V"]', '["VQ"]', '{"a":"V"}', '"V"', '[1]', 'null', json_encode(array_fill(0, 31, 'V'))] as $bad) {
            $this->assertArrayHasKey('vehicle_deck', (array) $this->saveFerry(['vehicle_deck' => $bad]), $bad);
        }

        $this->assertNull($this->saveFerry(['vehicle_deck' => '[]']));
        $this->assertSame(0, (int) $this->ferry->fresh()->vehicle_capacity);
    }

    public function test_a_limit_below_what_is_booked_is_refused_with_the_sailing_named(): void
    {
        $this->book($this->later, ['Light truck' => 1, 'Car / sedan' => 1, 'Sack' => 2]);
        $sailing = "The {$this->later->departsAt()->format('M j, g:i A')} sailing from Zamboanga Port to Isabela Port already has";

        foreach ([
            [['vehicle_deck' => '["VV"]'], '3 deck spaces booked'],
            [['vehicle_deck' => '[]'], '3 deck spaces booked'],
            [['deck_max_kg' => 7000], '7,500 kg of vehicles booked'],
            [['vehicle_max_kg' => 5000], '6,000 kg booked for one vehicle'],
            [['hold_max_items' => 1], '2 cargo items booked'],
            [['hold_max_kg' => 59], '60 kg of cargo booked'],
        ] as [$data, $says]) {
            $this->assertStringStartsWith("$sailing $says", $this->saveFerry($data)[array_key_first($data)][0] ?? 'saved');
        }

        // Exactly what is booked is fine, and so is any change that lowers nothing on an overbooked sailing
        $this->assertNull($this->saveFerry(['vehicle_deck' => '["VVV"]', 'deck_max_kg' => 7500, 'vehicle_max_kg' => 6000, 'hold_max_items' => 2, 'hold_max_kg' => 60]));
        Ferries::whereKey($this->ferry->id)->update(['vehicle_capacity' => 1]);
        $this->assertNull($this->saveFerry(['vehicle_capacity' => 2]));

        // A sailing that has left does not hold the ferry back
        $this->later->update(['departure_date' => now('Asia/Manila')->subDay()->toDateString()]);
        $this->assertNull($this->saveFerry(['vehicle_deck' => '[]', 'hold_max_kg' => 1]));
    }

    /** Own process, because CargoRate::hasLimits() remembers a "yes" for the rest of a process. */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_it_all_works_as_before_until_the_migration_has_run(): void
    {
        Schema::table('booking_cargo', fn (Blueprint $table) => $table->dropColumn(['deck_spaces', 'weight_kg', 'declared_kg']));
        Schema::table('cargo_rates', fn (Blueprint $table) => $table->dropColumn(['deck_spaces', 'weight_kg', 'wheels', 'needs_plate', 'note', 'max_quantity']));
        Schema::table('ferries', fn (Blueprint $table) => $table->dropColumn(['vehicle_deck', 'deck_max_kg', 'vehicle_max_kg', 'hold_max_kg', 'hold_max_items']));
        $this->rate = CargoRate::all()->keyBy('name')->all();

        // A vehicle is one space whatever its size, and nothing is weighed
        $this->assertNull($this->buy(['Bus' => 3, 'Sack' => [5, 500]]));
        $this->assertSame('The cargo deck has 1 space left; these 2 vehicles need 2.', $this->buy(['Motorcycle' => 2]));
        $this->assertNull($this->buy(['Motorcycle' => 1]));
        $this->assertSame('The cargo deck is full.', $this->buy(['Motorcycle' => 1]));

        $this->assertNull($this->saveFerry(['vehicle_capacity' => 9, 'deck_max_kg' => 5]));
        $this->assertSame(9, (int) $this->ferry->fresh()->vehicle_capacity);
        $this->assertSame([['Cargo Deck', '9 spaces']], CargoSpace::says($this->ferry->fresh()));

        // A drawn deck is taken too, as its number of spaces
        $this->assertNull($this->saveFerry(['vehicle_deck' => '["VVX","VVV"]']));
        $this->assertSame(5, (int) $this->ferry->fresh()->vehicle_capacity);

        $this->get(route('admin.ferry.edit', $this->ferry->id))->assertOk()->assertDontSee('name="deck_max_kg"', false);
    }

    /** The migration gives the rates that exist already, and what is booked with them, a sensible size. */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_the_migration_sizes_the_existing_rates(): void
    {
        $migration = require database_path('migrations/2026_12_26_000400_add_cargo_limits.php');
        $booking = $this->book($this->sailing, ['Light truck' => 1]);
        CargoRate::create(['name' => 'Rice (up to 50 kg)', 'category' => 'cargo', 'price' => 1]);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('cargo_rates', 'deck_spaces'));
        $migration->up();

        $sizes = CargoRate::all()->mapWithKeys(fn ($rate) => [$rate->name => [$rate->deck_spaces, (int) $rate->weight_kg]]);
        $this->assertSame([[0.5, 150], [1.0, 1500], [2.0, 6000]], [$sizes['Motorcycle'], $sizes['Car / sedan'], $sizes['Light truck']]);
        $this->assertSame(50, $sizes['Rice (up to 50 kg)'][1]);
        $this->assertSame([2.0, 6000.0], [$booking->cargo()->sole()->spaces, $booking->cargo()->sole()->kg]);
        $this->assertNull($this->ferry->fresh()->deck_max_kg);
    }
}
