<?php

namespace Tests\Feature;

use App\Livewire\ContactsTable;
use App\Livewire\PassengersTable;
use App\Livewire\PaymentsTable;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class RecordsTest extends TestCase
{
    use RefreshDatabase;

    const SUPERVISOR = 0;
    const ADMIN = 1;
    const TICKETING = 2;
    const BOARDING = 3;
    const FINANCE = 6;

    protected function setUp(): void
    {
        parent::setUp();

        // 5 AM on Christmas in Manila is still the 24th in UTC, which is how timestamps are stored
        Carbon::setTestNow(Carbon::parse('2026-12-25 05:00', 'Asia/Manila'));
    }

    private function as(int $role, string $component, array $query = [])
    {
        return Livewire::withQueryParams($query)->actingAs(User::factory()->create(['type' => $role]))->test($component);
    }

    private function payment(float $amount, string $status = 'Paid', ?string $date = '2026-12-25', string $method = 'Gcash', array $extra = []): Payment
    {
        return Payment::create($extra + [
            'payment_amount' => $amount, 'depart_total' => $amount, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0,
            'payment_method' => $method, 'payment_status' => $status, 'payment_date' => $date,
        ]);
    }

    private function booking(array $contact = [], ?Payment $payment = null, array $sailing = [], string $status = 'Paid'): Booking
    {
        $contact = ContactPerson::create($contact + ['name' => 'Juan Cruz', 'phone' => '0912 345 6789', 'email' => 'juan@example.com', 'address' => 'Zamboanga']);

        return Booking::create([
            'schedule_id' => Schedules::factory()->create($sailing)->id, 'contact_person_id' => $contact->id, 'payment_id' => ($payment ?? $this->payment(0))->id,
            'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
        ]);
    }

    private function passenger(Booking $booking, array $extra = []): Passenger
    {
        return $booking->passengers()->create($extra + [
            'first_name' => 'Maria', 'middle_name' => 'Reyes', 'last_name' => 'Santos', 'birthdate' => '1996-03-14', 'gender' => 'Female',
            'accommodation' => 'Economy', 'discount_type' => 'Regular',
        ]);
    }

    private function csv($component): string
    {
        return base64_decode($component->effects['download']['content']);
    }

    public function test_each_page_opens_only_for_the_roles_that_have_it(): void
    {
        $pages = ['payments' => 'admin.record.payment', 'passengers' => 'admin.record.passenger', 'contacts' => 'admin.record.contact'];
        $components = ['payments' => PaymentsTable::class, 'passengers' => PassengersTable::class, 'contacts' => ContactsTable::class];

        foreach (array_keys(User::ROLES) as $type) {
            $user = User::factory()->create(['type' => $type]);

            foreach ($pages as $ability => $route) {
                // Whoever takes money opens Payments too, but only gets the cashier counter (TillTest)
                $opens = $user->may($ability) || ($ability === 'payments' && $user->may('collect'));
                $this->actingAs($user)->get(route($route))->assertStatus($opens ? 200 : 403);
                Livewire::actingAs($user)->test($components[$ability])->assertStatus($user->may($ability) ? 200 : 403);
            }
        }
    }

    public function test_actions_are_refused_once_the_role_is_taken_away(): void
    {
        $payment = $this->payment(100, Payment::REFUND_DUE);
        $user = User::factory()->create(['type' => self::FINANCE]);
        $export = Livewire::actingAs($user)->test(PaymentsTable::class);
        $refund = Livewire::actingAs($user)->test(PaymentsTable::class);

        $user->forceFill(['type' => self::BOARDING])->save();

        $export->call('export')->assertForbidden();
        $refund->call('markRefunded', $payment->id)->assertForbidden();
        $this->assertSame(Payment::REFUND_DUE, $payment->fresh()->payment_status);
    }

    public function test_bookings_are_linked_only_for_roles_that_can_open_them(): void
    {
        $booking = $this->booking();
        $this->passenger($booking);
        $link = route('admin.booking.edit', ['booking' => $booking->id]);

        $this->as(self::SUPERVISOR, PaymentsTable::class)->assertSee($link);
        $this->as(self::FINANCE, PaymentsTable::class)->assertSee($booking->reference_number)->assertDontSee($link);
        $this->as(self::TICKETING, ContactsTable::class)->assertSee($link);
        $this->as(self::FINANCE, ContactsTable::class)->assertDontSee($link);
        $this->as(self::BOARDING, PassengersTable::class)->set('person', $booking->passengers->first()->id)->assertSee($booking->reference_number)->assertDontSee($link);
    }

    public function test_payment_figures_follow_the_filters(): void
    {
        $this->payment(100);
        $this->payment(200, 'Paid', '2026-12-02', 'card');
        $this->payment(400, 'Paid', '2026-11-30', 'Otc');
        $this->payment(5000, 'Canceled', null);
        $this->booking([], $this->payment(50, 'Pending', null), [], 'Pending');
        $lapsed = $this->payment(70, 'Pending', null);
        $this->booking([], $lapsed, [], 'Pending')->forceFill(['created_at' => now()->subHours(2)])->save();

        $page = $this->as(self::FINANCE, PaymentsTable::class)
            ->assertViewHas('todayTotal', 100)
            ->assertViewHas('monthTotal', 300)
            ->assertViewHas('owed', 50)
            ->assertViewHas('lapsed', 70)
            ->assertViewHas('collected', ['payments' => 3, 'amount' => 700.0])
            ->assertViewHas('methods', fn ($methods) => $methods['Card'] === ['payments' => 1, 'amount' => 200.0] && $methods['Otc']['amount'] === 400.0);

        $page->set('method', 'Card')
            ->assertViewHas('todayTotal', 0)
            ->assertViewHas('monthTotal', 200)
            ->assertViewHas('collected', ['payments' => 1, 'amount' => 200.0])
            ->assertViewHas('payments', fn ($payments) => $payments->total() === 1);

        $page->call('clearFilters')->set('from', '2026-12-01')->set('to', '2026-12-24')
            ->assertViewHas('collected', ['payments' => 1, 'amount' => 200.0])
            ->assertViewHas('payments', fn ($payments) => $payments->total() === 1); // the unpaid ones were made on the 25th in Manila

        $page->call('clearFilters')->set('status', 'Paid')->assertViewHas('totals', fn ($totals) => $totals->map(fn ($sum) => (float) $sum->amount)->all() === ['Paid' => 700.0]);

        // Paid, unpaid and cancelled money is summed apart
        $page->call('clearFilters')->assertViewHas('totals', fn ($totals) => $totals->map(fn ($sum) => (float) $sum->amount)->sortKeys()->all() === ['Canceled' => 5000.0, 'Paid' => 700.0, 'Pending' => 120.0]);
    }

    public function test_the_month_and_status_links_still_work(): void
    {
        $this->payment(100);
        $this->payment(400, 'Paid', '2026-11-30');
        $this->payment(50, 'Pending', null);

        $this->as(self::FINANCE, PaymentsTable::class, ['status' => 'Paid', 'month' => '2026-11'])
            ->assertSet('from', '2026-11-01')->assertSet('to', '2026-11-30')->assertSet('month', '2026-11')
            ->assertViewHas('payments', fn ($payments) => $payments->pluck('payment_amount')->map(fn ($amount) => (float) $amount)->all() === [400.0]);

        $this->as(self::FINANCE, PaymentsTable::class, ['status' => 'Pending', 'month' => 'nonsense'])
            ->assertViewHas('payments', fn ($payments) => $payments->total() === 1);

        $this->as(self::FINANCE, PaymentsTable::class, ['from' => '2026-02-31'])->assertViewHas('days', ['', '']);
    }

    public function test_the_export_holds_the_filtered_ledger_and_defuses_formulas(): void
    {
        $evil = $this->payment(330, extra: ['depart_total' => 300, 'discount_total' => 30, 'service_total' => 10, 'paymongo_id' => '@SUM(A1)']);
        $booking = $this->booking(['name' => '=HYPERLINK("http://evil.test","Refund")'], $evil, ['departure_port' => '-Jolo Port', 'arrival_port' => 'Isabela Port']);
        $this->payment(999, 'Pending', null);

        $page = $this->as(self::FINANCE, PaymentsTable::class)->set('status', 'Paid')->call('export')->assertFileDownloaded('payments-2026-12-25.csv');
        $lines = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\n", trim($this->csv($page))));

        $this->assertCount(2, $lines);
        $this->assertSame([
            '2026-12-25', $booking->reference_number, '\'=HYPERLINK("http://evil.test","Refund")', "'-Jolo Port to Isabela Port", 'GCash', 'Paid',
            '300.00', '50.00', '30.00', '10.00', '330.00', "'@SUM(A1)", '',
        ], $lines[1]);
    }

    public function test_a_refund_shows_its_reason_and_booking_and_is_not_collected(): void
    {
        $paid = $this->payment(100, extra: ['paymongo_id' => 'pay_first']);
        $booking = $this->booking([], $paid);
        // A second payment for the same trip: a row of its own, tied to the booking only by its event
        $refund = $this->payment(307.5, Payment::REFUND_DUE, extra: ['depart_total' => 0, 'paymongo_id' => 'pay_again']);
        DB::table('payment_events')->insert([
            'gateway_payment_id' => 'pay_again', 'payment_id' => $paid->id, 'type' => 'booking', 'amount' => 307.5, 'problem' => 'This booking had already been paid for.',
        ]);

        $page = $this->as(self::FINANCE, PaymentsTable::class)
            ->assertViewHas('refunds', fn ($refunds) => (int) $refunds->payments === 1 && (float) $refunds->amount === 307.5)
            ->assertViewHas('collected', ['payments' => 1, 'amount' => 100.0])
            ->set('status', Payment::REFUND_DUE)
            ->assertSee('This booking had already been paid for.')
            ->assertSee($booking->reference_number)
            ->assertDontSee('cargo');

        // The customer's reference finds the refund too
        $page->set('search', $booking->reference_number)->assertViewHas('payments', fn ($payments) => $payments->pluck('id')->all() === [$refund->id]);
        $this->assertStringContainsString('This booking had already been paid for.', $this->csv($page->call('export')));
    }

    public function test_a_refund_is_recorded_once_and_only_when_due(): void
    {
        $refund = $this->payment(307.5, Payment::REFUND_DUE);
        $paid = $this->payment(100);

        // Seeing payments is not enough. Every role that sees them may refund today, so take that ability away here
        Gate::define('refunds', fn () => false);
        $this->as(self::FINANCE, PaymentsTable::class)->assertSee('Cancelled by staff.')->assertDontSee('Mark refunded')
            ->call('markRefunded', $refund->id)->assertForbidden();
        $this->assertSame(Payment::REFUND_DUE, $refund->fresh()->payment_status);
        Gate::define('refunds', fn (User $user) => $user->may('refunds'));

        $page = $this->as(self::FINANCE, PaymentsTable::class)->assertSee('Mark refunded');
        $page->call('markRefunded', $refund->id)->assertSee('The refund is recorded.');
        $this->assertSame('Refunded', $refund->fresh()->payment_status);

        $page->call('markRefunded', $refund->id)->assertSee('already recorded');
        $page->call('markRefunded', $paid->id)->assertSee('already recorded');
        $this->assertSame('Paid', $paid->fresh()->payment_status);
        $page->assertViewHas('refunds', fn ($refunds) => (int) $refunds->payments === 0);
    }

    public function test_passengers_are_people_with_age_trips_seat_and_boarding(): void
    {
        $sailing = ['departure_date' => '2026-12-26', 'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Lamitan Port'];
        $booking = $this->booking([], null, $sailing);
        $seat = Seat::create(['ferry_id' => $booking->schedule->ferry_id, 'schedule_id' => $booking->schedule_id, 'seat_number' => 'E77', 'class' => 'Economy', 'seat_status' => 'booked']);
        $maria = $this->passenger($booking, ['seat_id' => $seat->id, 'boarded_at' => now()]);
        $this->passenger($booking, ['first_name' => 'Pedro', 'discount_type' => 'Senior', 'birthdate' => '1950-01-01']);
        $this->passenger($this->booking([], null, ['departure_date' => '2026-12-20']));
        $this->passenger($this->booking([], null, ['departure_date' => '2026-12-28'], 'Canceled'));

        $page = $this->as(self::BOARDING, PassengersTable::class)
            ->assertSee('Maria Santos')->assertSee('30 years old')->assertSee('senior fare')->assertSee('E77')->assertSee('2 trips booked')
            ->assertDontSee('Mar 14, 1996') // the full birthday is only in the details
            ->assertViewHas('days', fn ($days) => $days->values()->all() === [2, 1]);

        $page->set('day', '2026-12-26')
            ->assertSee('Zamboanga Port to Lamitan Port')
            ->assertSeeInOrder(['1 of 2', 'boarded'])
            ->assertViewHas('passengers', fn ($passengers) => $passengers->total() === 2)
            ->set('discount', 'Senior')
            ->assertViewHas('passengers', fn ($passengers) => $passengers->total() === 1)
            ->assertViewHas('discounts', fn ($discounts) => $discounts->count() === 2)
            ->assertSeeInOrder(['1 of 2', 'boarded']); // the sailing's own count, not the filter's

        $page->call('clearFilters')->set('boarded', 'no')
            ->assertViewHas('gate', fn ($gate) => (int) $gate->no === 2 && (int) $gate->yes === 1)
            ->assertViewHas('passengers', fn ($passengers) => $passengers->total() === 2); // the cancelled one is not missing

        $page->call('clearFilters')->set('search', 'maria santos')
            ->assertViewHas('passengers', fn ($passengers) => $passengers->total() === 3)
            ->set('person', $maria->id)->assertSee('Mar 14, 1996');
    }

    public function test_a_contact_is_one_person_with_their_bookings_and_trips(): void
    {
        $this->booking(['phone' => '0900 000 0000'], null, ['departure_date' => '2026-12-20', 'departure_port' => 'Old Port']);
        $this->booking(['name' => 'juan cruz'], null, ['departure_date' => '2026-12-27', 'departure_port' => 'Next Port']);
        $this->booking([], null, ['departure_date' => '2026-12-26', 'departure_port' => 'Cancelled Port'], 'Canceled');
        $this->booking(['name' => 'Ana Lim', 'email' => 'ana@example.com']);

        $this->as(self::FINANCE, ContactsTable::class)
            ->assertViewHas('contacts', fn ($contacts) => $contacts->total() === 2)
            ->assertSee('3 bookings')->assertSeeInOrder(['Next Port', 'Old Port'])->assertDontSee('Cancelled Port')
            ->assertSeeHtml('href="tel:09123456789"')->assertSeeHtml('href="mailto:juan@example.com"')->assertDontSee('0900 000 0000')
            ->set('letter', 'A')->assertSee('Ana Lim')->assertDontSee('juan@example.com')
            ->call('clearFilters')->set('search', 'juan@example')->assertDontSee('Ana Lim');
    }

    public function test_the_lists_do_not_query_per_row(): void
    {
        $count = function (string $component) {
            $queries = 0;
            // ComposerServiceProvider reads the social links again for every view and partial; that is not these pages' doing
            DB::listen(function ($query) use (&$queries) { $queries += str_contains($query->sql, '"socials"') ? 0 : 1; });
            $this->as(self::ADMIN, $component);

            return $queries;
        };
        $fill = function (int $times) {
            foreach (range(1, $times) as $i) {
                $this->passenger($this->booking(['name' => "Person $i $times", 'email' => "p$i$times@example.com"]), ['first_name' => "Person $i $times"]);
            }
        };

        $fill(2);
        $components = [PaymentsTable::class, PassengersTable::class, ContactsTable::class];
        $few = array_map($count, $components);
        $fill(8);

        $this->assertSame($few, array_map($count, $components));
    }
}
