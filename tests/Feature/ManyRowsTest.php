<?php

namespace Tests\Feature;

use App\Livewire\BoardingList;
use App\Livewire\BookingsTable;
use App\Livewire\CargoDeck;
use App\Livewire\ContactsTable;
use App\Livewire\Dashboard;
use App\Livewire\FerriesTable;
use App\Livewire\MessagesInbox;
use App\Livewire\NextSailings;
use App\Livewire\PassengersTable;
use App\Livewire\PaymentsTable;
use App\Livewire\PortsTable;
use App\Livewire\SailingPicker;
use App\Livewire\SchedulesTable;
use App\Livewire\TripSearch;
use App\Livewire\UsersTable;
use App\Models\Booking;
use App\Models\Ferries;
use App\Models\Ports;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A terminal that has been open for a while: every list shows one page, and costs the same with ten times the rows.
 * MANY_ROWS_PREVIEW=admin.booking (a route name, or a path such as "/admin?x=y") also writes that page to
 * public/tmp-many-rows.html to look at. It is a picture: only what needs no server works in it.
 */
class ManyRowsTest extends TestCase
{
    use RefreshDatabase;

    /** Component => what its view calls the page of rows. */
    const LISTS = [BookingsTable::class => 'bookings', PaymentsTable::class => 'payments', PassengersTable::class => 'passengers', ContactsTable::class => 'contacts', MessagesInbox::class => 'messages'];

    private User $admin;
    private $ports;
    private $ferries;
    private int $loaded = 0;
    private array $costs = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-03-01 09:00', 'Asia/Manila'));

        $this->admin = User::factory()->create(['type' => 1, 'firstname' => 'Aaron', 'lastname' => 'Admin']);
        $this->ports = Ports::factory(6)->sequence(fn ($i) => ['name' => ['Zamboanga', 'Isabela', 'Lamitan', 'Jolo', 'Bongao', 'Siasi'][$i->index] . ' Port'])->create();
        $this->ferries = Ferries::factory(5)->sequence(fn ($i) => ['name' => 'MV Test Vessel ' . $i->index])->create();

        foreach ($this->ferries as $ferry) {
            $ferry->fares()->createMany([['type' => 'Economy', 'price' => 350, 'seats' => 160], ['type' => 'Aircon', 'price' => 550, 'seats' => 40]]);
        }
    }

    /** Bookings $from to $to: each with a contact, a payment, three passengers and a message; one sailing for every four. */
    private function fill(int $from, int $to): void
    {
        $stamp = fn (int $n) => ['created_at' => now('UTC')->subMinutes($n * 7), 'updated_at' => now('UTC')];
        $rows = [];

        foreach (range($from, $to) as $n) {
            $trip = intdiv($n - 1, 4) + 1;
            $status = ['Paid', 'Paid', 'Pending', 'Canceled'][$n % 4];
            $name = $n % 9 === 0 ? "Maria Concepcion Villanueva-Santiago Dela Cruz $n" : ['Juan', 'Maria', 'Ahmad', 'Liza', 'Ramon'][$n % 5] . ' ' . ['Santos', 'Reyes', 'Abdul', 'Garcia'][$n % 4] . " $n";
            $amount = $n % 11 === 0 ? 1234567 : 1050;

            // Two sailings an hour from this morning on, and every fifth one in the past
            if (($n - 1) % 4 === 0) {
                $leaves = $trip % 5 === 0 ? now('Asia/Manila')->subHours($trip * 3) : now('Asia/Manila')->addMinutes(30 * $trip);
                $lands = $leaves->copy()->addHours(2);
                $rows['schedules'][] = ['id' => $trip, 'ferry_id' => $this->ferries[$trip % 5]->id, 'departure_port' => $this->ports[$trip % 6]->name, 'arrival_port' => $this->ports[($trip + 1) % 6]->name,
                    'departure_date' => $leaves->toDateString(), 'departure_time' => $leaves->format('H:i:s'), 'arrival_date' => $lands->toDateString(), 'arrival_time' => $lands->format('H:i:s'),
                    'schedule_number' => "S-$trip", 'schedule_status' => 'In Progress'] + $stamp($n);
            }

            $rows['contact_persons'][] = ['id' => $n, 'name' => $name, 'email' => "person$n@example.com", 'phone' => '0912 345 6789', 'address' => 'Tetuan, Zamboanga City'] + $stamp($n);
            $rows['payments'][] = ['id' => $n, 'payment_amount' => $amount, 'depart_total' => $amount, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0,
                'payment_date' => $status === 'Paid' ? now('Asia/Manila')->subDays($n % 60)->toDateString() : null, 'payment_method' => $n % 3 ? 'Gcash' : 'Otc', 'payment_status' => $status] + $stamp($n);
            $rows['bookings'][] = ['id' => $n, 'schedule_id' => $trip, 'contact_person_id' => $n, 'payment_id' => $n, 'trip_type' => 'One Way', 'status' => $status, 'reference_number' => sprintf('MANY-%011d', $n)] + $stamp($n);
            $rows['messages'][] = ['email' => "person$n@example.com", 'subject' => "Question $n", 'message' => 'May I bring my motorcycle on the morning trip to Basilan?', 'read' => $n % 3 > 0] + $stamp($n);

            foreach (['Regular', 'Senior', 'Student'] as $i => $discount) {
                $rows['passengers'][] = ['booking_id' => $n, 'first_name' => explode(' ', $name)[0] . $i, 'middle_name' => null, 'last_name' => "Santos$n", 'birthdate' => (1950 + ($n + $i * 20) % 60) . '-05-17', 'gender' => 'Female',
                    'accommodation' => $i ? 'Economy' : 'Aircon', 'discount_type' => $discount] + $stamp($n);
            }
        }

        foreach (['schedules', 'contact_persons', 'payments', 'bookings', 'passengers', 'messages'] as $table) {
            foreach (array_chunk($rows[$table], 60) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    private function open(string $component, array $query = [])
    {
        return Livewire::withQueryParams($query)->actingAs($this->admin)->test($component);
    }

    public function test_each_list_shows_one_page_and_keeps_filters_search_and_page_together(): void
    {
        $this->fill(1, 300);

        foreach (self::LISTS as $component => $rows) {
            $list = $this->open($component)->assertOk();
            $first = $list->viewData($rows);

            $this->assertCount(20, $first, $component);
            $this->assertGreaterThanOrEqual(300, $first->total(), $component);
            $list->assertSee('1 to 20')->assertSeeHtml('aria-label="Next page"')->assertSeeHtml('aria-label="Rows per page"');

            $second = $list->call('nextPage')->assertSee('21 to 40')->viewData($rows);
            $this->assertEmpty(array_intersect($first->modelKeys(), $second->modelKeys()), "$component repeats rows on page 2");

            // The same page from its address; searching while on page 2 goes back to page 1
            $this->assertSame($second->modelKeys(), $this->open($component, ['page' => 2])->viewData($rows)->modelKeys(), $component);
            $found = $list->set('search', [PassengersTable::class => 'Santos7', MessagesInbox::class => 'person7'][$component] ?? 'Juan')->viewData($rows);
            $this->assertSame(1, $found->currentPage(), $component);
            $this->assertLessThan($first->total(), $found->total(), $component);

            // Past the end, as after deleting rows or from an old link: the last page, not an empty one
            $this->assertSame($first->lastPage(), $this->open($component, ['page' => 9999])->viewData($rows)->currentPage(), $component);
        }

        $paid = $this->open(BookingsTable::class, ['status' => 'Paid', 'search' => 'example', 'page' => 2])->viewData('bookings');
        $this->assertSame([150, 2], [$paid->total(), $paid->currentPage()]);
        $this->assertSame(['Paid'], $paid->pluck('status')->unique()->all());
    }

    public function test_sailings_vessels_ports_and_team_are_paged_too(): void
    {
        $this->fill(1, 400); // 100 sailings, 80 of them still to leave
        Ferries::factory(20)->create();
        Ports::factory(24)->create();
        User::factory(39)->sequence(fn ($i) => ['type' => $i->index % 8])->create();

        foreach ([[SchedulesTable::class, ['list' => 'upcoming'], 80], [FerriesTable::class, [], 25], [PortsTable::class, [], 30], [UsersTable::class, [], 40]] as [$component, $query, $total]) {
            $this->open($component, $query)->assertSeeHtml("1 to 20</span> of $total")
                ->call('nextPage')->assertSeeHtml('21 to ' . min(40, $total) . "</span> of $total");
        }

        // The open vessel stays open while the list goes to another page
        $last = Ferries::orderByDesc('name')->first();
        $this->open(FerriesTable::class, ['page' => 2])->call('show', $last->id)->assertSee('21 to 25')
            ->call('previousPage')->assertSee('1 to 20')->assertViewHas('ferry', fn ($ferry) => $ferry->is($last));
    }

    public function test_the_rows_per_page_are_remembered_and_limited(): void
    {
        $this->fill(1, 120);

        $list = $this->open(BookingsTable::class)->call('gotoPage', 3)->set('rows', 50);
        $this->assertSame([50, 1], [$list->viewData('bookings')->count(), $list->viewData('bookings')->currentPage()]);
        $this->assertCount(50, $this->open(PaymentsTable::class)->viewData('payments'), 'One choice for every list');

        $this->assertCount(20, $list->set('rows', 100000)->viewData('bookings'));
    }

    public function test_opening_a_row_and_the_refresh_keep_the_page(): void
    {
        $this->fill(1, 100);

        $bookings = $this->open(BookingsTable::class)->call('gotoPage', 3);
        $shown = $bookings->viewData('bookings')->modelKeys();
        $bookings->call('show', $shown[4])->call('$refresh');
        $this->assertSame($shown, $bookings->viewData('bookings')->modelKeys());
        $this->assertSame($shown[4], $bookings->viewData('shown')->id);

        $people = $this->open(PassengersTable::class)->call('gotoPage', 3);
        $shown = $people->viewData('passengers')->modelKeys();
        $people->set('person', $shown[4]);
        $this->assertSame($shown, $people->viewData('passengers')->modelKeys());
    }

    public function test_no_list_asks_more_queries_when_there_are_ten_times_more_rows(): void
    {
        $this->fill(1, 60);
        $sailing = Booking::find(1)->schedule_id;

        $pages = array_map(fn () => [], self::LISTS) + [
            Dashboard::class => [], SchedulesTable::class => ['list' => 'upcoming'], FerriesTable::class => [], PortsTable::class => [], UsersTable::class => [],
            BoardingList::class => ['sailing' => $sailing], CargoDeck::class => ['sailing' => $sailing], NextSailings::class => [], TripSearch::class => [], SailingPicker::class => [],
        ];

        // What the search page leaves behind for the sailing picker
        session(['passenger' => 1, 'origin' => $this->ports[0]->name, 'destination' => $this->ports[1]->name, 'search_dates' => ['depart' => '2027-03-01', 'return' => null]]);

        $cost = fn () => array_map(function (string $component, array $query) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $page = $this->open($component, $query);
            $load = count(DB::getQueryLog());

            DB::flushQueryLog();
            $this->loaded = 0;
            $page->call('$refresh'); // what wire:poll does
            $refresh = count(DB::getQueryLog());

            // A page of rows with what belongs to them, never a whole table
            $this->assertLessThan(700, $this->loaded, "$component loads $this->loaded records");
            $this->costs[$component] = "$load queries on opening; $refresh and $this->loaded records on each refresh";

            return "$component: $load on opening, $refresh on each refresh";
        }, array_keys($pages), $pages);

        Event::listen('eloquent.retrieved: *', fn () => $this->loaded++);
        $cost(); // the first one also fills the caches (settings, schema checks)
        $few = $cost();
        $this->fill(61, 600);
        $this->assertSame($few, $cost());

        if (getenv('MANY_ROWS_PREVIEW')) {
            fwrite(STDERR, print_r($this->costs, true));
        }
    }

    public function test_preview(): void
    {
        if (! $page = getenv('MANY_ROWS_PREVIEW')) {
            $this->markTestSkipped('Set MANY_ROWS_PREVIEW to a route name to look at a page with many rows.');
        }

        $this->fill(1, 600);

        // One full boat: 200 people on the first sailing
        DB::table('bookings')->where('id', '<=', 67)->update(['schedule_id' => 1, 'status' => 'Paid']);

        // 25 vessels, 30 ports, 40 people in the team
        Ferries::factory(20)->sequence(fn ($i) => ['name' => 'MV Another Vessel ' . $i->index])->create();
        Ports::factory(24)->sequence(fn ($i) => ['name' => 'Test Harbour ' . $i->index . ' Port'])->create();
        User::factory(39)->sequence(fn ($i) => ['type' => $i->index % 8])->create();

        $html = $this->actingAs($this->admin)->get(str_starts_with($page, '/') ? $page : route($page))->assertOk()->getContent();

        // Its automatic refresh would ask the running site, which has other rows
        file_put_contents(public_path('tmp-many-rows.html'), preg_replace('/\swire:poll[\w.]*(="[^"]*")?/', '', str_replace(config('app.url'), '', $html)));
        $this->assertStringContainsString('</html>', $html);
    }
}
