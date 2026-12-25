<?php

namespace Tests\Feature;

use App\Livewire\ScheduleSeats;
use App\Livewire\SchedulesTable;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SchedulesAdminTest extends TestCase
{
    use RefreshDatabase;

    private Ferries $ferry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // A Friday, 9 AM in Manila
        Carbon::setTestNow(Carbon::parse('2026-12-25 09:00', 'Asia/Manila'));

        $zamboanga = Ports::create(['name' => 'Zamboanga Port', 'location' => 'Zamboanga City']);
        $lamitan = Ports::create(['name' => 'Lamitan Port', 'location' => 'Lamitan']);
        $zamboanga->routes()->attach($lamitan->id, ['crossing_minutes' => 120]);
        $lamitan->routes()->attach($zamboanga->id, ['crossing_minutes' => 120]);

        $this->ferry = $this->ferry('MV Anata', ['Economy' => 6, 'Aircon' => 4]);
        $this->signIn(5); // operations manager: 'schedules' and 'sailings'
    }

    private function signIn(int $type): void
    {
        $this->actingAs(User::factory()->create(['type' => $type]));
    }

    private function ferry(string $name, array $classes): Ferries
    {
        $ferry = Ferries::factory()->create(['name' => $name, 'capacity' => array_sum($classes)]);

        foreach ($classes as $type => $seats) {
            Fares::create(['ferry_id' => $ferry->id, 'type' => $type, 'price' => 200, 'seats' => $seats]);
        }

        return $ferry;
    }

    private function form(array $changes = []): array
    {
        return $changes + [
            'origin' => 'Zamboanga Port', 'destination' => 'Lamitan Port', 'vessel' => $this->ferry->id,
            'start_date' => '2026-12-28', 'end_date' => '2027-01-03', 'days' => ['mo', 'we'],
            'departure_time' => '08:00', 'arrival_time' => '10:00',
        ];
    }

    private function create(array $changes = [])
    {
        return $this->post(route('admin.schedule.add-process'), $this->form($changes));
    }

    /** One sailing with its seats, made through the form. */
    private function sailing(array $changes = []): Schedules
    {
        $this->create($changes + ['end_date' => '2026-12-28', 'days' => ['mo']])->assertSessionHasNoErrors();

        return Schedules::latest('id')->first();
    }

    private function edit(Schedules $sailing, array $changes = [])
    {
        return $this->post(route('admin.schedule.edit-process', $sailing), $changes + [
            'origin' => $sailing->departure_port, 'destination' => $sailing->arrival_port, 'vessel' => $sailing->ferry_id,
            'start_date' => $sailing->departure_date, 'departure_time' => substr($sailing->departure_time, 0, 5),
            'arrival_time' => substr($sailing->arrival_time, 0, 5), 'schedule_status' => $sailing->schedule_status,
        ]);
    }

    /** A paid booking for one passenger, on a chosen seat when one is named. */
    private function book(Schedules $sailing, string $class = 'Economy', ?string $seat = null, string $status = 'Paid'): Passenger
    {
        $contact = ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09123456789', 'email' => 'juan@example.com', 'address' => 'Zamboanga']);
        $payment = Payment::create(['payment_amount' => 200, 'depart_total' => 200, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Gcash', 'payment_status' => $status]);
        $booking = Booking::create(['schedule_id' => $sailing->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id, 'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference()]);
        $chosen = $seat ? $this->seat($sailing, $seat) : null;
        $chosen?->update(['seat_status' => 'booked']);

        return Passenger::create(['booking_id' => $booking->id, 'first_name' => 'Maria', 'last_name' => 'Santos', 'birthdate' => '1990-01-01', 'gender' => 'Female', 'accommodation' => $class, 'seat_id' => $chosen?->id, 'discount_type' => 'Regular']);
    }

    private function seat(Schedules $sailing, string $number): Seat
    {
        return Seat::where('schedule_id', $sailing->id)->where('seat_number', $number)->firstOrFail();
    }

    // Creating

    public function test_a_run_creates_one_sailing_per_chosen_weekday_with_its_seats(): void
    {
        $this->create()->assertSessionHasNoErrors()->assertRedirect(route('admin.schedule', ['date' => '2026-12-28']));

        $this->assertSame(['2026-12-28', '2026-12-30'], Schedules::orderBy('departure_date')->pluck('departure_date')->all());
        $this->assertEquals(['Economy' => 6, 'Aircon' => 4], Schedules::first()->seats()->get()->countBy('class')->all());
        $this->assertSame(20, Seat::count());
    }

    public function test_an_arrival_earlier_than_the_departure_is_the_next_day(): void
    {
        $sailing = $this->sailing(['departure_time' => '18:00', 'arrival_time' => '02:00']);

        $this->assertSame('2026-12-29', $sailing->arrival_date);
    }

    public function test_classes_sharing_a_first_letter_get_distinct_seat_numbers(): void
    {
        $sailing = $this->sailing(['vessel' => $this->ferry('MV Nami', ['Economy' => 3, 'Executive' => 2])->id]);

        $this->assertSame(['E1', 'E2', 'E3', 'E4', 'E5'], $sailing->seats()->orderBy('id')->pluck('seat_number')->all());

        // The seeder numbers them the same way
        $sailing->seats()->delete();
        (new \Database\Seeders\Seat)->run();
        $this->assertSame(['E1', 'E2', 'E3', 'E4', 'E5'], $sailing->seats()->orderBy('id')->pluck('seat_number')->all());
    }

    public function test_origin_and_destination_must_differ(): void
    {
        $this->create(['destination' => 'Zamboanga Port'])->assertSessionHasErrors('destination');
        $this->assertSame(0, Schedules::count());
    }

    public function test_new_sailings_follow_the_routes_and_an_old_one_keeps_its_own(): void
    {
        $sailing = $this->sailing();
        Ports::firstWhere('name', 'Zamboanga Port')->routes()->updateExistingPivot(Ports::firstWhere('name', 'Lamitan Port')->id, ['is_active' => false]);

        $this->create(['start_date' => '2027-01-04', 'end_date' => '2027-01-10'])->assertSessionHasErrors('destination');
        $this->getJson(route('admin.schedule.ferry-info', $this->form()))->assertJsonValidationErrors('destination');
        $this->assertSame(1, Schedules::count());

        // Its time can still change; the switched off route is no reason to refuse that
        $this->edit($sailing, ['departure_time' => '09:00', 'arrival_time' => '11:00'])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('09:00', $sailing->fresh()->departure_time);
    }

    public function test_a_sailing_cannot_be_created_in_the_past(): void
    {
        // Today is Friday and 8 AM has gone; 10 AM has not
        $this->create(['start_date' => '2026-12-25', 'days' => ['fr']])->assertSessionHasErrors('start_date');
        $this->assertSame(0, Schedules::count());

        $this->create(['start_date' => '2026-12-25', 'days' => ['fr'], 'departure_time' => '10:00', 'arrival_time' => '12:00'])->assertSessionHasNoErrors();
    }

    public function test_the_number_of_sailings_created_at_once_is_capped(): void
    {
        $every = ['mo', 'tu', 'we', 'th', 'fr', 'sa', 'su'];

        $this->create(['end_date' => '9999-12-31', 'days' => $every])->assertSessionHasErrors('end_date');
        $this->create(['start_date' => '2026-12-28', 'end_date' => '2026-12-28', 'days' => ['tu']])->assertSessionHasErrors('days');
        $this->assertSame(0, Schedules::count());
    }

    public function test_a_vessel_cannot_have_overlapping_sailings_and_a_clash_creates_nothing(): void
    {
        $this->sailing(['start_date' => '2026-12-30', 'end_date' => '2026-12-30', 'days' => ['we'], 'departure_time' => '09:00', 'arrival_time' => '11:00', 'origin' => 'Lamitan Port', 'destination' => 'Zamboanga Port']);

        // Monday is free, Wednesday clashes: neither is created
        $this->create()->assertSessionHasErrors('vessel');
        $this->assertSame(1, Schedules::count());
        $this->assertSame(10, Seat::count());

        // Leaving the busy date out creates the rest, still checked
        $this->create(['skip' => ['2026-12-28']])->assertSessionHasErrors('vessel');
        $this->create(['skip' => ['2026-12-30']])->assertSessionHasNoErrors();
        $this->assertSame(1, Schedules::where('departure_date', '2026-12-28')->count());

        // Another vessel, or leaving the moment the other lands, is fine
        $this->create(['vessel' => $this->ferry('MV Nami', ['Economy' => 2])->id])->assertSessionHasNoErrors();
        $this->create(['departure_time' => '11:00', 'arrival_time' => '12:00'])->assertSessionHasNoErrors();
    }

    public function test_an_overnight_sailing_blocks_the_next_morning(): void
    {
        $this->sailing(['departure_time' => '22:00', 'arrival_time' => '06:00']);

        $this->create(['start_date' => '2026-12-29', 'end_date' => '2026-12-29', 'days' => ['tu'], 'departure_time' => '05:00', 'arrival_time' => '07:00'])
            ->assertSessionHasErrors('vessel');
    }

    public function test_a_cancelled_sailing_leaves_its_vessel_free_but_cannot_come_back_onto_a_taken_time(): void
    {
        $first = $this->sailing();
        $this->edit($first, ['schedule_status' => 'Canceled'])->assertSessionHasNoErrors();
        $this->sailing();

        $this->edit($first->fresh(), ['schedule_status' => 'In Progress'])->assertSessionHasErrors('vessel');
        $this->assertSame('Canceled', $first->fresh()->schedule_status);
    }

    public function test_a_vessel_without_fares_cannot_be_scheduled(): void
    {
        $this->create(['vessel' => $this->ferry('MV Bare', [])->id])->assertSessionHasErrors('vessel');
        $this->assertSame(0, Schedules::count());
    }

    public function test_the_preview_shows_what_saving_would_do(): void
    {
        $this->sailing(['start_date' => '2026-12-30', 'end_date' => '2026-12-30', 'days' => ['we']]);

        $sailings = $this->getJson(route('admin.schedule.ferry-info', $this->form()))->assertOk()->json('sailings');

        $this->assertSame(['2026-12-28', '2026-12-30'], array_column($sailings, 'date'));
        $this->assertNull($sailings[0]['problem']);
        $this->assertStringContainsString('MV Anata is sailing', $sailings[1]['problem']);
        $this->getJson(route('admin.schedule.ferry-info', $this->form(['end_date' => '9999-12-31'])))->assertJson(['tooMany' => true]);
    }

    // Changing

    public function test_a_change_to_a_booked_sailing_needs_the_bookings_confirmed(): void
    {
        $sailing = $this->sailing();
        $this->book($sailing, seat: 'E1');

        $this->edit($sailing, ['departure_time' => '07:00'])->assertSessionHasErrors('confirm_bookings');
        $this->edit($sailing, ['departure_time' => '07:00', 'confirm_bookings' => 5])->assertSessionHasErrors('confirm_bookings');
        $this->assertStringStartsWith('08:00', $sailing->fresh()->departure_time);

        $this->edit($sailing, ['departure_time' => '07:00', 'confirm_bookings' => 1])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('07:00', $sailing->fresh()->departure_time);
        $this->assertSame('booked', $this->seat($sailing, 'E1')->seat_status);
    }

    public function test_an_edit_keeps_the_seats_when_the_vessel_stays(): void
    {
        $sailing = $this->sailing();
        $ids = $sailing->seats()->pluck('id')->all();

        $this->edit($sailing, ['start_date' => '2026-12-31'])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-31', $sailing->fresh()->departure_date);
        $this->assertSame($ids, $sailing->seats()->pluck('id')->all());
    }

    public function test_an_edit_can_neither_clash_nor_move_into_the_past_nor_move_a_sailing_that_left(): void
    {
        $this->sailing();
        $other = $this->sailing(['departure_time' => '12:00', 'arrival_time' => '14:00']);

        $this->edit($other, ['departure_time' => '09:00', 'arrival_time' => '11:00'])->assertSessionHasErrors('vessel');
        $this->edit($other, ['start_date' => '2026-12-24'])->assertSessionHasErrors('start_date');
        $this->edit($other, ['schedule_status' => 'Completed'])->assertSessionHasErrors('schedule_status');

        Carbon::setTestNow(Carbon::parse('2026-12-29 09:00', 'Asia/Manila'));
        $this->edit($other, ['start_date' => '2026-12-31'])->assertSessionHasErrors('start_date');
        $this->edit($other, ['schedule_status' => 'Completed'])->assertSessionHasNoErrors();
    }

    public function test_a_new_vessel_keeps_booked_seats_and_must_have_room_for_everyone(): void
    {
        $sailing = $this->sailing();
        $passenger = $this->book($sailing, seat: 'E5');
        $this->book($sailing); // paid, no seat chosen yet

        $small = $this->ferry('MV Tiny', ['Economy' => 1, 'Aircon' => 4]);
        $this->edit($sailing, ['vessel' => $small->id, 'confirm_bookings' => 2])->assertSessionHasErrors('vessel');

        $nami = $this->ferry('MV Nami', ['Economy' => 3]);
        $this->edit($sailing, ['vessel' => $nami->id, 'confirm_bookings' => 2])->assertSessionHasNoErrors();

        $this->assertSame($passenger->seat_id, $this->seat($sailing, 'E5')->id);
        $this->assertSame(['Economy' => 3], $sailing->seats()->get()->countBy('class')->all());
        $this->assertSame([$nami->id], $sailing->seats()->distinct()->pluck('ferry_id')->all());
        $this->assertSame(1, Schedules::seatsLeft(collect([$sailing->fresh('ferries.fares')]))[$sailing->id]['Economy']);
    }

    public function test_cancelling_a_booked_sailing_lists_the_bookings_and_releases_nothing(): void
    {
        $sailing = $this->sailing();
        $passenger = $this->book($sailing, seat: 'E1');

        $this->edit($sailing, ['schedule_status' => 'Canceled'])->assertSessionHasErrors('confirm_bookings');
        $this->assertSame('In Progress', $sailing->fresh()->schedule_status);

        $this->edit($sailing, ['schedule_status' => 'Canceled', 'confirm_bookings' => 1])
            ->assertRedirect(route('admin.schedule.edit', $sailing))
            ->assertSessionHas('success', fn ($message) => str_contains($message, '1 booking (1 passenger)'));

        $this->assertSame('Canceled', $sailing->fresh()->schedule_status);
        $this->assertSame('Paid', $passenger->booking->fresh()->status);
        $this->assertSame('booked', $this->seat($sailing, 'E1')->seat_status);

        $this->get(route('admin.schedule.edit', $sailing))->assertOk()->assertSee($passenger->booking->reference_number)->assertDontSee('>Canceled<', false);
    }

    public function test_only_a_sailing_without_bookings_can_be_deleted(): void
    {
        $sailing = $this->sailing();
        $this->book($sailing, status: 'Canceled');

        $this->delete(route('admin.schedule.delete', $sailing))->assertSessionHas('error');
        $this->assertModelExists($sailing);

        $empty = $this->sailing(['departure_time' => '12:00', 'arrival_time' => '14:00']);
        $this->delete(route('admin.schedule.delete', $empty))->assertSessionHas('success');
        $this->assertModelMissing($empty);
        $this->assertSame(0, Seat::where('schedule_id', $empty->id)->count());
    }

    // Seats

    public function test_a_seat_a_passenger_holds_cannot_be_freed_or_changed(): void
    {
        $sailing = $this->sailing();
        $this->book($sailing, seat: 'E1');
        $seat = $this->seat($sailing, 'E1');

        $this->post(route('admin.schedule.seats.edit', $seat), ['seat_status' => 'available'])->assertSessionHas('error');
        $this->post(route('admin.schedule.seats.edit', $seat), ['seat_number' => 'Z9'])->assertSessionHas('error');
        $this->post(route('admin.schedule.seats.edit', $seat), ['class' => 'Aircon'])->assertSessionHasErrors('class');

        $this->assertSame(['E1', 'Economy', 'booked'], array_values($seat->fresh()->only('seat_number', 'class', 'seat_status')));
    }

    public function test_a_free_seat_can_be_renumbered_and_taken_off_sale_and_put_back(): void
    {
        $sailing = $this->sailing();
        $seat = $this->seat($sailing, 'E2');

        $this->post(route('admin.schedule.seats.edit', $seat), ['seat_number' => 'E1'])->assertSessionHasErrors('seat_number');
        $this->post(route('admin.schedule.seats.edit', $seat), ['seat_number' => 'E20'])->assertSessionHas('success');
        $this->post(route('admin.schedule.seats.edit', $seat), ['seat_status' => 'booked'])->assertSessionHas('success');
        $this->assertSame(['E20', 'booked'], array_values($seat->fresh()->only('seat_number', 'seat_status')));

        $this->post(route('admin.schedule.seats.edit', $seat), ['seat_status' => 'available'])->assertSessionHas('success');
        $this->assertSame('available', $seat->fresh()->seat_status);
    }

    public function test_the_last_seat_of_a_sold_out_class_cannot_be_taken_off_sale(): void
    {
        $sailing = $this->sailing(['vessel' => $this->ferry('MV Nami', ['Economy' => 1])->id]);
        $this->book($sailing); // paid, still has to choose the only seat

        $this->post(route('admin.schedule.seats.edit', $this->seat($sailing, 'E1')), ['seat_status' => 'booked'])->assertSessionHas('error');
        $this->assertSame('available', $this->seat($sailing, 'E1')->seat_status);
    }

    public function test_all_seats_are_only_deleted_or_added_while_none_is_booked_and_never_twice(): void
    {
        $sailing = $this->sailing();
        $add = fn () => $this->post(route('admin.schedule.seats.add-process', $sailing));
        $deleteAll = fn () => $this->delete(route('admin.schedule.seats-deleteall', $sailing));

        $add()->assertSessionHas('error');
        $this->assertSame(10, $sailing->seats()->count());

        $deleteAll()->assertSessionHas('success');
        $add()->assertSessionHas('success');
        $add()->assertSessionHas('error');
        $this->assertSame(10, $sailing->seats()->count());

        // Someone paid but has no seat yet: deleting would leave them nothing to choose
        $passenger = $this->book($sailing);
        $deleteAll()->assertSessionHas('error');

        $this->seat($sailing, 'E3')->update(['seat_status' => 'booked']);
        $passenger->update(['seat_id' => $this->seat($sailing, 'E3')->id]);
        $this->seat($sailing, 'E6')->delete();
        $deleteAll()->assertSessionHas('error');
        $add()->assertSessionHas('error');
        $this->assertSame(9, $sailing->seats()->count());
    }

    // Pages and access

    public function test_a_role_without_sailings_sees_schedules_but_cannot_change_them(): void
    {
        $sailing = $this->sailing();
        $this->book($sailing, seat: 'E1');
        $this->signIn(4); // cargo officer: 'schedules', not 'sailings' or 'passengers'

        $this->get(route('admin.schedule', ['date' => '2026-12-28']))->assertOk()->assertSee('MV Anata')
            ->assertDontSee(route('admin.schedule.add'))->assertDontSee(route('admin.schedule.edit', $sailing));
        $this->get(route('admin.schedule.seats', $sailing))->assertOk();
        Livewire::test(ScheduleSeats::class, ['scheduleId' => $sailing->id])
            ->set('seatId', $this->seat($sailing, 'E1')->id)->assertDontSee('Santos');

        $this->get(route('admin.schedule.add'))->assertForbidden();
        $this->create()->assertForbidden();
        $this->edit($sailing)->assertForbidden();
        $this->delete(route('admin.schedule.delete', $sailing))->assertForbidden();

        $this->signIn(6); // finance officer: neither
        $this->get(route('admin.schedule'))->assertForbidden();
        Livewire::test(SchedulesTable::class)->assertForbidden();
    }

    public function test_the_week_and_the_day_board_count_real_sailings_and_seats(): void
    {
        $sailing = $this->sailing();
        $this->book($sailing, seat: 'E1');
        $this->book($sailing, 'Aircon');
        $cancelled = $this->sailing(['departure_time' => '12:00', 'arrival_time' => '14:00']);
        $cancelled->update(['schedule_status' => 'Canceled']);

        Livewire::test(SchedulesTable::class)
            ->call('showDay', '2026-12-28')
            ->assertSee($sailing->schedule_number)
            ->assertViewHas('days', fn ($days) => $days[0]['sailings'] === 1 && $days[0]['canceled'] === 1 && $days[0]['sold'] === 2 && $days[0]['seats'] === 10)
            ->assertViewHas('booked', fn ($booked) => $booked->has($sailing->id) && ! $booked->has($cancelled->id));
    }

    public function test_searching_lists_sailings_of_every_day(): void
    {
        $sailing = $this->sailing();

        Livewire::test(SchedulesTable::class)
            ->set('search', 'anata lamitan')
            ->assertViewHas('mode', 'upcoming')
            ->assertSee($sailing->schedule_number)
            ->assertViewHas('counts', fn ($counts) => $counts->all() === ['upcoming' => 1, 'past' => 0, 'canceled' => 0])
            ->set('search', 'nothing here')
            ->assertDontSee($sailing->schedule_number)
            ->call('clearFilters')
            ->assertViewHas('mode', '');
    }

    public function test_the_seat_plan_says_who_sits_where(): void
    {
        $sailing = $this->sailing();
        $this->book($sailing, seat: 'E1');

        Livewire::test(ScheduleSeats::class, ['scheduleId' => $sailing->id])
            ->set('seatId', $this->seat($sailing, 'E1')->id)
            ->assertSee('Maria Santos')
            ->set('seatId', $this->seat($sailing, 'E2')->id)
            ->assertSee('Take off sale');
    }

    public function test_the_add_form_opens(): void
    {
        $this->get(route('admin.schedule.add'))->assertOk()->assertSee('MV Anata')->assertSee('Zamboanga City');
    }
}
