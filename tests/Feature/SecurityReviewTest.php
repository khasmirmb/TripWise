<?php

namespace Tests\Feature;

use App\Livewire\BookingSeats;
use App\Livewire\BookingsTable;
use App\Livewire\CargoDeck;
use App\Livewire\MessagesInbox;
use App\Livewire\PassengersTable;
use App\Livewire\PaymentsTable;
use App\Livewire\SailingPicker;
use App\Livewire\ScheduleSeats;
use App\Livewire\SeatPicker;
use App\Livewire\TicketScanner;
use App\Livewire\Till;
use App\Livewire\TripSearch;
use App\Livewire\WalkInBooking;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Fee;
use App\Models\Ferries;
use App\Models\Message;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\Setting;
use App\Models\User;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

/** Attacks on the finished parts. A test that fails here is an open hole. */
class SecurityReviewTest extends TestCase
{
    use RefreshDatabase;

    private const ZAM = 'Zamboanga Port';
    private const ISA = 'Isabela Port';
    private const XSS = '"><script>alert(1)</script><img src=x onerror=alert(2)>';

    private const XSS_SHORT = '<img src=x onerror=alert(1)>';

    private Ferries $ferry;
    private Schedules $out;
    private Schedules $later;
    private Schedules $back;
    private Fares $economy;
    private Fares $cabin;
    private CargoRate $car;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila'));

        Ports::create(['name' => self::ZAM, 'location' => 'Zamboanga City']);
        Ports::create(['name' => self::ISA, 'location' => 'Isabela']);
        Fee::create(['rebooking_fee' => 100]);

        $this->ferry = Ferries::factory()->create(['vehicle_capacity' => 2]);
        $this->economy = Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Economy', 'price' => 150, 'seats' => 4]);
        $this->cabin = Fares::create(['ferry_id' => $this->ferry->id, 'type' => 'Cabin', 'price' => 900, 'seats' => 4]);
        $this->car = CargoRate::firstOrCreate(['name' => 'Test car', 'category' => 'vehicle'], ['price' => 1500, 'is_active' => true]);
        $this->out = $this->sailing(self::ZAM, self::ISA, '2026-12-26');
        $this->later = $this->sailing(self::ZAM, self::ISA, '2026-12-30');
        $this->back = $this->sailing(self::ISA, self::ZAM, '2026-12-28');
    }

    private function sailing(string $from, string $to, string $date, array $with = []): Schedules
    {
        $sailing = Schedules::factory()->create($with + [
            'ferry_id' => $this->ferry->id, 'departure_port' => $from, 'arrival_port' => $to, 'schedule_status' => 'In Progress',
            'departure_date' => $date, 'arrival_date' => $date, 'departure_time' => '08:00:00', 'arrival_time' => '10:00:00',
        ]);

        foreach (['Economy' => 'E', 'Cabin' => 'C'] as $class => $letter) {
            foreach (range(1, 4) as $n) {
                Seat::create(['ferry_id' => $this->ferry->id, 'schedule_id' => $sailing->id, 'seat_number' => "$letter$n", 'class' => $class, 'seat_status' => 'available']);
            }
        }

        return $sailing->fresh();
    }

    /** A real upload: Laravel's fake one reports the type its name suggests, not what is inside. */
    private function upload(string $name, string $content): UploadedFile
    {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'sec'), $content);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    /** @param  Schedules[]  $legs */
    private function book(array $legs, int $people = 1, string $status = 'Paid', array $payment = [], array $person = []): Booking
    {
        $contact = ContactPerson::create(['name' => 'Private Person', 'phone' => '09123456789', 'email' => 'private@example.com', 'address' => 'Secret Street 12']);
        $payment = Payment::create($payment + ['payment_amount' => 150, 'depart_total' => 150, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Gcash', 'payment_status' => $status]);

        foreach ($legs as $leg) {
            $booking = Booking::create([
                'schedule_id' => $leg->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id,
                'trip_type' => count($legs) > 1 ? 'Round Trip' : 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
            ]);

            for ($i = 0; $i < $people; $i++) {
                $booking->passengers()->create($person + ['first_name' => "Hidden$i", 'middle_name' => '', 'last_name' => 'Surname', 'gender' => 'Female', 'birthdate' => '1990-01-01', 'accommodation' => 'Economy', 'discount_type' => 'Regular']);
            }
        }

        return Booking::where('payment_id', $payment->id)->orderBy('id')->first();
    }

    private function user(?int $type): User
    {
        return User::factory()->create(['type' => $type ?? 99]);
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

    private function reachPayment(int $party = 2, array $cargo = [], array $details = []): void
    {
        $this->search(['passenger' => $party, 'cargo' => $cargo])->assertOk();
        Livewire::test(SailingPicker::class)->call('select', 'depart', $this->out->id, $this->economy->id)->call('proceed')->assertHasNoErrors();
        $this->post('/booking/payment', $this->details($party, $details))->assertOk();
    }

    private function pay(string $method = 'counter', array $with = [])
    {
        return $this->from('/booking/payment')->post('/booking/process', $with + ['payment_method' => $method]);
    }

    private function rebook(Booking $booking, Schedules $to, string $method = 'gcash')
    {
        return $this->from('/booking/manage')->post(route('booking.rebook.payment-process', [$booking->id, $to->id]), ['payment_method' => $method, 'reference' => $booking->reference_number]);
    }

    private function settleRebook(Booking $booking, Schedules $to): bool
    {
        $checkout = PaymentGateway::checkout(100, 'gcash', ['type' => 'rebook', 'payment_id' => $booking->payment_id, 'booking_id' => $booking->id, 'schedule_id' => $to->id], '/', '/');

        return PaymentGateway::settle((object) (['status' => 'paid', 'payment_id' => 'pay_fee', 'paid_at' => time()] + (array) $checkout));
    }

    // ---- Public booking

    public function test_values_made_up_in_the_browser_do_not_change_the_price(): void
    {
        $this->reachPayment(party: 2, cargo: [$this->car->id => ['quantity' => 1, 'details' => 'ABC 123', 'price' => 1, 'unit_price' => 1]]);
        $this->pay('counter', ['total' => 1, 'payment_amount' => 1, 'dep_sched_price' => 1, 'totalDiscount' => 9999, 'service_total' => -500, 'payment_status' => 'Paid', 'status' => 'Paid'])
            ->assertRedirect(route('booking.otc'));

        $this->assertEquals(2 * 150 + 1500, Payment::sole()->payment_amount);
        $this->assertSame('Pending', Payment::sole()->payment_status);
        $this->assertSame('Pending', Booking::sole()->status);
    }

    public function test_strange_numbers_are_refused_and_never_an_error_page(): void
    {
        foreach ([0, -1, 21, 999999999999, '1e3', '2.5', 'abc', [2], null, ' '] as $party) {
            $this->search(['passenger' => $party])->assertRedirect('/booking/search')->assertSessionHasErrors('passenger');
        }
        foreach ([-1, 6, 99999999999, '1.5', [1]] as $quantity) {
            $this->search(['cargo' => [$this->car->id => ['quantity' => $quantity, 'details' => 'ABC 123']]])->assertRedirect('/booking/search')->assertSessionHasErrors();
        }
        foreach ([99999 => 1, 'x' => 1, "0{$this->car->id}" => 1, "{$this->car->id} or 1=1" => 1] as $id => $quantity) {
            $this->search(['cargo' => [$id => ['quantity' => $quantity, 'details' => 'ABC 123']]])->assertRedirect('/booking/search')->assertSessionHasErrors('cargo');
        }
        $this->search(['cargo' => 'x'])->assertRedirect('/booking/search')->assertSessionHasErrors('cargo');
        $this->search(['cargo' => ['x']])->assertRedirect('/booking/search')->assertSessionHasErrors();
        foreach (['2026-12-24', '2020-01-01', '2026-02-31', '26/12/2026', ['2026-12-26']] as $date) {
            $this->search(['depart_date' => $date])->assertRedirect('/booking/search')->assertSessionHasErrors('depart_date');
        }
        $this->search(['origin' => ['x']])->assertRedirect('/booking/search')->assertSessionHasErrors('origin');
        $this->search(['type' => 'Free'])->assertRedirect('/booking/search')->assertSessionHasErrors('type');
        $this->assertNull(session('passenger'));
    }

    public function test_passenger_fields_as_lists_are_refused_and_never_an_error_page(): void
    {
        $this->reachPayment(party: 1);

        foreach (['firstname1', 'middlename1', 'lastname1', 'gender1', 'birthday1', 'fare_type1', 'contact-person', 'phone', 'email', 'address'] as $field) {
            $this->from('/booking/passenger')->post('/booking/payment', [$field => ['x']] + $this->details(1))->assertRedirect('/booking/passenger')->assertSessionHasErrors($field);
        }
    }

    public function test_the_picker_only_takes_sailings_of_the_searched_trip_and_their_own_classes(): void
    {
        $other = Fares::create(['ferry_id' => Ferries::factory()->create()->id, 'type' => 'Economy', 'price' => 1, 'seats' => 50]);
        $gone = $this->sailing(self::ZAM, self::ISA, '2026-12-25', ['departure_time' => '09:00:00']);
        $canceled = $this->sailing(self::ZAM, self::ISA, '2026-12-27', ['schedule_status' => 'Canceled']);
        $this->search()->assertOk();

        $picker = Livewire::test(SailingPicker::class);
        foreach ([[$this->back->id, $this->economy->id], [$gone->id, $this->economy->id], [$canceled->id, $this->economy->id], [$this->out->id, $other->id], [999999, 1], [-1, -1], [0, 0]] as [$sailing, $fare]) {
            $picker->call('select', 'depart', $sailing, $fare)->assertHasErrors('depart');
        }
        $this->assertNull(session('dep_sched_id'));

        $picker->set('day', ['depart' => 'not-a-day', 'x' => ['y']])->assertOk();
        $picker->set('stage', self::XSS)->assertOk()->assertDontSeeHtml('<script>alert(1)');
        Livewire::test(SailingPicker::class)->call('select', 'return', $this->back->id, $this->economy->id)->assertNotFound();
    }

    public function test_the_search_calendar_survives_values_from_the_browser(): void
    {
        foreach (['origin' => self::XSS, 'destination' => self::XSS, 'departDate' => 'zzz', 'returnDate' => '9999-99-99', 'type' => self::XSS, 'month' => 'zzz'] as $property => $value) {
            Livewire::test(TripSearch::class)->set('origin', self::ZAM)->set('destination', self::ISA)->set($property, $value)->assertOk()->assertDontSeeHtml('<script>alert(1)');
        }
        foreach (['zzz', '', '99999-01-01', '2026-13-45'] as $junk) {
            Livewire::test(TripSearch::class)->set('origin', self::ZAM)->set('destination', self::ISA)->call('pickDay', $junk)->call('showMonth', $junk)->assertOk();
        }
    }

    public function test_a_chosen_sailing_is_judged_again_after_the_online_cut_off(): void
    {
        Setting::put(['cutoff_minutes' => 60]);
        $this->reachPayment();
        Carbon::setTestNow(Carbon::parse('2026-12-26 07:30', 'Asia/Manila'));

        $this->pay()->assertRedirect(route('booking.schedule.show'));
        $this->assertSame(0, Booking::count());
    }

    public function test_a_way_to_pay_that_is_switched_off_is_refused_everywhere(): void
    {
        $booking = $this->book([$this->out]);
        Setting::put(['pay_gcash' => false, 'pay_counter' => false]);
        $this->reachPayment();

        foreach (['gcash', 'counter', 'otc', 'free', ['card']] as $method) {
            $this->from('/booking/payment')->post('/booking/process', ['payment_method' => $method])->assertRedirect('/booking/payment')->assertSessionHasErrors('payment_method');
        }
        $this->rebook($booking, $this->later)->assertSessionHasErrors('payment_method');
        $this->assertSame(1, Booking::count());
    }

    /**
     * Pay-at-the-port bookings, which hold for hours. Online checkouts still get through for their short hold:
     * a cap on those is the owner's choice, because families can share one connection.
     */
    public function test_one_visitor_cannot_fill_a_ferry_with_bookings_nobody_pays(): void
    {
        $this->economy->update(['seats' => 80]);
        Seat::where('schedule_id', $this->out->id)->delete();

        // Within the limits on requests. Every booking holds its places until the counter hold runs out
        for ($try = 0; $try < 4; $try++) {
            $this->flushSession();
            $this->reachPayment(party: 20, details: ['email' => "someone$try@example.com", 'confirm-email' => "someone$try@example.com"]);
            $this->pay();
        }

        $left = Schedules::seatsLeft(Schedules::with('ferries.fares')->findMany([$this->out->id]))[$this->out->id]['Economy'];
        $this->assertGreaterThan(0, $left, 'Four unpaid bookings from one address took all 80 seats');
    }

    public function test_the_live_seat_counts_answer_only_what_a_page_was_given(): void
    {
        $url = Schedules::liveUrl([$this->out->id]);
        $this->book([$this->out]);

        $this->get($url)->assertOk()->assertDontSee('Hidden0')->assertDontSee('private@example.com');
        foreach ([str_replace('ids=', 'ids=9', $url), "$url&own=1", '/seats/live?ids=1', "$url&ids[]=2"] as $changed) {
            $this->get($changed)->assertForbidden();
        }
    }

    // ---- Seats

    public function test_seats_only_of_the_own_class_and_sailing_and_only_by_the_owner(): void
    {
        $booking = $this->book([$this->out], 2);
        $stranger = $this->book([$this->out]);
        $seat = fn (Schedules $on, string $number) => Seat::where('schedule_id', $on->id)->where('seat_number', $number)->value('id');
        $picker = fn () => Livewire::test(SeatPicker::class, ['bookingId' => $booking->id, 'reference' => $booking->reference_number]);

        foreach ([$seat($this->out, 'C1'), $seat($this->later, 'E1'), 999999, -1] as $id) {
            $picker()->call('claim', $id)->assertHasErrors('seat');
        }
        // A passenger of another booking: the picker goes back to its own first passenger
        $picker()->set('passengerId', $stranger->passengers[0]->id)->call('claim', $seat($this->out, 'E1'));
        $this->assertNull($stranger->passengers[0]->fresh()->seat_id);
        Passenger::query()->update(['seat_id' => null]);

        foreach (['', 'wrong', null, '%', '____-___________'] as $reference) {
            Livewire::test(SeatPicker::class, ['bookingId' => $booking->id, 'reference' => $reference])
                ->assertDontSee('Hidden0')->set('passengerId', $booking->passengers[0]->id)->call('claim', $seat($this->out, 'E2'));
        }
        $this->assertNull($booking->passengers[0]->fresh()->seat_id);

        foreach (['bookingId' => $stranger->id, 'reference' => 'x', 'label' => 'x'] as $locked => $value) {
            try {
                $picker()->set($locked, $value);
                $this->fail("$locked can be changed in the browser");
            } catch (\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException) {
            }
        }

        Carbon::setTestNow(Carbon::parse('2026-12-26 08:00', 'Asia/Manila'));
        $picker()->call('claim', $seat($this->out, 'E3'))->assertHasErrors('seat');
    }

    // ---- Looking up and changing a booking

    public function test_a_booking_opens_only_with_its_own_reference(): void
    {
        $booking = $this->book([$this->out]);
        $mine = $this->book([$this->out]);
        $pages = fn ($reference) => [
            route('booking.seats', [$booking->id, $reference]),
            route('booking.rebook', [$booking->id, $reference, $this->out->schedule_number]),
            route('booking.rebook.payment', [$booking->id, $reference, $this->out->schedule_number]) . '?schedule=' . $this->later->id,
            route('generate.pdf', ['booking' => $booking->id, 'reference' => $reference]),
        ];

        foreach (['wrong', $mine->reference_number, '%', '-', '0'] as $reference) {
            foreach ($pages($reference) as $page) {
                $answer = $this->get($page);
                $this->assertContains($answer->status(), [302, 404], $page);
                $answer->assertDontSee('Hidden0')->assertDontSee('private@example.com')->assertDontSee('Secret Street');
            }
            $this->rebook($booking->forceFill(['reference_number' => $reference]), $this->later)->assertRedirect()->assertSessionMissing('checkout_id');
            $booking->refresh();
        }
        $this->get('/generate-pdf?booking=' . $booking->id)->assertNotFound();
        $this->get('/generate-pdf?booking[]=1&reference[]=x')->assertNotFound();
        $this->get('/generate-pdf')->assertNotFound();
    }

    public function test_guessing_references_is_limited_and_tells_nothing(): void
    {
        $booking = $this->book([$this->out]);
        $find = fn ($reference, $email) => $this->from('/booking/manage')->post(route('booking.manage.find'), ['booking_reference' => $reference, 'email' => $email]);

        $find($booking->reference_number, 'someone@else.com')->assertSessionHas('error', $known = 'No booking matches that reference number and email.');
        $find('nope-nope', 'private@example.com')->assertSessionHas('error', $known);
        $find('%', 'private@example.com')->assertSessionHas('error', $known);
        $find(['x'], 'private@example.com')->assertSessionHasErrors('booking_reference');

        for ($i = 0; $i < 26; $i++) {
            $find("guess-$i", 'private@example.com');
        }
        $find('guess-x', 'private@example.com')->assertStatus(429);
        $this->get(route('booking.seats', [$booking->id, 'guess']))->assertStatus(429);
    }

    public function test_the_first_half_of_a_round_trip_cannot_be_moved_after_its_return(): void
    {
        $booking = $this->book([$this->out, $this->back]);

        $this->rebook($booking, $this->later); // departure 30 Dec, return 28 Dec
        $this->assertNull(session('checkout_id'), 'A departure after the return trip was offered for payment');
    }

    public function test_a_booking_whose_vehicle_is_on_board_cannot_be_moved(): void
    {
        $booking = $this->book([$this->out]);
        BookingCargo::create(['booking_id' => $booking->id, 'cargo_rate_id' => $this->car->id, 'name' => 'Car', 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => 1, 'loaded_at' => now()]);

        $this->rebook($booking, $this->later);
        $this->assertNull(session('checkout_id'), 'The car is on the old ferry and the booking moved to another');
    }

    // ---- Payments

    public function test_a_payment_is_in_the_ledger_on_its_manila_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 07:30', 'Asia/Manila')); // still the 24th in UTC
        $booking = $this->book([$this->out], status: 'Pending');
        $checkout = PaymentGateway::checkout(150, 'gcash', ['type' => 'booking', 'payment_id' => $booking->payment_id], '/', '/');

        $this->assertTrue(PaymentGateway::settle((object) (['status' => 'paid', 'payment_id' => 'pay_1', 'paid_at' => now()->timestamp] + (array) $checkout)));
        $this->assertStringStartsWith('2026-12-25', (string) $booking->payment->fresh()->payment_date);
    }

    public function test_the_first_gateway_reference_is_kept_when_a_rebooking_fee_is_paid(): void
    {
        $booking = $this->book([$this->out], payment: ['paymongo_id' => 'pay_ticket']);

        $this->assertTrue($this->settleRebook($booking, $this->later));
        $this->assertSame('pay_ticket', $booking->payment->fresh()->paymongo_id, 'A refund of the ticket needs the reference of the payment for the ticket');
    }

    public function test_a_payment_that_settles_late_counts_deck_spaces_not_vehicles(): void
    {
        if (! CargoRate::hasLimits()) {
            $this->markTestSkipped('No deck spaces yet.');
        }

        $this->ferry->update(['vehicle_capacity' => 3]);
        $line = ['cargo_rate_id' => $this->car->id, 'name' => 'Truck', 'category' => 'vehicle', 'unit_price' => 1, 'quantity' => 1, 'deck_spaces' => 2];
        $booking = $this->book([$this->out], status: 'Pending');
        $booking->cargo()->create($line);
        $checkout = PaymentGateway::checkout(150, 'gcash', ['type' => 'booking', 'payment_id' => $booking->payment_id], '/', '/');

        Booking::whereKey($booking->id)->update(['created_at' => now()->subDays(3)]); // its hold ran out
        $this->book([$this->out])->cargo()->create($line); // and someone else took two of the three spaces

        $this->assertFalse(PaymentGateway::settle((object) (['status' => 'paid', 'payment_id' => 'pay_1', 'paid_at' => time()] + (array) $checkout)));
        $this->assertSame(Payment::REFUND_DUE, $booking->payment->fresh()->payment_status);
    }

    public function test_the_return_pages_do_not_trust_the_address(): void
    {
        $booking = $this->book([$this->out], status: 'Pending');

        foreach (['booking.success', 'booking.online', 'booking.otc', 'booking.rebook.success'] as $page) {
            $answer = $this->get(route($page, ['payment_id' => $booking->payment_id, 'booking' => $booking->id, 'checkout_id' => 'x', 'status' => 'paid']));
            $this->assertNotSame(500, $answer->status(), $page);
            $answer->assertDontSee('Hidden0')->assertDontSee('private@example.com');
        }
        $this->assertSame('Pending', $booking->fresh()->status);

        foreach (['', '[]', 'null', '"x"', '{"type":"checkout.paid"}', '{"type":"checkout.paid","data":"x"}', '{"type":["x"],"data":{"status":"paid","payment_id":"p","metadata":"x"}}'] as $body) {
            $code = $this->call('POST', '/webhook/payment', [], [], [], ['HTTP_X_GATEWAY_SIGNATURE' => PaymentGateway::sign($body), 'CONTENT_TYPE' => 'application/json'], $body)->status();
            $this->assertLessThan(500, $code, "Webhook body: $body");
        }
        $this->assertSame('Pending', $booking->fresh()->status);
    }

    // ---- Back office

    public static function roles(): array
    {
        return collect(User::ROLES)->mapWithKeys(fn ($role, $type) => [$role['key'] => [$type]])->all() + ['no role' => [null]];
    }

    /** @dataProvider roles */
    public function test_every_back_office_address_is_closed_to_roles_without_its_ability(?int $type): void
    {
        \App\Models\Accommodation::create(['acc_type' => 'Economy']); // {accommodation} is looked up before the role is
        $user = $this->user($type);
        $this->actingAs($user);
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'admin')) {
                continue;
            }

            $needs = collect($route->gatherMiddleware())->filter(fn ($name) => is_string($name) && str_starts_with($name, 'can:'))->map(fn ($name) => substr($name, 4));
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
            $this->assertContains('office', $needs, $route->uri());

            if ($route->uri() === 'admin/records/payment') { // the till or the ledger: either ability opens it
                $this->assertSame($user->canAny(['collect', 'payments']) ? 200 : 403, $this->get('/admin/records/payment')->status());
            } elseif ($route->uri() !== 'admin') {
                $this->assertGreaterThan(1, $needs->count(), "{$route->uri()} names no ability of its own");
            }
            if ($needs->contains(fn ($ability) => $user->cannot($ability))) {
                $url = preg_replace('/\{[^}]+\}/', '1', $route->uri());
                $this->assertSame(403, $this->call(collect($route->methods())->first(fn ($m) => $m !== 'HEAD'), "/$url")->status(), "{$route->uri()} for " . ($user->role()['key'] ?? 'no role'));
                $checked++;
            }
        }

        $type === 1 ? $this->assertSame(0, $checked) : $this->assertGreaterThan(20, $checked);
    }

    /** Every back-office component must name an ability, so a new one cannot be forgotten here. */
    private function components(): array
    {
        return collect(glob(app_path('Livewire/*.php')))->map(fn ($file) => 'App\\Livewire\\' . basename($file, '.php'))
            ->filter(fn ($class) => in_array(\App\Livewire\Concerns\BackOfficeScope::class, class_uses_recursive($class)))->values()->all();
    }

    /** @dataProvider roles */
    public function test_every_component_is_closed_to_roles_without_its_ability(?int $type): void
    {
        $booking = $this->book([$this->out]);
        $user = $this->user($type);
        $this->actingAs($user);

        $public = array_diff(array_map(fn ($file) => basename($file, '.php'), glob(app_path('Livewire/*.php'))), array_map('class_basename', $this->components()));
        $this->assertEqualsCanonicalizing(['NextSailings', 'PortBoard', 'SailingPicker', 'SeatPicker', 'TripSearch'], $public, 'A component without BackOfficeScope is open to everyone');

        foreach ($this->components() as $class) {
            $ability = (fn () => $this->ability())->call(new $class);
            $given = match ($class) {
                BookingSeats::class => ['bookingId' => $booking->id],
                ScheduleSeats::class => ['scheduleId' => $this->out->id],
                default => [],
            };
            $answer = Livewire::test($class, $given);
            $user->can($ability) ? $answer->assertOk() : $answer->assertForbidden();
        }
    }

    public function test_a_role_taken_away_stops_the_pages_that_are_still_open(): void
    {
        $booking = $this->book([$this->out]);
        $message = Message::create(['email' => 'a@b.co', 'subject' => 'Hi', 'message' => 'x', 'read' => false]);
        $payment = Payment::create(['payment_amount' => 1, 'depart_total' => 1, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => Payment::REFUND_DUE]);
        $admin = $this->user(1);
        $this->actingAs($admin);

        $inbox = Livewire::test(MessagesInbox::class)->call('open', $message->id);
        $open = [
            [$inbox, 'delete', []],
            [Livewire::test(PaymentsTable::class), 'markRefunded', [$payment->id]],
            [Livewire::test(PaymentsTable::class), 'export', []],
            [Livewire::test(BookingSeats::class, ['bookingId' => $booking->id]), 'change', [$booking->passengers[0]->id, Seat::first()->id]],
            [Livewire::test(TicketScanner::class), 'board', []],
            [Livewire::test(CargoDeck::class), 'markLoaded', [1]],
            [Livewire::test(WalkInBooking::class), 'sell', []],
        ];
        $admin->forceFill(['type' => 99])->save();
        $this->actingAs($admin->fresh());

        foreach ($open as [$component, $action, $with]) {
            $component->call($action, ...$with)->assertForbidden();
        }
        $this->assertModelExists($message);
        $this->assertSame(Payment::REFUND_DUE, $payment->fresh()->payment_status);
        $this->assertNull($booking->passengers[0]->fresh()->seat_id);
    }

    public function test_money_stays_with_the_roles_that_handle_it(): void
    {
        $due = Payment::create(['payment_amount' => 1, 'depart_total' => 1, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => Payment::REFUND_DUE]);
        $unpaid = $this->book([$this->out], status: 'Pending', payment: ['payment_method' => 'Otc']);
        $paid = $this->book([$this->out]);
        $edit = fn (Booking $booking, array $data) => $this->from('/admin/bookings')->post(route('admin.booking.edit-process', $booking->id), $data);

        // Customer service opens bookings, but takes, corrects and returns no money
        $this->actingAs($this->user(7));
        $edit($paid, ['booking-status' => 'Canceled'])->assertForbidden();
        $edit($paid, ['schedule' => $this->later->id])->assertForbidden(); // the rebooking fee is money too

        // The ticketing agent takes money, but cannot undo a sale and keep the cash
        $this->actingAs($this->user(2));
        $edit($unpaid, ['booking-status' => 'Paid', 'payment-method' => 'otc'])->assertSessionHasErrors('booking-status'); // only at the till
        $this->assertSame('Pending', $unpaid->fresh()->status);
        \App\Services\CashDesk::take($unpaid->id, 'Otc', 150, 150);
        $this->assertSame('Paid', $unpaid->fresh()->status);
        $edit($unpaid, ['booking-status' => 'Canceled'])->assertForbidden();
        $edit($unpaid, ['payment-date' => '2026-12-01'])->assertForbidden();
        $edit($paid, ['booking-status' => 'Pending'])->assertForbidden();

        // Fields the form does not have
        $before = $paid->payment->fresh()->only('payment_amount', 'payment_status', 'paymongo_id');
        $edit($paid, ['contact-name' => 'New Name', 'payment_amount' => 1, 'payment_status' => 'Refunded', 'reference_number' => 'x', 'paymongo_id' => 'x', 'payment_id' => $due->id])->assertRedirect();
        $this->assertSame($before, $paid->payment->fresh()->only('payment_amount', 'payment_status', 'paymongo_id'));
        $this->assertSame([$paid->payment_id, $paid->reference_number], [$paid->fresh()->payment_id, $paid->fresh()->reference_number]);
        $this->assertSame(Payment::REFUND_DUE, $due->fresh()->payment_status);

        // Last: a refused Livewire call leaves its own redirector behind in the test
        $this->actingAs($this->user(7));
        Livewire::test(WalkInBooking::class)->call('sell', true)->assertForbidden();
        Livewire::test(Till::class)->assertForbidden();
    }

    /**
     * @testWith [1]
     *           [2]
     */
    public function test_the_desk_does_not_carry_a_loaded_vehicle_over_to_another_sailing(int $type): void
    {
        $booking = $this->book([$this->out]);
        $line = BookingCargo::create(['booking_id' => $booking->id, 'cargo_rate_id' => $this->car->id, 'name' => 'Car', 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => 1, 'loaded_at' => now()]);

        $this->actingAs($this->user($type))->from('/admin/bookings')->post(route('admin.booking.edit-process', $booking->id), ['schedule' => $this->later->id]);

        // Refused, or moved with the loading undone like boarding is
        $this->assertTrue($booking->fresh()->schedule_id === $this->out->id || $line->fresh()->loaded_at === null, 'The car shows as loaded on a ferry it is not on');
    }

    public function test_a_made_up_deck_drawing_is_refused_and_never_an_error_page(): void
    {
        \App\Models\Accommodation::create(['acc_type' => 'Economy']);
        \App\Models\Accommodation::create(['acc_type' => 'Cabin']);
        $this->actingAs($this->user(5));
        $fares = [['id' => $this->economy->id, 'type' => 'Economy', 'price' => 150], ['id' => $this->cabin->id, 'type' => 'Cabin', 'price' => 900]];
        $deck = ['name' => 'Main', 'rows' => ['aabb'], 'rooms' => []];
        $good = ['classes' => ['Economy', 'Cabin'], 'decks' => [$deck]];
        $drawings = ['', 'x', 'null', '[]', '1', '"x"', '{"decks":1}', str_repeat('[', 5000), json_encode(['classes' => ['Bridge']] + $good), json_encode(['decks' => []] + $good),
            json_encode(['decks' => array_fill(0, 100, $deck)] + $good), json_encode(['decks' => [['rows' => array_fill(0, 500, 'ab')] + $deck]] + $good), json_encode(['decks' => [['rows' => [str_repeat('ab', 900)]] + $deck]] + $good),
            json_encode(['decks' => [['rows' => [['a'], 'b']] + $deck]] + $good), json_encode(['decks' => [['name' => ['x']] + $deck]] + $good), json_encode(['decks' => [['rows' => ['<b>"\'']] + $deck]] + $good),
            json_encode(['decks' => [['rooms' => [['class' => 'Bridge', 'name' => 'x', 'x' => 'zz', 'y' => -5]]] + $deck]] + $good), json_encode(['decks' => [['rooms' => 'x'] + $deck]] + $good), json_encode(['decks' => ['x']] + $good), json_encode(['classes' => [['x'], 5]] + $good)];

        foreach ($drawings as $drawing) {
            $answer = $this->from('/admin/ferries')->post(route('admin.ferry.edit-process', $this->ferry->id), ['name' => 'Test', 'fares' => $fares, 'drawing' => $drawing]);
            $this->assertLessThan(500, $answer->status(), substr($drawing, 0, 200));
            $this->assertLessThan(500, $this->get("/admin/ferries/edit/{$this->ferry->id}")->status(), 'The form after: ' . substr($drawing, 0, 200));
        }

        // Names in a drawing are typed too, and the public pages draw them
        $this->post(route('admin.ferry.edit-process', $this->ferry->id), ['name' => self::XSS, 'description' => self::XSS, 'fares' => $fares, 'drawing' => json_encode(['decks' => [['name' => self::XSS] + $deck]] + $good)]);
        $this->assertStringNotContainsString('<script>alert(1)', $this->get("/admin/ferries/edit/{$this->ferry->id}")->getContent());
        auth()->logout();
        $this->assertStringNotContainsString('<script>alert(1)', $this->get('/vessels')->assertOk()->getContent());
        $booking = $this->book([$this->out]);
        $this->assertStringNotContainsString('<script>alert(1)', $this->get(route('booking.seats', [$booking->id, $booking->reference_number]))->assertOk()->getContent());
    }

    public function test_only_pictures_can_be_uploaded(): void
    {
        $admin = $this->user(1);
        $this->actingAs($admin);
        $before = count(glob(public_path('{profile,ferries,ports,uploads}/*'), GLOB_BRACE));

        foreach (['shell.php' => '<?php echo 1;', 'shell.jpg' => '<?php echo 1;', 'x.svg' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'x.html' => '<script>alert(1)</script>'] as $name => $content) {
            $file = fn () => $this->upload($name, $content);
            $this->from('/admin')->post(route('admin.user.edit-process', $admin->id), ['firstname' => 'A', 'lastname' => 'B', 'email' => $admin->email, 'image' => $file()])->assertSessionHasErrors('image');
            $this->from('/admin')->post(route('admin.ferry.edit-process', $this->ferry->id), ['name' => 'T', 'image' => $file()])->assertSessionHasErrors('image');
            $this->from('/admin')->post(route('admin.ferry.edit-process', $this->ferry->id), ['name' => 'T', 'fares' => [['type' => 'New', 'price' => 1, 'photo1' => $file()]]])->assertSessionHasErrors('fares.0.photo1');
            $this->from('/admin')->post(route('admin.port.addport'), ['name' => 'T', 'location' => 'T', 'photo' => $file()])->assertSessionHasErrors('photo');
            $this->from('/admin')->post(route('admin.update.logo'), ['picture-upload' => $file()])->assertSessionHasErrors('picture-upload');
        }
        $this->assertSame($before, count(glob(public_path('{profile,ferries,ports,uploads}/*'), GLOB_BRACE)));
    }

    public function test_the_counter_refuses_what_the_browser_makes_up(): void
    {
        $this->actingAs($this->user(2));
        $person = ['first' => 'Ana', 'middle' => '', 'last' => 'Cruz', 'birthday' => '01/01/1990', 'gender' => 'Female', 'class' => 'Economy', 'discount' => 'Regular'];
        $sale = fn () => Livewire::test(WalkInBooking::class)->set('scheduleId', $this->out->id)->set('contact', ['name' => '', 'phone' => '09123456789', 'email' => '', 'address' => 'Jolo'])->set('party', [$person]);

        $sale()->set('party', [['class' => 'Bridge'] + $person])->call('sell')->assertHasErrors();
        $sale()->set('party', [['discount' => 'Free'] + $person])->call('sell')->assertHasErrors();
        $sale()->set('party', [['discount' => 'Senior'] + $person])->call('sell')->assertHasErrors();
        $sale()->set('party', array_fill(0, 200, $person))->call('sell')->assertHasErrors();
        $sale()->set('party', array_fill(0, 5, $person))->call('sell')->assertHasErrors('scheduleId'); // 4 seats
        $sale()->set('scheduleId', 999999)->call('sell')->assertHasErrors('scheduleId');
        $sale()->set("cargo.{$this->car->id}", ['quantity' => -3, 'details' => 'ABC'])->call('sell')->assertHasErrors();
        $sale()->set("cargo.{$this->car->id}", ['quantity' => 3, 'details' => 'ABC'])->call('sell')->assertHasErrors('cargo'); // deck of 2
        $this->assertSame(0, Booking::count());

        $sold = $sale()->call('sell')->assertHasNoErrors();
        $sold->call('sell');
        $this->assertSame(1, Booking::count());
        $this->assertEquals(150, Payment::sole()->payment_amount);
        $this->assertSame('Pending', Booking::sole()->status);
    }

    public function test_the_till_takes_only_the_whole_amount_once(): void
    {
        $booking = $this->book([$this->out], status: 'Pending', payment: ['payment_method' => 'Otc']);
        $this->actingAs($this->user(2));
        $pay = fn (...$with) => Livewire::test(Till::class)->set('collect', $booking->reference_number)->call('pay', ...$with);

        foreach ([['Otc', '1', '1'], ['Otc', '-150', '150'], ['Otc', '150', '149.99'], ['Otc', '150', '-150'], ['Otc', '150', '1e9'], ['Otc', '150', ''], ['Free', '150', '150'], ['Gcash', '150', '', ''], ['Gcash', '150', '', str_repeat('x', 41)], ['Otc', 'NAN', '150'], ['Otc', '0', '0']] as $with) {
            $pay(...$with)->assertHasErrors();
            $this->assertSame('Pending', $booking->fresh()->status, json_encode($with));
        }
        try {
            Livewire::test(Till::class)->set('done', ['booking' => 1]);
            $this->fail('The receipt can be made up in the browser');
        } catch (\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException) {
        }

        $pay('Gcash', '150', '', self::XSS_SHORT)->assertHasNoErrors()->assertDontSeeHtml(self::XSS_SHORT);
        $this->assertSame(['Paid', 'Paid'], [$booking->fresh()->status, $booking->payment->fresh()->payment_status]);
        $pay('Otc', '150', '150')->assertHasErrors('pay');
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('payment_events')->count());

        // Money the gateway sends for it afterwards is owed back, and the booking stays paid
        $checkout = PaymentGateway::checkout(150, 'gcash', ['type' => 'booking', 'payment_id' => $booking->payment_id], '/', '/');
        $this->assertFalse(PaymentGateway::settle((object) (['status' => 'paid', 'payment_id' => 'pay_late', 'paid_at' => time()] + (array) $checkout)));
        $this->assertSame('Paid', $booking->fresh()->status);
        $this->assertSame(1, Payment::where('payment_status', Payment::REFUND_DUE)->count());
    }

    public function test_one_wallet_receipt_does_not_pay_two_bookings(): void
    {
        $this->actingAs($this->user(2));
        $first = $this->book([$this->out], status: 'Pending', payment: ['payment_method' => 'Otc']);
        $second = $this->book([$this->out], status: 'Pending', payment: ['payment_method' => 'Otc']);
        $pay = fn (Booking $booking, string $reference) => Livewire::test(Till::class)->set('collect', $booking->reference_number)->call('pay', 'Gcash', '150', '', $reference);

        $pay($first, 'GC 1234 567')->assertHasNoErrors();
        $pay($second, 'GC 1234 567')->assertHasErrors();
        $this->assertSame('Pending', $second->fresh()->status);
    }

    public function test_the_till_refuses_a_sailing_that_will_not_carry_them(): void
    {
        $this->actingAs($this->user(2));
        $take = fn (Booking $booking) => Livewire::test(Till::class)->set('collect', $booking->reference_number)->call('pay', 'Otc', '150', '150');
        $otc = ['payment_method' => 'Otc'];

        $cancelled = $this->book([$this->out], status: 'Pending', payment: $otc);
        $this->out->update(['schedule_status' => 'Canceled']);
        $take($cancelled)->assertHasErrors('pay');
        $this->out->update(['schedule_status' => 'In Progress']);
        $this->assertSame('Pending', $cancelled->fresh()->status);

        // The hold ran out and others filled the class
        Booking::whereKey($cancelled->id)->update(['created_at' => now()->subDays(5)]);
        Seat::where('schedule_id', $this->out->id)->update(['seat_status' => 'booked']);
        $take($cancelled)->assertHasErrors('pay');
        $this->assertSame('Pending', $cancelled->fresh()->status);
    }

    public function test_nobody_changes_their_own_role_and_an_administrator_always_remains(): void
    {
        $admin = $this->user(1);
        $form = ['firstname' => 'A', 'lastname' => 'B', 'email' => $admin->email];
        $this->actingAs($admin);

        $this->post(route('admin.user.edit-process', $admin->id), $form + ['type' => 2])->assertSessionHasErrors('type');
        $this->delete(route('admin.user.delete', $admin->id))->assertSessionHas('error');
        foreach ([99, -1, '1 ', 'admin', [1]] as $type) {
            $this->post(route('admin.user.add-process'), ['type' => $type, 'firstname' => 'X', 'lastname' => 'Y', 'email' => 'x@example.com', 'password' => 'password12', 'password_confirmation' => 'password12']);
            $made = User::where('email', 'x@example.com')->first();
            $this->assertTrue(! $made || (int) $made->getRawOriginal('type') === 1, 'Type ' . json_encode($type) . ' was accepted');
            $made?->delete();
        }
        $this->assertSame(1, (int) $admin->fresh()->getRawOriginal('type'));

        $this->actingAs($this->user(0))->post(route('admin.user.edit-process', $admin->id), $form + ['type' => 1])->assertForbidden();
    }

    public function test_lists_do_not_open_on_values_from_the_address(): void
    {
        $this->book([$this->out]);
        $this->actingAs($this->user(1));

        foreach (['/admin/bookings?day=zzz&status=x&channel=x&booking=zzz&page=-1', '/admin/records/payment?month=zzz&from=zzz&to=9999-99-99&status=x', '/admin/records/passenger?day=zzz&page=abc',
            '/admin/schedules?date=zzz&when=x', '/admin/scan?sailing=zzz', '/admin/boarding?sailing=zzz&date=zzz', '/admin/cargo?sailing=zzz', '/admin/ports?edit=zzz', '/admin/settings/zzz', '/admin/users?role=zzz',
            '/admin/schedules/zzz/seats', '/admin/bookings/edit/zzz', '/admin/ferries/edit/zzz', '/admin/schedules/edit/zzz', '/admin/users/edit/zzz', '/admin/schedules/ferry-info?ferry=zzz'] as $page) {
            $this->assertLessThan(500, $this->get($page)->status(), $page);
        }
        Livewire::test(PassengersTable::class)->set('rows', 1000000)->assertSet('rows', 20)->set('rows', -5)->assertSet('rows', 20);
    }

    public function test_passenger_lists_hide_contacts_from_roles_that_may_not_see_them(): void
    {
        $booking = $this->book([$this->out]);

        foreach ([3 => PassengersTable::class, 5 => PassengersTable::class] as $type => $class) { // boarding, operations
            $this->actingAs($this->user($type));
            Livewire::test($class)->set('person', $booking->passengers[0]->id)->assertDontSee('private@example.com')->assertDontSee('09123456789')->assertDontSee('Secret Street');
        }

        // The cargo officer sees seat plans, not who sits there
        $booking->passengers[0]->update(['seat_id' => $seat = Seat::where('schedule_id', $this->out->id)->value('id')]);
        Seat::whereKey($seat)->update(['seat_status' => 'booked']);
        $this->actingAs($this->user(4));
        Livewire::test(ScheduleSeats::class, ['scheduleId' => $this->out->id])->set('seatId', $seat)->set('search', 'Hidden0')->assertDontSee('Hidden0 ')->assertDontSee('Surname');
    }

    // ---- Pictures of IDs for discounted fares

    private function scanner(bool $found): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->mock(\App\Services\IdScan::class)->shouldReceive('check')->andReturnUsing(fn () => ['found' => $found, 'kind' => true]);
    }

    private function sendId(array $with = [], bool $photo = true)
    {
        return $this->postJson('/booking/id-check/1', $with + ['firstname' => 'Ana1', 'lastname' => 'Cruz', 'fare_type' => 'PWD'] + ($photo ? ['photo' => $this->upload('id.png', file_get_contents(public_path('profile/default.png')))] : []));
    }

    public function test_a_claim_of_a_saved_booking_cannot_be_rewritten_from_the_form(): void
    {
        $this->scanner(found: false);
        $this->search(['passenger' => 1])->assertOk();
        $this->sendId()->assertOk();
        $this->postJson('/booking/id-check/1/staff', ['firstname' => 'Ana1', 'lastname' => 'Cruz', 'fare_type' => 'PWD'])->assertOk();
        $claim = \App\Models\DiscountCheck::sole();
        $this->assertSame('waiting', $claim->state);

        $rider = $this->book([$this->out])->passengers[0];
        $claim->update(['passenger_id' => $rider->id, 'amount' => 30]);
        $before = $claim->fresh()->only('type', 'state', 'first_name', 'amount');

        // The same browser, on its next trip
        $this->sendId(['fare_type' => 'Student', 'firstname' => 'Else'], photo: false);
        $this->assertSame($before, $claim->fresh()->only('type', 'state', 'first_name', 'amount'));

        $claim->update(['state' => 'refused']);
        $this->sendId(photo: false);
        $this->assertSame('refused', $claim->fresh()->state, 'A refused claim went back to the queue');
    }

    public function test_nobody_else_sees_a_picture_of_an_id_and_only_pictures_are_kept(): void
    {
        $this->scanner(found: true);
        $this->sendId()->assertNotFound(); // no booking under way
        $this->search(['passenger' => 1])->assertOk();
        $this->postJson('/booking/id-check/2', ['firstname' => 'A', 'lastname' => 'B', 'fare_type' => 'PWD'])->assertNotFound();
        foreach (['x.php' => '<?php echo 1;', 'x.jpg' => '<?php echo 1;', 'x.svg' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'] as $name => $content) {
            $this->post('/booking/id-check/1', ['firstname' => 'A', 'lastname' => 'B', 'fare_type' => 'PWD', 'photo' => $this->upload($name, $content)], ['Accept' => 'application/json'])->assertStatus(422);
        }
        $this->assertSame(0, \App\Models\DiscountCheck::count());
        $this->sendId()->assertOk()->assertExactJson(['state' => 'matched']);

        $check = \App\Models\DiscountCheck::sole();
        $this->assertStringStartsWith('private-ids/', $check->path);
        $photo = route('admin.discounts.photo', $check->id);
        $this->get($photo)->assertRedirect('/login');
        foreach ([3, 4, 5, 6, null] as $type) { // everyone who does not open bookings
            $this->actingAs($this->user($type))->get($photo)->assertForbidden();
        }
        $this->actingAs($this->user(2))->get($photo)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('admin.discounts.photo', 999))->assertNotFound();
    }

    public function test_one_id_gives_one_discount(): void
    {
        $this->scanner(found: true);
        $this->search(['passenger' => 2])->assertOk();
        Livewire::test(SailingPicker::class)->call('select', 'depart', $this->out->id, $this->economy->id)->call('proceed')->assertHasNoErrors();
        $photo = fn () => ['photo' => $this->upload('id.png', file_get_contents(public_path('profile/default.png')))];
        $same = ['firstname' => 'Ana', 'lastname' => 'Cruz', 'fare_type' => 'PWD'];
        $this->postJson('/booking/id-check/1', $same + $photo())->assertOk();
        $this->postJson('/booking/id-check/2', $same + $photo())->assertOk();

        // The same person twice in one party, with the same card
        $twice = ['fare_type1' => 'PWD', 'fare_type2' => 'PWD', 'firstname1' => 'Ana', 'firstname2' => 'Ana'] + $this->details(2);
        $this->from('/booking/passenger')->post('/booking/payment', $twice)->assertSessionHasErrors();
    }

    public function test_an_id_from_the_last_trip_is_not_used_again_silently(): void
    {
        $this->scanner(found: true);
        $book = function () {
            $this->search(['passenger' => 1])->assertOk();
            Livewire::test(SailingPicker::class)->call('select', 'depart', $this->out->id, $this->economy->id)->call('proceed')->assertHasNoErrors();
        };
        $book();
        $this->sendId()->assertOk();
        $this->post('/booking/payment', ['fare_type1' => 'PWD'] + $this->details(1))->assertOk();
        $this->pay()->assertSessionHasNoErrors();
        $claim = \App\Models\DiscountCheck::sole();
        $this->assertNotNull($claim->passenger_id);
        $this->assertSame('PWD', $claim->passenger->discount_type);

        $book();
        $this->from('/booking/passenger')->post('/booking/payment', ['fare_type1' => 'PWD'] + $this->details(1))->assertSessionHasErrors('fare_type1');
    }

    public function test_a_discount_without_an_id_is_refused(): void
    {
        $this->scanner(found: false);
        $this->search(['passenger' => 1])->assertOk();
        Livewire::test(SailingPicker::class)->call('select', 'depart', $this->out->id, $this->economy->id)->call('proceed')->assertHasNoErrors();

        $this->from('/booking/passenger')->post('/booking/payment', ['fare_type1' => 'PWD'] + $this->details(1))->assertSessionHasErrors('fare_type1');
        $this->sendId(['firstname' => 'Somebody'])->assertOk();
        $this->from('/booking/passenger')->post('/booking/payment', ['fare_type1' => 'PWD'] + $this->details(1))->assertSessionHasErrors('fare_type1');
        \App\Models\DiscountCheck::query()->update(['state' => 'matched']); // matched, but for another name
        $this->from('/booking/passenger')->post('/booking/payment', ['fare_type1' => 'PWD'] + $this->details(1))->assertSessionHasErrors('fare_type1');
    }

    // ---- Output

    public function test_what_people_type_is_never_run_as_a_script(): void
    {
        $booking = $this->book([$this->out], person: ['first_name' => self::XSS, 'last_name' => self::XSS]);
        $booking->contactPerson->update(['name' => self::XSS, 'address' => self::XSS]);
        BookingCargo::create(['booking_id' => $booking->id, 'cargo_rate_id' => $this->car->id, 'name' => 'Car', 'category' => 'vehicle', 'unit_price' => 1, 'quantity' => 1, 'details' => self::XSS]);
        Message::create(['email' => 'a@b.co', 'subject' => self::XSS, 'message' => self::XSS, 'read' => false]);
        $safe = fn ($answer, string $page) => $this->assertStringNotContainsString('<script>alert(1)', $answer->getContent(), $page);

        $this->reachPayment(party: 1, details: ['firstname1' => self::XSS, 'contact-person' => self::XSS, 'address' => self::XSS]);
        foreach (['/booking/passenger', '/booking/payment'] as $page) {
            $safe($this->get($page), $page);
        }
        $this->pay();
        $safe($this->get('/booking/otc'), '/booking/otc');
        $safe($this->post(route('booking.manage.find'), ['booking_reference' => $booking->reference_number, 'email' => 'private@example.com']), 'manage');
        $safe($this->get(route('booking.seats', [$booking->id, $booking->reference_number])), 'seats');
        $safe($this->from('/booking/manage')->followingRedirects()->post(route('booking.manage.find'), ['booking_reference' => self::XSS, 'email' => 'a@b.co']), 'find');

        $this->actingAs($this->user(1));
        foreach (['/admin', "/admin/bookings?booking={$booking->id}", "/admin/bookings/edit/{$booking->id}", '/admin/records/passenger', '/admin/records/contact', '/admin/records/payment', '/admin/messages', '/admin/cargo?sailing=' . $this->out->id, '/admin/boarding?sailing=' . $this->out->id, "/admin/schedules/{$this->out->id}/seats"] as $page) {
            $answer = $this->get($page);
            $this->assertSame(200, $answer->status(), $page);
            $safe($answer, $page);
        }
        Livewire::test(MessagesInbox::class)->call('open', Message::first()->id)->assertDontSeeHtml('<script>alert(1)');
        Livewire::test(BookingsTable::class)->call('show', $booking->id)->assertDontSeeHtml('<script>alert(1)');
        Livewire::test(TicketScanner::class)->call('check', $booking->reference_number)->assertDontSeeHtml('<script>alert(1)')->call('check', self::XSS)->assertDontSeeHtml('<script>alert(1)');
    }

    public function test_settings_and_ports_are_escaped_and_take_only_web_links(): void
    {
        $this->actingAs($this->user(1));
        $texts = [];

        foreach (config('site.tabs') as $tab => ['fields' => $fields]) {
            foreach ($fields as $key => $field) {
                if ($field['type'] === 'url') {
                    foreach (['javascript:alert(1)', 'data:text/html,x', '//evil.example', "java\nscript:alert(1)", 'ftp://x.y'] as $link) {
                        $this->from('/admin/settings')->post(route('admin.settings.save', $tab), [$key => $link])->assertSessionHasErrors($key);
                    }
                } elseif (! in_array($field['type'], ['toggle', 'number', 'percent', 'photo', 'email', 'tel', 'choice'])) {
                    $texts[$key] = self::XSS;
                } elseif ($field['type'] === 'photo') {
                    foreach ([$this->upload('x.php', '<?php echo 1;'), $this->upload('x.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'), $this->upload('x.jpg', '<?php echo 1;')] as $file) {
                        $this->from('/admin/settings')->post(route('admin.settings.save', $tab), [$key => $file])->assertSessionHasErrors($key);
                    }
                }
            }
        }
        $this->assertNotEmpty($texts);
        Setting::put($texts + ['notice_on' => true, 'notice_link' => 'javascript:alert(1)']);
        Ports::where('name', self::ZAM)->first()->forceFill(['location' => self::XSS])->save();
        if (Ports::ready()) {
            $this->from('/admin/ports')->post(route('admin.port.addport'), ['name' => 'X', 'location' => 'X', 'map_url' => 'javascript:alert(1)'])->assertSessionHasErrors();
        }

        foreach (['/admin/settings', '/admin/ports'] as $page) {
            $this->assertStringNotContainsString('<script>alert(1)', $this->get($page)->getContent(), $page);
        }
        auth()->logout();
        foreach (['/', '/contact', '/vessels', '/guideline/booking', '/guideline/rebooking', '/credits', '/booking/search', '/booking/manage', '/login', '/nothing-here'] as $page) {
            $answer = $this->get($page);
            $this->assertLessThan(500, $answer->status(), $page);
            $this->assertStringNotContainsString('<script>alert(1)', $answer->getContent(), $page);
            $this->assertStringNotContainsString('href="javascript:', $answer->getContent(), $page);
        }
    }

    public function test_a_spreadsheet_never_runs_what_a_customer_typed(): void
    {
        $formula = '=HYPERLINK("http://evil.example","x")';

        foreach ([$formula, '+1+1', '-1+1', '@SUM(1)', "\t=1+1", "\r=1+1", ' =1+1'] as $name) {
            $this->book([$this->out], person: ['first_name' => $name])->contactPerson->update(['name' => $name, 'email' => $name]);
        }
        $this->actingAs($this->user(6));
        $csv = Livewire::test(PaymentsTable::class)->call('export')->effects['download']['content'] ?? null;
        $this->assertNotNull($csv, 'No file came back');

        $file = fopen('php://memory', 'w+');
        fwrite($file, base64_decode($csv));
        rewind($file);
        $cells = 0;
        while ($row = fgetcsv($file)) {
            foreach ($row as $cell) {
                $this->assertDoesNotMatchRegularExpression('/^[\s\x{FEFF}]*[=+@]|^\s*-(?!\d+(\.\d+)?$)/u', (string) $cell);
                $cells++;
            }
        }
        $this->assertGreaterThan(20, $cells);
    }

    public function test_an_error_page_in_production_shows_no_code(): void
    {
        config(['app.debug' => false]);
        Route::get('/boom', fn () => throw new \RuntimeException('secret detail 123'))->middleware('web');

        $this->get('/boom')->assertStatus(500)->assertDontSee('secret detail')->assertDontSee('RuntimeException')->assertDontSee('SecurityReviewTest');
        $this->get('/admin/users/edit/999')->assertRedirect('/login');
        $this->getJson('/livewire/update')->assertNotFound();
    }

    public function test_signing_in_is_limited_and_leads_nowhere_else(): void
    {
        $user = $this->user(2);
        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'type' => 1, 'redirect' => 'https://evil.example', 'intended' => 'https://evil.example'])->assertRedirect(route('admin.home'));
        $this->assertSame(2, (int) $user->fresh()->getRawOriginal('type'));
        $this->post('/logout');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => "guess$i"]);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['email' => 'x@y.zz'])->assertStatus(405);
    }

    public function test_nothing_left_over_from_the_work_is_served_to_visitors(): void
    {
        $left = array_map('basename', array_merge(glob(public_path('tmp-*')), glob(public_path('_*')), glob(public_path('*.{sql,bak,log,env}'), GLOB_BRACE)));

        $this->assertSame([], $left, 'Delete these from public/');
    }
}
