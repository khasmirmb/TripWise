<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function dashboard(string $role = 'admin')
    {
        return Livewire::actingAs(User::factory()->create(['type' => $role === 'admin' ? 1 : 0]))->test(Dashboard::class, ['scope' => $role]);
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

    public function test_bookings_are_counted_per_manila_day_and_month(): void
    {
        $sailing = $this->sailing('2026-12-27', '08:00');

        $this->booking($sailing, 'Paid', '2026-12-25 04:30');
        $this->booking($sailing, 'Pending', '2026-12-25 00:10'); // the 24th in UTC, still today in Manila
        $this->booking($sailing, 'Paid', '2026-12-24 23:50');
        $this->booking($sailing, 'Canceled', '2026-12-01 00:05'); // November in UTC, December in Manila
        $this->booking($sailing, 'Paid', '2026-11-20 10:00');

        $this->dashboard()
            ->assertViewHas('bookings', fn ($bookings) => $bookings['today'] === 2
                && $bookings['month'] === 4
                && count($bookings['daily']) === 14
                && array_slice($bookings['daily'], -2) === [1, 2])
            ->assertViewHas('statuses', fn ($statuses) => $statuses->all() === ['Paid' => 3, 'Canceled' => 1, 'Pending' => 1]
                || $statuses->all() === ['Paid' => 3, 'Pending' => 1, 'Canceled' => 1]);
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

        $this->dashboard()
            ->assertViewHas('revenue', fn ($revenue) => $revenue['month'] === 1500.0
                && $revenue['lastMonth'] === 600.0
                && $revenue['change'] === 150
                && $revenue['yearTotal'] === 2350.0
                && $revenue['year'][1] === 250.0 && $revenue['year'][10] === 600.0 && $revenue['year'][11] === 1500.0
                && array_slice($revenue['daily'], -1) === [500.0])
            ->assertSet('sales', fn ($sales) => count($sales) === 12 && array_sum($sales) === 2350.0)
            ->assertViewHas('pending', fn ($pending) => $pending['count'] === 1 && $pending['amount'] === 300.0 && $pending['percent'] === 14)
            ->assertViewHas('methods', fn ($methods) => $methods->all() === ['GCash' => 5, 'Over the counter' => 2])
            ->assertSee('Up 150%')
            ->assertDontSee('No paid revenue in 2026 yet');
    }

    public function test_comparison_is_hidden_when_last_month_had_no_revenue(): void
    {
        $this->payment(1000, 'Paid', '2026-12-10');

        $this->dashboard()
            ->assertViewHas('revenue', fn ($revenue) => $revenue['month'] === 1000.0 && $revenue['change'] === null)
            ->assertDontSee('on November');
    }

    public function test_todays_sailings_are_in_departure_order_with_seats_sold(): void
    {
        $ferry = Ferries::factory()->create(['capacity' => 50]);
        $afternoon = $this->sailing('2026-12-25', '14:00', ['ferry_id' => $ferry->id]);
        $soon = $this->sailing('2026-12-25', '05:40', ['ferry_id' => $ferry->id]);
        $left = $this->sailing('2026-12-25', '04:00', ['ferry_id' => $ferry->id]);
        $cancelled = $this->sailing('2026-12-25', '09:00', ['ferry_id' => $ferry->id, 'schedule_status' => 'Canceled']);
        $this->sailing('2026-12-26', '08:00');
        $this->sailing('2026-12-24', '08:00');

        // The afternoon sailing has its own seat rows: 4 seats, 2 booked
        foreach (['booked', 'booked', 'available', 'available'] as $i => $status) {
            Seat::create(['ferry_id' => $ferry->id, 'schedule_id' => $afternoon->id, 'seat_number' => "E$i", 'class' => 'Economy', 'seat_status' => $status]);
        }

        // The 5:40 has none yet, so the vessel's capacity counts; one paid passenger has not picked a seat, one pending booking does not count
        foreach (['Paid', 'Pending'] as $status) {
            Passenger::create([
                'booking_id' => $this->booking($soon, $status, '2026-12-24 12:00')->id, 'first_name' => 'Ana', 'last_name' => 'Reyes',
                'birthdate' => '1990-01-01', 'gender' => 'Female', 'accommodation' => 'Economy', 'discount_type' => 'Regular',
            ]);
        }

        $this->dashboard()
            ->assertViewHas('sailings', fn ($sailings) => $sailings->pluck('id')->all() === [$left->id, $soon->id, $cancelled->id, $afternoon->id]
                && $sailings->pluck('state')->all() === ['Departed', 'Boarding soon', 'Cancelled', 'Scheduled']
                && $sailings->pluck('sold')->all() === [0, 1, 0, 2]
                && $sailings->pluck('capacity')->all() === [50, 50, 50, 4])
            ->assertViewHas('seats', fn ($seats) => $seats === ['sold' => 3, 'capacity' => 154, 'percent' => 2])
            ->assertViewHas('next', fn ($next) => $next->id === $soon->id)
            ->assertSeeInOrder(['4:00', '5:40', '9:00', '2:00'])
            ->assertSee('4 sailings today: 1 departed, 2 still to leave.');
    }

    public function test_an_empty_harbour_still_renders(): void
    {
        $this->dashboard()
            ->assertSee('Nothing leaves port today')
            ->assertSee('Nothing on the timetable')
            ->assertSee('No paid revenue in 2026 yet')
            ->assertSee('No bookings yet')
            ->assertViewHas('seats', fn ($seats) => $seats === ['sold' => 0, 'capacity' => 0, 'percent' => 0]);
    }

    public function test_each_role_gets_its_own_dashboard_and_shell(): void
    {
        $admin = User::factory()->create(['type' => 1]);
        $staff = User::factory()->create(['type' => 0]);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSeeLivewire(Dashboard::class)
            ->assertSee('Add schedule')->assertSee('Settings')->assertSee('Administrator');

        $this->actingAs($staff)->get('/staff')->assertOk()->assertSeeLivewire(Dashboard::class)
            ->assertDontSee('Add schedule')->assertDontSee('Settings')->assertDontSee('Ferries');

        // The scope is locked to the signed-in role
        Livewire::actingAs($staff)->test(Dashboard::class, ['scope' => 'admin'])->assertForbidden();
    }
}
