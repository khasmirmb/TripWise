<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Message;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class BackOfficeDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 5 AM on Christmas in Manila is still the 24th in UTC, which is how timestamps are stored
        Carbon::setTestNow(Carbon::parse('2026-12-25 05:00', 'Asia/Manila'));
    }

    /** $type is a key of User::ROLES. */
    private function dashboard(int $type = 1)
    {
        return Livewire::actingAs(User::factory()->create(['type' => $type]))->test(Dashboard::class);
    }

    private function sailing(string $date, string $time, array $extra = []): Schedules
    {
        return Schedules::factory()->create(['departure_date' => $date, 'arrival_date' => $date, 'departure_time' => $time, 'arrival_time' => '23:00'] + $extra);
    }

    private function payment(float $amount, string $status, ?string $date = null, string $method = 'Gcash'): Payment
    {
        return Payment::create([
            'payment_amount' => $amount, 'depart_total' => $amount, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0,
            'payment_method' => $method, 'payment_status' => $status, 'payment_date' => $date,
        ]);
    }

    /** $createdAt is Manila time. */
    private function booking(Schedules $schedule, string $status, string $createdAt, ?Payment $payment = null): Booking
    {
        $contact = ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09123456789', 'email' => 'juan@example.com', 'address' => 'Zamboanga']);
        $booking = Booking::create([
            'schedule_id' => $schedule->id, 'contact_person_id' => $contact->id, 'payment_id' => ($payment ?? $this->payment(0, $status))->id,
            'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
        ]);
        $booking->forceFill(['created_at' => Carbon::parse($createdAt, 'Asia/Manila')->utc()])->save();

        return $booking;
    }

    private function ferry(int $seats, array $extra = []): Ferries
    {
        $ferry = Ferries::factory()->create(['capacity' => $seats] + $extra);
        Fares::create(['ferry_id' => $ferry->id, 'type' => 'Economy', 'price' => 200, 'seats' => $seats]);

        return $ferry;
    }

    private function passenger(Booking $booking, array $extra = []): Passenger
    {
        return Passenger::create($extra + [
            'booking_id' => $booking->id, 'first_name' => 'Ana', 'last_name' => 'Reyes',
            'birthdate' => '1990-01-01', 'gender' => 'Female', 'accommodation' => 'Economy', 'discount_type' => 'Regular',
        ]);
    }

    public static function roles(): array
    {
        return [
            'administrator' => [1, [['board'], ['boarding', 'vehicles'], ['money', 'unpaid'], ['bookings', 'messages'], ['watch']]],
            'supervisor' => [0, [['board'], ['boarding', 'vehicles'], ['money', 'unpaid'], ['bookings']]],
            'ticketing' => [2, [['board'], ['bookings', 'unpaid']]],
            'boarding' => [3, [['board'], ['boarding']]],
            'cargo' => [4, [['board'], ['vehicles']]],
            'operations' => [5, [['board'], ['vehicles'], ['watch']]],
            'finance' => [6, [['money', 'unpaid']]],
            'support' => [7, [['board'], ['bookings', 'messages']]],
        ];
    }

    /** @dataProvider roles */
    public function test_each_role_sees_only_its_sections_and_nothing_else_is_queried(int $type, array $rows): void
    {
        $sailing = $this->sailing('2026-12-25', '09:00', ['ferry_id' => $this->ferry(20)->id]);
        $this->booking($sailing, 'Pending', '2026-12-25 04:00', $this->payment(400, 'Pending', null, 'Otc'));
        Message::create(['email' => 'ana@example.com', 'subject' => 'Lost bag', 'message' => 'I left a bag on board.', 'read' => false]);

        DB::enableQueryLog();
        $page = $this->dashboard($type)->assertViewHas('rows', $rows)->assertSee('Next departure')->assertSee('20 seats taken');
        $queries = collect(DB::getQueryLog())->pluck('query')->join("\n");
        DB::disableQueryLog();

        $shown = array_merge(...$rows);

        foreach ([
            'board' => "Today's sailings", 'boarding' => 'Boarding lists', 'vehicles' => 'Cargo Deck', 'money' => 'Money taken', 'unpaid' => 'To pay at the counter',
            'bookings' => 'Latest bookings', 'messages' => 'Unread messages', 'watch' => 'Sailings to look at',
        ] as $section => $heading) {
            in_array($section, $shown) ? $page->assertSee($heading, false) : $page->assertDontSee($heading, false);
        }

        foreach (['messages' => 'from "messages"', 'vehicles' => 'from "booking_cargo"', 'money' => 'from "payments" where "payment_status"', 'boarding' => 'boarded_at'] as $section => $sql) {
            $this->assertSame(in_array($section, $shown), str_contains($queries, $sql), "$section: $sql");
        }

        $this->assertSame(in_array('money', $shown), $page->get('sales') !== []);
    }

    /** @dataProvider roles */
    public function test_every_link_on_the_dashboard_opens_for_the_role(int $type): void
    {
        $user = User::factory()->create(['type' => $type]);
        $sailing = $this->sailing('2026-12-25', '05:40', ['ferry_id' => $this->ferry(20)->id]);
        $this->passenger($this->booking($sailing, 'Paid', '2026-12-25 04:00'));
        $this->booking($sailing, 'Pending', '2026-12-25 04:00', $this->payment(400, 'Pending', null, 'Otc'));
        Message::create(['email' => 'ana@example.com', 'subject' => 'Lost bag', 'message' => 'I left a bag on board.', 'read' => false]);

        preg_match_all('/href="([^"]+)"/', Livewire::actingAs($user)->test(Dashboard::class)->html(), $links);
        $this->assertNotEmpty($links[1]);

        foreach (array_unique($links[1]) as $link) {
            $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create(html_entity_decode($link)));

            foreach (array_filter($route->gatherMiddleware(), fn ($name) => is_string($name) && str_starts_with($name, 'can:')) as $can) {
                $this->assertTrue($user->can(substr($can, 4)), "$link needs $can");
            }
        }
    }

    public function test_an_account_without_a_role_is_refused(): void
    {
        $nobody = User::factory()->create(['type' => 9]);

        $this->actingAs($nobody)->get('/admin')->assertForbidden();
        Livewire::actingAs($nobody)->test(Dashboard::class)->assertForbidden();
    }

    public function test_signing_in_greets_in_the_heading_and_not_in_an_alert(): void
    {
        $user = User::factory()->create(['type' => 6, 'firstname' => 'Maria']);

        $this->withoutVite()->actingAs($user)->withSession(['message' => 'Welcome back!'])->get('/admin')->assertOk()
            ->assertSeeLivewire(Dashboard::class)
            ->assertSee('Good morning, Maria')
            ->assertDontSee('Welcome back!');
    }

    public function test_bookings_are_counted_per_manila_day_and_month(): void
    {
        $sailing = $this->sailing('2026-12-27', '08:00');

        $this->booking($sailing, 'Paid', '2026-12-25 04:30');
        $this->booking($sailing, 'Pending', '2026-12-25 00:10'); // the 24th in UTC, still today in Manila
        $this->booking($sailing, 'Paid', '2026-12-24 23:50');
        $this->booking($sailing, 'Canceled', '2026-12-01 00:05'); // November in UTC, December in Manila
        $this->booking($sailing, 'Paid', '2026-11-20 10:00');

        $this->dashboard()
            ->assertViewHas('sections', fn ($sections) => $sections['bookings']['today'] === 2 && $sections['bookings']['month'] === 4)
            ->assertSee('2 today, 4 in December');
    }

    public function test_revenue_is_paid_money_this_month_against_last_month(): void
    {
        $this->payment(1000, 'Paid', '2026-12-10');
        $this->payment(500, 'Paid', '2026-12-25', 'gcash');
        $this->payment(600, 'Paid', '2026-11-15', 'Otc');
        $this->payment(250, 'Paid', '2026-02-01', 'Otc');
        $this->payment(9999, 'Paid', '2025-12-31');
        $this->payment(300, 'Pending');
        $this->payment(700, 'Canceled');
        $this->payment(450, Payment::REFUND_DUE, '2026-12-20');

        $this->dashboard(6)
            ->assertSee('refund to send back')->assertSee('₱ 450.00 in all')
            ->assertViewHas('sections', fn ($sections) => $sections['money']['today'] === 500.0
                && $sections['money']['month'] === 1500.0
                && $sections['money']['lastMonth'] === 600.0
                && $sections['money']['change'] === 150
                && $sections['money']['yearTotal'] === 2350.0
                && $sections['money']['methods'] === ['GCash' => 1500.0])
            ->assertSet('sales', fn ($sales) => count($sales) === 12 && $sales[1] === 250.0 && $sales[10] === 600.0 && $sales[11] === 1500.0)
            ->assertSee('Up 150%')
            ->assertDontSee('No paid revenue in 2026 yet');
    }

    public function test_comparison_is_hidden_when_last_month_had_no_revenue(): void
    {
        $this->payment(1000, 'Paid', '2026-12-10');

        $this->dashboard()
            ->assertViewHas('sections', fn ($sections) => $sections['money']['month'] === 1000.0 && $sections['money']['change'] === null)
            ->assertDontSee('on November');
    }

    public function test_todays_sailings_are_in_departure_order_with_seats_taken(): void
    {
        $ferry = $this->ferry(50);
        $afternoon = $this->sailing('2026-12-25', '14:00', ['ferry_id' => $ferry->id]);
        $soon = $this->sailing('2026-12-25', '05:40', ['ferry_id' => $ferry->id]);
        $left = $this->sailing('2026-12-25', '04:00', ['ferry_id' => $ferry->id]);
        $cancelled = $this->sailing('2026-12-25', '09:00', ['ferry_id' => $ferry->id, 'schedule_status' => 'Canceled']);
        $this->sailing('2026-12-26', '08:00');
        $this->sailing('2026-12-24', '08:00');

        foreach (['booked', 'booked', 'available', 'available'] as $i => $status) {
            Seat::create(['ferry_id' => $ferry->id, 'schedule_id' => $afternoon->id, 'seat_number' => "E$i", 'class' => 'Economy', 'seat_status' => $status]);
        }

        // Paid, and held but unpaid, take a seat; a hold that has run out does not
        $this->passenger($this->booking($soon, 'Paid', '2026-12-24 12:00'));
        $this->passenger($this->booking($soon, 'Pending', '2026-12-25 04:45'));
        $this->passenger($this->booking($soon, 'Pending', '2026-12-24 12:00'));

        $this->dashboard()
            ->assertViewHas('sections', fn ($sections) => $sections['board']->pluck('id')->all() === [$left->id, $soon->id, $cancelled->id, $afternoon->id]
                && $sections['board']->pluck('state')->all() === ['Departed', 'Boarding', 'Cancelled', 'Scheduled']
                && $sections['board']->pluck('taken')->all() === [0, 2, 0, 2]
                && $sections['board']->pluck('capacity')->all() === [50, 50, 50, 4]) // the afternoon sailing was given four seats of its own
            ->assertViewHas('next', fn ($next) => $next->id === $soon->id)
            ->assertSee('4 sailings today: 1 departed, 2 still to leave.');
    }

    public function test_unpaid_counter_bookings_are_listed_until_their_hold_lapses(): void
    {
        $later = $this->sailing('2026-12-28', '08:00');
        $soon = $this->sailing('2026-12-25', '09:00');
        $roundTrip = $this->payment(800, 'Pending', null, 'Otc');

        $this->booking($later, 'Pending', '2026-12-24 14:00', $roundTrip);
        $this->booking($later, 'Pending', '2026-12-24 14:00', $roundTrip);
        $first = $this->booking($soon, 'Pending', '2026-12-25 04:00', $this->payment(200, 'Pending', null, 'Otc')); // the departure ends its hold
        $this->booking($later, 'Pending', '2026-12-24 04:00', $this->payment(999, 'Pending', null, 'Otc')); // lapsed after 24 hours
        $this->booking($later, 'Pending', '2026-12-25 04:50', $this->payment(999, 'Pending')); // being paid online

        $this->dashboard(6)
            ->assertViewHas('sections', fn ($sections) => $sections['unpaid']['count'] === 2
                && $sections['unpaid']['amount'] === 1000.0
                && $sections['unpaid']['list'][0]->id === $first->id)
            ->assertSee('Hold lapses at 9:00 AM')
            ->assertSee('Hold lapses at 2:00 PM')
            ->assertSee('unpaid bookings to collect');
    }

    public function test_boarding_and_the_vehicle_deck_follow_the_next_sailings(): void
    {
        $sailing = $this->sailing('2026-12-25', '05:40', ['ferry_id' => $this->ferry(20, ['vehicle_capacity' => 2])->id]);
        $paid = $this->booking($sailing, 'Paid', '2026-12-24 12:00');
        $this->passenger($paid, ['boarded_at' => now()]);
        $this->passenger($paid);
        $this->passenger($paid);
        $this->passenger($this->booking($sailing, 'Pending', '2026-12-25 04:50')); // not expected at the gate until it is paid
        BookingCargo::create(['booking_id' => $paid->id, 'name' => 'Sedan', 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => 2]);

        $this->dashboard(0)
            ->assertSee('of 3 on board')
            ->assertSee('passengers not on board yet')
            ->assertSee('of 2 spaces taken')
            ->assertSee('full cargo deck');
    }

    public function test_operations_see_full_empty_and_idle(): void
    {
        $full = $this->sailing('2026-12-27', '08:00', ['ferry_id' => $this->ferry(2)->id]);
        $booking = $this->booking($full, 'Paid', '2026-12-24 12:00');
        $this->passenger($booking);
        $this->passenger($booking);
        $empty = $this->sailing('2026-12-26', '08:00', ['ferry_id' => $this->ferry(20)->id]);
        $this->sailing('2026-12-29', '08:00', ['ferry_id' => $this->ferry(20)->id]); // empty, but days away
        $idle = $this->ferry(20, ['name' => 'MV Idle']);

        $this->dashboard(5)
            ->assertViewHas('sections', fn ($sections) => $sections['watch']['filling']->pluck('id')->all() === [$full->id]
                && $sections['watch']['empty']->pluck('id')->all() === [$empty->id]
                && $sections['watch']['idle']->pluck('id')->all() === [$idle->id])
            ->assertSee('vessel with no sailing ahead')
            ->assertSee('sailing filling up');
    }

    public function test_a_busy_day_stays_short_and_asks_the_database_no_more(): void
    {
        $ferry = $this->ferry(50);
        $fill = function (int $from, int $to) use ($ferry) {
            foreach (range($from, $to) as $i) {
                $sailing = $this->sailing('2026-12-25', sprintf('%02d:15', $i), ['ferry_id' => $ferry->id, 'schedule_number' => "S-$i"]);
                $this->booking($sailing, 'Pending', '2026-12-25 02:00', $this->payment(100, 'Pending', null, 'Otc'));
                Message::create(['email' => 'ana@example.com', 'subject' => "Message $i", 'message' => 'Hello.', 'read' => false]);
            }
        };
        $queries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $page = $this->dashboard();

            return [$page, count(DB::getQueryLog())];
        };

        $fill(3, 8);
        [, $few] = $queries();
        $fill(9, 22);
        [$page, $many] = $queries();

        $this->assertLessThanOrEqual($few, $many);
        // The 4:15 has left; three more follow it, the rest are one click away
        $page->assertSee('See all 20 sailings today')->assertSee('Trip S-4')->assertSee('Trip S-7')->assertDontSee('Trip S-3')->assertDontSee('Trip S-8')
            ->assertSee('See all 20 unread')
            ->assertViewHas('sections', fn ($sections) => $sections['unpaid']['count'] === 18 // the 3:15 and 4:15 have left
                && $sections['unpaid']['amount'] === 1800.0
                && $sections['unpaid']['list']->count() === 5
                && $sections['unpaid']['list'][0]->lapses->format('H:i') === '05:15');
    }

    public function test_an_empty_harbour_still_renders(): void
    {
        $this->dashboard()
            ->assertSee('Nothing leaves port today')
            ->assertSee('Nothing on the timetable')
            ->assertSee('No paid revenue in 2026 yet')
            ->assertSee('No bookings yet')
            ->assertSee('Nothing needs you now.');
    }
}
