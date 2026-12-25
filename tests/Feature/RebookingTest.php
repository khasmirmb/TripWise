<?php

namespace Tests\Feature;

use App\Livewire\SeatPicker;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Fee;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class RebookingTest extends TestCase
{
    use RefreshDatabase;

    private Ferries $ferry;
    private Schedules $from;
    private Schedules $to;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();
        Fee::create(['rebooking_fee' => 100]);

        $this->ferry = Ferries::factory()->create(['vehicle_capacity' => 2]);
        Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Economy', 'price' => 200, 'seats' => 3]);
        $this->from = $this->sailing();
        $this->to = $this->sailing();
        $this->booking = $this->book($this->from, 2);
    }

    private function sailing(array $with = []): Schedules
    {
        $sailing = Schedules::factory()->create($with + [
            'ferry_id' => $this->ferry->id, 'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Isabela Port',
        ])->fresh();

        foreach (['E1', 'E2', 'E3'] as $number) {
            Seat::create(['ferry_id' => $sailing->ferry_id, 'schedule_id' => $sailing->id, 'seat_number' => $number, 'class' => 'Economy', 'seat_status' => 'available']);
        }

        return $sailing;
    }

    private function book(Schedules $sailing, int $passengers, string $status = 'Paid', int $cars = 0): Booking
    {
        $booking = Booking::create([
            'schedule_id' => $sailing->id,
            'contact_person_id' => ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'address' => 'Zamboanga City'])->id,
            'payment_id' => Payment::create(['payment_amount' => 400, 'depart_total' => 400, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Gcash', 'payment_status' => $status])->id,
            'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
        ]);

        for ($i = 0; $i < $passengers; $i++) {
            Passenger::create(['booking_id' => $booking->id, 'first_name' => "P$i", 'middle_name' => 'R', 'last_name' => 'Cruz', 'birthdate' => '1990-01-01', 'gender' => 'Female', 'accommodation' => 'Economy', 'discount_type' => 'Regular']);
        }
        if ($cars) {
            $rate = CargoRate::firstOrCreate(['name' => 'Car', 'category' => 'vehicle'], ['price' => 1500]);
            BookingCargo::create(['booking_id' => $booking->id, 'cargo_rate_id' => $rate->id, 'name' => 'Car', 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => $cars]);
        }

        return $booking->fresh();
    }

    private function why(?Schedules $to = null): ?string
    {
        return $this->booking->fresh()->rebookBlockedBecause(($to ?? $this->to)->fresh());
    }

    private function listUrl(?string $reference = null): string
    {
        return route('booking.rebook', [$this->booking->id, $reference ?? $this->booking->reference_number, $this->from->schedule_number]);
    }

    private function summaryUrl(?string $reference = null): string
    {
        return route('booking.rebook.payment', [$this->booking->id, $reference ?? $this->booking->reference_number, $this->from->schedule_number])
            . '?schedule=' . $this->to->id;
    }

    private function pay(?string $reference = null)
    {
        return $this->from('/booking/manage')->post(
            route('booking.rebook.payment-process', [$this->booking->id, $this->to->id]),
            ['payment_method' => 'gcash', 'reference' => $reference ?? $this->booking->reference_number]
        );
    }

    /** The rule holds in the list, on the payment page and when paying. */
    private function assertBlockedEverywhere(string $words): void
    {
        $this->assertStringContainsString($words, (string) $this->why());
        $this->get($this->listUrl())->assertOk()->assertViewHas('sched_list', fn ($list) => ! $list->contains('id', $this->to->id));
        $this->get($this->summaryUrl())->assertRedirect($this->listUrl())->assertSessionHas('error');
        $this->pay()->assertRedirect('/booking/manage')->assertSessionHas('error', fn ($error) => str_contains($error, $words));
        $this->assertNull(session('checkout_id'));
        $this->assertSame($this->from->id, $this->booking->fresh()->schedule_id);
    }

    public function test_an_open_sailing_is_offered(): void
    {
        $this->assertNull($this->why());
        $this->assertNull($this->booking->rebookBlockedBecause());
        $this->get($this->listUrl())->assertOk()->assertViewHas('sched_list', fn ($list) => $list->pluck('id')->all() === [$this->to->id]);
        $this->get($this->summaryUrl())->assertOk();
    }

    public function test_only_paid_bookings(): void
    {
        $this->booking->update(['status' => 'Pending']);
        $this->assertBlockedEverywhere('Only paid bookings');
    }

    public function test_not_after_the_present_sailing_has_departed(): void
    {
        $this->from->update(['departure_date' => now('Asia/Manila')->subDay()->toDateString()]);
        $this->assertBlockedEverywhere('already departed');
    }

    public function test_not_once_a_passenger_has_boarded(): void
    {
        $this->booking->passengers()->first()->update(['boarded_at' => now()]);
        $this->assertBlockedEverywhere('already boarded');
    }

    public function test_not_onto_a_cancelled_or_departed_sailing(): void
    {
        $this->to->update(['schedule_status' => 'Canceled']);
        $this->assertBlockedEverywhere('no longer open');

        $this->to->update(['schedule_status' => 'In Progress', 'departure_date' => now('Asia/Manila')->subDay()->toDateString()]);
        $this->assertBlockedEverywhere('no longer open');
    }

    public function test_not_onto_the_same_sailing_another_route_or_another_vessel(): void
    {
        $this->assertStringContainsString('already on that sailing', $this->why($this->from));
        $this->assertStringContainsString('same route', $this->why($this->sailing(['arrival_port' => 'Jolo Port'])));

        // A dearer or cheaper vessel would need a fare difference: the rebooking guide allows the same vessel only
        $this->assertStringContainsString('same vessel', $this->why($this->sailing(['ferry_id' => Ferries::factory()->create()->id])));
    }

    public function test_the_class_must_still_be_sold(): void
    {
        Fares::where('ferry_id', $this->ferry->id)->update(['type' => 'Aircon']);
        $this->assertBlockedEverywhere('does not offer Economy');
    }

    public function test_every_passenger_needs_a_seat(): void
    {
        $other = $this->book($this->to, 1);
        $this->assertNull($this->why()); // 2 of 3 left for 2 passengers

        $this->book($this->to, 1, 'Pending'); // held while its buyer pays
        $this->assertBlockedEverywhere('enough Economy seats');

        $other->update(['status' => 'Cancelled']);
        $this->assertNull($this->why());
    }

    public function test_vehicles_need_deck_space(): void
    {
        $this->booking = $this->book($this->from, 1, 'Paid', 1);
        $this->book($this->to, 1, 'Paid', 1);
        $this->assertNull($this->why()); // 1 of 2 spaces left

        $this->book($this->to, 0, 'Paid', 1);
        $this->assertBlockedEverywhere('The cargo deck is full.');
    }

    public function test_not_once_its_vehicle_is_loaded(): void
    {
        $this->booking = $this->book($this->from, 1, 'Paid', 1);
        $this->booking->cargo()->update(['loaded_at' => now()]);
        $this->assertBlockedEverywhere('already loaded');
    }

    public function test_the_halves_of_a_round_trip_keep_their_order(): void
    {
        $day = fn (int $days) => ['departure_date' => $date = now('Asia/Manila')->addDays($days)->toDateString(), 'arrival_date' => $date];
        $home = ['departure_port' => 'Isabela Port', 'arrival_port' => 'Zamboanga Port'];
        $this->from->update($day(10));
        $back = $this->book($this->sailing($day(12) + $home), 1);
        $back->update(['payment_id' => $this->booking->payment_id]);

        $this->to->update($day(13));
        $this->assertBlockedEverywhere('after your return trip leaves');
        $this->to->update($day(11));
        $this->assertNull($this->why());

        $this->booking = $back;
        $this->assertStringContainsString('before your departure trip arrives', $this->why($this->sailing($day(9) + $home)));
        $this->assertNull($this->why($this->sailing($day(14) + $home)));
    }

    public function test_the_list_loads_one_month_with_the_same_queries_for_any_number_of_sailings(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-31 12:00', 'Asia/Manila'));
        $this->from->update(['departure_date' => '2027-02-02', 'arrival_date' => '2027-02-02']);
        $this->to->update(['departure_date' => '2027-02-28', 'arrival_date' => '2027-02-28']);
        $march = $this->sailing(['departure_date' => '2027-03-01', 'arrival_date' => '2027-03-01']);
        $this->booking = $this->book($this->from, 1, 'Paid', 1);

        $queries = function () {
            \Illuminate\Support\Facades\DB::enableQueryLog();
            \Illuminate\Support\Facades\DB::flushQueryLog();
            $this->get($this->listUrl())->assertOk()->assertViewHas('month', '2027-02');

            return count(\Illuminate\Support\Facades\DB::getQueryLog());
        };
        $queries(); // the first request also fills caches
        $few = $queries();
        for ($i = 3; $i <= 20; $i++) {
            $this->sailing(['departure_date' => $date = sprintf('2027-02-%02d', $i), 'arrival_date' => $date]);
        }
        $this->assertSame($few, $queries());

        $this->get($this->listUrl() . '?month=2027-03')->assertViewHas('sched_list', fn ($list) => $list->pluck('id')->all() === [$march->id])
            ->assertViewHas('months', fn ($months) => $months->all() === ['2027-02' => 19, '2027-03' => 1]);

        // Without room left in February it opens on March
        Seat::whereIn('schedule_id', Schedules::where('departure_date', '<', '2027-03-01')->select('id'))->update(['seat_status' => 'booked']);
        $this->get($this->listUrl())->assertViewHas('month', '2027-03');
    }

    public function test_paying_the_fee_moves_the_booking_and_releases_its_seats(): void
    {
        $seat = Seat::where('schedule_id', $this->from->id)->first();
        $seat->update(['seat_status' => 'booked']);
        $this->booking->passengers()->first()->update(['seat_id' => $seat->id]);
        $old = $this->booking->reference_number;

        $this->pay()->assertRedirect();
        $checkout = PaymentGateway::retrieve(session('checkout_id'));
        $this->assertEquals(100 + PaymentGateway::serviceCharge(100, 'gcash'), $checkout->amount); // the fee, no fare difference

        // Coming back without paying changes nothing
        $this->get(route('booking.rebook.success'))->assertRedirect(route('booking.manage.show'))->assertSessionHas('error');
        $this->assertSame($this->from->id, $this->booking->fresh()->schedule_id);

        $this->post("/pay/{$checkout->id}");
        $moved = $this->booking->fresh();
        $this->get(route('booking.rebook.success'))
            ->assertRedirect(route('booking.seats', ['booking' => $moved->id, 'reference' => $moved->reference_number]));

        $this->assertSame($this->to->id, $moved->schedule_id);
        $this->assertSame('available', $seat->fresh()->seat_status);
        $this->assertSame(0, $moved->passengers()->whereNotNull('seat_id')->count());

        // The old reference is dead
        $this->assertNotSame($old, $moved->reference_number);
        $this->get(route('booking.seats', [$moved->id, $old]))->assertRedirect(route('booking.manage.show'));
    }

    public function test_a_sailing_that_fills_up_while_the_customer_pays_does_not_get_the_booking(): void
    {
        $this->pay()->assertSessionHas('checkout_id');
        $this->book($this->to, 2);
        $this->post('/pay/' . session('checkout_id'));

        $this->assertSame($this->from->id, $this->booking->fresh()->schedule_id);
        $this->assertSame($this->booking->reference_number, $this->booking->fresh()->reference_number);

        $this->get(route('booking.rebook.success'))->assertRedirect(route('booking.manage.show'))
            ->assertSessionHas('error', fn ($error) => str_contains($error, 'could not be moved'));
    }

    public function test_every_booking_page_needs_the_matching_reference(): void
    {
        $other = $this->book($this->from, 1);
        $manage = route('booking.manage.show');

        foreach (['nope', $other->reference_number] as $wrong) {
            $this->get(route('booking.seats', [$this->booking->id, $wrong]))->assertRedirect($manage);
            $this->get($this->listUrl($wrong))->assertRedirect($manage);
            $this->get($this->summaryUrl($wrong))->assertRedirect($manage);
            $this->pay($wrong)->assertRedirect($manage);
            $unknown = $this->get(route('booking.seats', [999999, $wrong]))->assertRedirect($manage);
            $unknown->assertSessionHas('error', 'Booking not found. Please look it up again with its current reference number.');
        }

        $this->assertNull(session('checkout_id'));
    }

    public function test_a_retyped_reference_is_found_but_a_wrong_pair_says_nothing(): void
    {
        $find = fn ($reference, $email) => $this->from('/booking/manage')->post(route('booking.manage.find'), ['booking_reference' => $reference, 'email' => $email]);
        $reference = $this->booking->reference_number;
        $plain = str_replace('-', '', $reference);

        foreach ([$reference, strtolower($reference), " $reference ", strtoupper(chunk_split($plain, 4, ' '))] as $typed) {
            $find($typed, 'Juan@Example.com')->assertOk()->assertViewIs('manage.manage')->assertViewHas('booking', fn ($b) => $b->is($this->booking));
        }
        $this->get(route('booking.seats', [$this->booking->id, strtolower($reference)]))->assertOk();

        // Real reference + wrong email reads exactly like an unknown reference; wildcards match nothing
        $errors = [];
        foreach ([[$reference, 'other@example.com'], ['abcd-abcdefghijk', 'juan@example.com'], ['%', 'juan@example.com'], ['____-___________', 'juan@example.com']] as $pair) {
            $find(...$pair)->assertRedirect('/booking/manage')->assertSessionHas('error');
            $errors[] = session('error');
        }
        $this->assertCount(1, array_unique($errors));
    }

    public function test_seats_are_refused_after_departure_boarding_or_for_the_wrong_sailing(): void
    {
        $passenger = $this->booking->passengers()->first();
        $free = Seat::where('schedule_id', $this->from->id)->first();
        $claim = fn (Seat $seat) => Livewire::test(SeatPicker::class, ['bookingId' => $this->booking->id, 'reference' => $this->booking->reference_number])
            ->set('passengerId', $passenger->id)->call('claim', $seat->id);

        $claim(Seat::where('schedule_id', $this->to->id)->first())->assertHasErrors('seat');

        $free->update(['class' => 'Aircon']);
        $claim($free)->assertHasErrors('seat');
        $free->update(['class' => 'Economy']);

        $this->from->update(['schedule_status' => 'Canceled']);
        $claim($free)->assertHasErrors('seat')->assertViewHas('closed', fn ($closed) => $closed !== null);
        $this->from->update(['schedule_status' => 'In Progress']);

        $date = $this->from->departure_date;
        $this->from->update(['departure_date' => now('Asia/Manila')->subDay()->toDateString()]);
        $claim($free)->assertHasErrors('seat');
        $this->from->update(['departure_date' => $date]);

        $passenger->update(['boarded_at' => now()]);
        $claim($free)->assertHasErrors('seat');
        $this->assertSame('available', $free->fresh()->seat_status);

        $passenger->update(['boarded_at' => null]);
        $claim($free)->assertHasNoErrors()->assertViewHas('closed', null);
        $this->assertSame($free->id, $passenger->fresh()->seat_id);
    }

    public function test_the_drawn_deck_reaches_the_seat_map(): void
    {
        $class = $this->booking->schedule->seats()->value('class');
        $count = $this->booking->schedule->seats()->count();
        $rows = array_fill(0, $count, 'a_');
        $this->ferry->update(['decks' => ['classes' => [$class], 'decks' => [['name' => 'Sun deck', 'rows' => $rows, 'rooms' => []]]]]);

        Livewire::test(SeatPicker::class, ['bookingId' => $this->booking->id, 'reference' => $this->booking->reference_number])
            ->assertViewHas('decks', fn ($decks) => $decks[0]['layout'] === $rows && $decks[0]['name'] === 'Sun deck');
    }
}
