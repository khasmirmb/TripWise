<?php

namespace Tests\Feature;

use App\Livewire\BookingSeats;
use App\Livewire\BookingsTable;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Fee;
use App\Models\Ferries;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class BookingsDeskTest extends TestCase
{
    use RefreshDatabase;

    private Ferries $ferry;
    private Schedules $sailing;
    private Schedules $later;
    private User $agent;
    private User $supervisor;
    private User $support;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();
        $this->travelTo('2027-03-01 02:00:00'); // Monday 10 AM in Manila

        // 4 Economy and 2 Aircon seats, room for 2 vehicles
        $this->ferry = Ferries::factory()->create(['vehicle_capacity' => 2]);
        Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Economy', 'price' => 200, 'seats' => 4]);
        Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Aircon', 'price' => 300, 'seats' => 2]);
        $this->sailing = $this->sailing('2027-03-02');
        $this->later = $this->sailing('2027-03-05');
        (new Fee)->forceFill(['rebooking_fee' => 100])->save();

        $this->agent = User::factory()->create(['type' => 2]);
        $this->supervisor = User::factory()->create(['type' => 0]);
        $this->support = User::factory()->create(['type' => 7]);
        $this->admin = User::factory()->create(['type' => 1]);
    }

    private function sailing(string $date, array $with = []): Schedules
    {
        $sailing = Schedules::factory()->create($with + [
            'ferry_id' => $this->ferry->id, 'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Isabela Port',
            'departure_date' => $date, 'arrival_date' => $date, 'schedule_status' => 'In Progress',
        ]);

        foreach (['Economy' => 4, 'Aircon' => 2] as $class => $seats) {
            foreach (range(1, $seats) as $n) {
                Seat::create(['ferry_id' => $this->ferry->id, 'schedule_id' => $sailing->id, 'seat_number' => $class[0] . $n, 'class' => $class, 'seat_status' => 'available']);
            }
        }

        return $sailing;
    }

    /** @param Schedules|array $sailings one sailing, or [departure, return] on one payment */
    private function book(Schedules|array $sailings, string $status = 'Paid', int $people = 2, bool $seated = false, int $cars = 0, array $payment = [], string $name = 'Juan Cruz'): Booking
    {
        $payment = Payment::create($payment + [
            'payment_amount' => 400, 'depart_total' => 400, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0,
            'payment_method' => 'Otc', 'payment_status' => $status, 'payment_date' => $status === 'Paid' ? '2027-02-28' : null,
        ]);
        $contact = ContactPerson::create(['name' => $name, 'phone' => '09123456789', 'email' => 'juan@example.com', 'address' => 'Zamboanga']);
        $first = null;

        foreach (is_array($sailings) ? $sailings : [$sailings] as $sailing) {
            $booking = Booking::create([
                'schedule_id' => $sailing->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id,
                'trip_type' => is_array($sailings) ? 'Round Trip' : 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
            ]);

            for ($i = 0; $i < $people; $i++) {
                $seat = $seated ? Seat::where(['schedule_id' => $sailing->id, 'class' => 'Economy', 'seat_status' => 'available'])->first() : null;
                $seat?->update(['seat_status' => 'booked']);
                $booking->passengers()->create([
                    'first_name' => 'Ana', 'middle_name' => '', 'last_name' => 'Cruz', 'gender' => 'Female', 'birthdate' => '1990-01-01',
                    'accommodation' => 'Economy', 'discount_type' => 'Regular', 'seat_id' => $seat?->id,
                ]);
            }

            if ($cars) {
                $booking->cargo()->create(['name' => 'Car', 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => $cars]);
            }

            $first ??= $booking;
        }

        return $first;
    }

    private function save(User $as, Booking $booking, array $data)
    {
        // The refusals of an earlier request must not count for this one
        session()->forget('errors');

        return $this->actingAs($as)->post(route('admin.booking.edit-process', ['booking' => $booking->id]), $data);
    }

    private function seatsLeft(Schedules $sailing): int
    {
        return Schedules::seatsLeft(collect([$sailing->load('ferries.fares')]))[$sailing->id]['Economy'];
    }

    // --- Money

    public function test_the_bookings_desk_never_takes_money_or_brings_a_cancelled_booking_back(): void
    {
        $pending = $this->book($this->sailing, 'Pending');
        $cancelled = $this->book($this->later, 'Canceled');

        foreach ([$this->agent, $this->admin] as $user) {
            $this->save($user, $pending, ['booking-status' => 'Paid', 'payment-method' => 'gcash'])->assertSessionHasErrors(['booking-status' => 'Take the payment on the Payments page.']);
            $this->save($user, $pending, ['payment-method' => 'gcash'])->assertSessionHasErrors('booking-status');
            $this->save($user, $cancelled, ['booking-status' => 'Paid'])->assertSessionHasErrors('booking-status');
            $this->save($user, $cancelled, ['booking-status' => 'Pending'])->assertSessionHasErrors('booking-status');
        }

        $this->assertSame(['Pending', 'Canceled'], [$pending->refresh()->status, $cancelled->refresh()->status]);
        $this->assertSame(['Pending', 'Otc'], [$pending->payment->payment_status, $pending->payment->payment_method]);

        // What the browser adds is ignored, the amount above all
        $this->save($this->agent, $pending, ['contact-name' => 'New Name', 'payment-amount' => 1])->assertRedirect(route('admin.booking', ['booking' => $pending->id]))->assertSessionHasNoErrors();
        $this->assertEquals(400, $pending->payment->refresh()->payment_amount);
    }

    public function test_customer_service_can_help_with_a_booking_but_never_touches_the_money(): void
    {
        $pending = $this->book($this->sailing, 'Pending');
        $paid = $this->book($this->later);

        $this->save($this->support, $pending, ['booking-status' => 'Paid'])->assertSessionHasErrors('booking-status');
        $this->save($this->support, $paid, ['booking-status' => 'Pending'])->assertForbidden();
        $this->save($this->support, $paid, ['payment-date' => '2027-02-01'])->assertForbidden();
        $this->save($this->support, $paid, ['schedule' => $this->sailing->id])->assertForbidden(); // adds the rebooking fee
        $this->assertSame(['Pending', 'Paid'], [$pending->refresh()->status, $paid->refresh()->status]);
        $this->assertSame($this->later->id, $paid->schedule_id);

        $this->save($this->support, $paid, ['contact-name' => 'maria santos', 'contact-email' => 'maria@example.com', 'payment-method' => 'otc'])->assertSessionHasNoErrors();
        $this->assertSame('Maria Santos', $paid->contactPerson->refresh()->name);
        $this->save($this->support, $paid, ['booking-status' => 'Canceled'])->assertForbidden();
        $this->save($this->support, $pending, ['booking-status' => 'Canceled'])->assertSessionHasNoErrors();
        $this->assertSame(['Canceled', 'Canceled'], [$pending->refresh()->status, $pending->payment->payment_status]);

        $this->actingAs(User::factory()->create(['type' => 6]))->get('/admin/bookings')->assertForbidden();
    }

    public function test_the_clerk_who_takes_cash_cannot_undo_rewrite_or_backdate_it(): void
    {
        $paid = $this->book($this->sailing);

        foreach ([['booking-status' => 'Canceled'], ['booking-status' => 'Pending'], ['payment-method' => 'gcash'], ['payment-date' => '2027-03-01']] as $change) {
            $this->save($this->agent, $paid, $change)->assertForbidden();
        }
        $this->assertSame('Paid', $paid->refresh()->status);

        $this->save($this->supervisor, $paid, ['payment-method' => 'gcash', 'payment-date' => '2027-02-20'])->assertSessionHasNoErrors();
        $this->assertSame(['Gcash', '2027-02-20'], [$paid->payment->refresh()->payment_method, substr($paid->payment->payment_date, 0, 10)]);

        $this->actingAs($this->agent)->get(route('admin.booking.edit', $paid->id))->assertOk()->assertSee('Only a supervisor can correct')->assertDontSee('id="cancel-booking"', false);
        $this->actingAs($this->supervisor)->get(route('admin.booking.edit', $paid->id))->assertOk()->assertSee('id="cancel-booking"', false)->assertSee('name="payment-date"', false);
    }

    public function test_cancelling_a_paid_booking_owes_a_refund_and_closes_the_payment(): void
    {
        $booking = $this->book($this->sailing);
        $this->save($this->supervisor, $booking, ['booking-status' => 'Canceled'])->assertSessionHasNoErrors();
        $this->assertSame(['Canceled', Payment::REFUND_DUE], [$booking->refresh()->status, $booking->payment->refresh()->payment_status]);

        foreach ([Payment::REFUND_DUE, 'Refunded'] as $state) {
            $booking->payment->update(['payment_status' => $state]);
            $this->save($this->admin, $booking, ['booking-status' => 'Paid'])->assertSessionHasErrors(['booking-status' => 'The money for this booking was refunded or is waiting to be. Make a new booking.']);
            $this->save($this->admin, $booking, ['payment-method' => 'gcash'])->assertSessionHasErrors('booking-status');
            session()->forget('errors');
            $this->actingAs($this->admin)->get(route('admin.booking.edit', $booking->id))->assertOk()->assertSee('needs a new booking')->assertDontSee('name="booking-status"', false);
        }

        // Cancelling a booking whose money was already given back does not owe it twice
        $repaid = $this->book($this->later, payment: ['payment_status' => 'Refunded']);
        $this->save($this->admin, $repaid, ['booking-status' => 'Canceled'])->assertSessionHasNoErrors();
        $this->assertSame(['Canceled', 'Refunded'], [$repaid->refresh()->status, $repaid->payment->payment_status]);
    }

    public function test_customer_service_moves_a_booking_when_moving_is_free(): void
    {
        Fee::query()->update(['rebooking_fee' => 0]);
        $booking = $this->book($this->sailing);

        $this->save($this->support, $booking, ['schedule' => $this->later->id])->assertSessionHasNoErrors();
        $this->assertSame($this->later->id, $booking->refresh()->schedule_id);
    }

    public function test_a_booking_settled_by_the_gateway_stays_paid_and_keeps_its_method(): void
    {
        $booking = $this->book($this->sailing, payment: ['paymongo_id' => 'pay_123', 'payment_method' => 'Gcash']);

        $this->save($this->admin, $booking, ['booking-status' => 'Pending'])->assertSessionHasErrors('booking-status');
        $this->save($this->admin, $booking, ['payment-method' => 'otc'])->assertSessionHasErrors('payment-method');
        $this->save($this->admin, $booking, ['payment-date' => '2027-02-01'])->assertSessionHasErrors('payment-method');
        $this->assertSame(['Paid', 'Gcash'], [$booking->refresh()->status, $booking->payment->refresh()->payment_method]);

        // Saving the form with the same values is fine
        $this->save($this->admin, $booking, ['booking-status' => 'Paid', 'payment-method' => 'gcash', 'contact-name' => 'New Name'])->assertSessionHasNoErrors();
    }

    // --- Places

    public function test_cancelling_frees_every_seat_and_the_vehicle_deck_on_both_legs(): void
    {
        $back = $this->sailing('2027-03-06', ['departure_port' => 'Isabela Port', 'arrival_port' => 'Zamboanga Port']);
        $booking = $this->book([$this->sailing, $back], seated: true, cars: 2);
        $this->assertSame([2, 2], [$this->seatsLeft($this->sailing), BookingCargo::vehiclesOn($back->id)]);

        $this->save($this->supervisor, $booking, ['booking-status' => 'Canceled'])->assertSessionHasNoErrors();

        foreach ([$this->sailing, $back] as $sailing) {
            $this->assertSame(4, $this->seatsLeft($sailing));
            $this->assertSame(0, BookingCargo::vehiclesOn($sailing->id));
        }
        $this->assertSame(0, Seat::where('seat_status', 'booked')->count());
        $this->assertSame(0, \App\Models\Passenger::whereNotNull('seat_id')->count());
        $this->assertSame(['Canceled'], Booking::pluck('status')->unique()->all());
        $this->assertSame(Payment::REFUND_DUE, $booking->payment->refresh()->payment_status);
    }

    public function test_moving_needs_room_on_the_vehicle_deck(): void
    {
        $booking = $this->book($this->sailing, people: 1, cars: 1);
        $rival = $this->book($this->later, people: 1, cars: 2);

        $this->save($this->agent, $booking, ['schedule' => $this->later->id])->assertSessionHasErrors('schedule');
        $rival->update(['status' => 'Canceled']);
        $this->save($this->agent, $booking, ['schedule' => $this->later->id])->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [BookingCargo::vehiclesOn($this->sailing->id), BookingCargo::vehiclesOn($this->later->id)]);
    }

    public function test_moving_needs_the_same_class_free_and_gives_the_old_seats_back(): void
    {
        $booking = $this->book($this->sailing, seated: true);
        $rival = $this->book($this->later, people: 3);

        $this->save($this->agent, $booking, ['schedule' => $this->later->id])->assertSessionHasErrors('schedule');
        $this->assertSame($this->sailing->id, $booking->refresh()->schedule_id);
        $this->assertSame(2, Seat::where('seat_status', 'booked')->count());

        $rival->update(['status' => 'Canceled']);
        $this->save($this->agent, $booking, ['schedule' => $this->later->id])->assertSessionHasNoErrors();
        $this->assertSame($this->later->id, $booking->refresh()->schedule_id);
        $this->assertSame([4, 2], [$this->seatsLeft($this->sailing), $this->seatsLeft($this->later)]);
        $this->assertSame([null, null], $booking->passengers()->pluck('seat_id')->all());
        $this->assertEquals([500, 100], [$booking->payment->refresh()->payment_amount, $booking->payment->service_total]);
    }

    public function test_a_booking_only_moves_to_an_open_sailing_of_its_own_vessel_and_route(): void
    {
        $booking = $this->book($this->sailing);
        $elsewhere = $this->sailing('2027-03-05', ['arrival_port' => 'Jolo Port']);
        $stopped = $this->sailing('2027-03-05', ['schedule_status' => 'Canceled']);
        $gone = $this->sailing('2027-02-20');

        foreach ([$elsewhere, $stopped, $gone] as $sailing) {
            $this->save($this->admin, $booking, ['schedule' => $sailing->id])->assertSessionHasErrors('schedule');
        }

        $back = $this->sailing('2027-03-04', ['departure_port' => 'Isabela Port', 'arrival_port' => 'Zamboanga Port']);
        $round = $this->book([$this->sailing, $back], people: 1);
        $this->save($this->agent, $round, ['schedule' => $this->later->id])->assertSessionHasErrors('schedule'); // would leave after its return
    }

    // --- Read-only trips

    public function test_a_departed_or_boarded_trip_is_read_only_except_for_administrators(): void
    {
        $departed = $this->book($this->sailing('2027-02-28'));
        $boarded = $this->book($this->sailing, seated: true);
        $boarded->passengers()->first()->forceFill(['boarded_at' => now()])->save();

        foreach ([$departed, $boarded] as $booking) {
            $this->save($this->agent, $booking, ['contact-name' => 'Changed'])->assertSessionHasErrors('booking-status');
            $this->save($this->supervisor, $booking, ['booking-status' => 'Canceled'])->assertSessionHasErrors('booking-status');
            $this->assertSame('Paid', $booking->refresh()->status);
            session()->forget('errors');
            $this->actingAs($this->agent)->get(route('admin.booking.edit', $booking->id))->assertOk()->assertSee('can no longer be changed');
            $this->save($this->admin, $booking, ['contact-name' => 'Changed'])->assertSessionHasNoErrors();
        }

        $this->actingAs($this->agent);
        Livewire::test(BookingSeats::class, ['bookingId' => $boarded->id])
            ->call('change', $boarded->passengers()->first()->id, Seat::where(['schedule_id' => $this->sailing->id, 'class' => 'Economy', 'seat_status' => 'available'])->value('id'))
            ->assertHasErrors('seat');
    }

    public function test_a_loaded_vehicle_locks_the_booking_and_does_not_sail_twice(): void
    {
        $booking = $this->book($this->sailing, cars: 1);
        $booking->cargo()->update(['loaded_at' => now()]);

        $this->save($this->agent, $booking, ['schedule' => $this->later->id])->assertSessionHasErrors('booking-status');
        $this->save($this->admin, $booking, ['schedule' => $this->later->id])->assertSessionHasNoErrors();
        $this->assertNull($booking->cargo()->first()->loaded_at);
    }

    public function test_a_new_phone_number_must_be_a_mobile_number_but_an_old_one_may_stay(): void
    {
        $booking = $this->book($this->sailing);
        $booking->contactPerson->update(['phone' => '+63 912 345 6789']);

        $this->save($this->support, $booking, ['contact-phone' => '1e5'])->assertSessionHasErrors('contact-phone');
        $this->save($this->support, $booking, ['contact-phone' => '+63 912 345 6789', 'contact-name' => 'New Name'])->assertSessionHasNoErrors();
        $this->save($this->support, $booking, ['contact-phone' => '09998887777'])->assertSessionHasNoErrors();
        $this->assertSame('09998887777', $booking->contactPerson->refresh()->phone);
    }

    // --- Seats

    public function test_a_seat_must_be_free_on_the_same_sailing_and_class_of_a_paid_booking(): void
    {
        $this->actingAs($this->support);
        $booking = $this->book($this->sailing);
        $passenger = $booking->passengers()->first();
        $seat = fn (Schedules $sailing, string $number) => Seat::where(['schedule_id' => $sailing->id, 'seat_number' => $number])->value('id');
        $page = Livewire::test(BookingSeats::class, ['bookingId' => $booking->id]);

        $page->call('change', $passenger->id, $seat($this->later, 'E1'))->assertHasErrors('seat');
        $page->call('change', $passenger->id, $seat($this->sailing, 'A1'))->assertHasErrors('seat');
        $page->call('change', $this->book($this->sailing, people: 1)->passengers()->first()->id, $seat($this->sailing, 'E1'))->assertHasErrors('seat');
        $this->assertSame(0, Seat::where('seat_status', 'booked')->count());

        $page->call('change', $passenger->id, $seat($this->sailing, 'E1'))->assertHasNoErrors()->assertSee('Seat updated');
        $page->call('change', $passenger->id, $seat($this->sailing, 'E2'))->assertHasNoErrors();
        $this->assertSame(['E2'], Seat::where('seat_status', 'booked')->pluck('seat_number')->all());

        $unpaid = $this->book($this->later, 'Pending', people: 1);
        Livewire::test(BookingSeats::class, ['bookingId' => $unpaid->id])
            ->call('change', $unpaid->passengers()->first()->id, $seat($this->later, 'E1'))->assertHasErrors('seat');

        $this->actingAs(User::factory()->create(['type' => 3]));
        Livewire::test(BookingSeats::class, ['bookingId' => $booking->id])->assertForbidden();
    }

    // --- The desk

    public function test_the_filters_count_and_the_opened_booking_survives_filters_and_pages(): void
    {
        $this->actingAs($this->agent);
        $today = $this->sailing('2027-03-01', ['departure_time' => '20:00']);
        $opened = $this->book($today, 'Pending', name: 'Opened Person');
        $this->book($this->sailing, payment: ['payment_method' => 'Gcash']);
        $this->book($this->sailing('2027-03-20'), 'Canceled');

        $desk = Livewire::test(BookingsTable::class)
            ->assertViewHas('counts', fn ($counts) => $counts == [
                'status' => ['' => 3, 'Canceled' => 1, 'Paid' => 1, 'Pending' => 1],
                'day' => ['' => 3, 'today' => 1, 'tomorrow' => 1, 'week' => 2],
                'channel' => ['' => 3, 'online' => 1, 'counter' => 2],
            ])
            ->assertSee('Pay by');

        $desk->call('show', $opened->id)->assertSet('open', (string) $opened->id)
            ->set('status', 'Paid')->assertViewHas('bookings', fn ($page) => $page->total() === 1)
            ->assertViewHas('shown', fn ($booking) => $booking->is($opened))->assertSee('Opened Person')
            ->set('channel', 'counter')->assertViewHas('bookings', fn ($page) => $page->total() === 0)->assertSee('Nothing matches')
            ->call('clearFilters')->assertViewHas('bookings', fn ($page) => $page->total() === 3);

        foreach (range(1, 20) as $n) {
            $this->book($this->later, 'Canceled', people: 1);
        }

        $desk->call('gotoPage', 2)->assertViewHas('shown', fn ($booking) => $booking->is($opened));
    }

    public function test_unpaid_bookings_are_listed_by_how_soon_their_hold_ends(): void
    {
        $this->actingAs($this->agent);
        $counter = $this->book($this->later, 'Pending', people: 1);
        $ended = $this->book($this->later, 'Pending', people: 1, payment: ['payment_method' => 'Gcash']);
        $this->travel(31)->minutes();
        $online = $this->book($this->later, 'Pending', people: 1, payment: ['payment_method' => 'Gcash']);

        Livewire::test(BookingsTable::class)->set('status', 'Pending')
            ->assertViewHas('bookings', fn ($page) => $page->pluck('id')->all() === [$online->id, $counter->id, $ended->id])
            ->assertSee('Hold ended');
    }

    public function test_only_roles_that_take_payments_are_offered_it(): void
    {
        $booking = $this->book($this->sailing, 'Pending');

        $counter = route('admin.record.payment', ['collect' => $booking->reference_number]);
        $this->actingAs($this->agent)->get('/admin/bookings?booking=' . $booking->id)->assertOk()->assertSee($counter)->assertSee('Take payment');
        $this->actingAs($this->agent)->get(route('admin.booking.edit', $booking->id))->assertOk()->assertSee($counter)->assertDontSee('name="payment-method"', false);

        $this->actingAs($this->support)->get('/admin/bookings?booking=' . $booking->id)->assertOk()->assertDontSee('Take payment')->assertSee($booking->reference_number);
        $this->actingAs($this->support)->get(route('admin.booking.edit', $booking->id))->assertOk()->assertDontSee('Take payment')->assertSee('name="contact-name"', false);
        $this->actingAs($this->support)->get('/admin/bookings?search=' . $booking->reference_number . '&booking=nonsense')->assertOk()->assertSee('Juan Cruz');
    }
}
