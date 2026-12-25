<?php

namespace Tests\Feature;

use App\Livewire\TripSearch;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class TripSearchTest extends TestCase
{
    use RefreshDatabase;

    private const ZAM = 'Zamboanga Port';
    private const ISA = 'Isabela Port';
    private const LAM = 'Lamitan Port';
    private const JOLO = 'Jolo Port';

    private Ferries $cheap;
    private Ferries $dear;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Friday noon in Manila: "today" is 2026-12-25 and its morning sailings have left
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila'));

        foreach ([self::ZAM => 'Zamboanga City', self::ISA => 'Isabela', self::LAM => 'Lamitan', self::JOLO => 'Jolo Sulu'] as $name => $location) {
            Ports::create(compact('name', 'location'));
        }

        $this->cheap = $this->ferry([150, 220]);
        $this->dear = $this->ferry([200, 280]);
    }

    private function ferry(array $prices): Ferries
    {
        $ferry = Ferries::factory()->create();
        foreach ($prices as $index => $price) {
            Fares::create(['ferry_id' => $ferry->id, 'type' => $index ? 'Aircon' : 'Economy', 'price' => $price, 'seats' => 40]);
        }

        return $ferry;
    }

    private function sailing(string $from, string $to, string $date, string $time = '10:00:00', ?Ferries $ferry = null): void
    {
        Schedules::factory()->create([
            'ferry_id' => ($ferry ?? $this->cheap)->id,
            'departure_port' => $from,
            'arrival_port' => $to,
            'departure_date' => $date,
            'arrival_date' => $date,
            'departure_time' => $time,
        ]);
    }

    public function test_destinations_are_the_ports_with_sailings_still_to_leave_from_the_origin(): void
    {
        $this->sailing(self::ZAM, self::ISA, '2026-12-26');
        $this->sailing(self::ZAM, self::LAM, '2026-12-27');
        $this->sailing(self::ZAM, self::JOLO, '2026-12-24');            // left yesterday
        $this->sailing(self::ZAM, self::JOLO, '2026-12-25', '06:00:00'); // left this morning
        $this->sailing(self::ISA, self::ZAM, '2026-12-26');
        $this->sailing(self::ZAM, 'Nowhere Port', '2026-12-26');         // not a port we know

        Livewire::test(TripSearch::class)
            ->assertViewHas('places', fn ($places) => array_map(fn ($place) => array_keys($place['sails']), array_column($places, null, 'name')) === [
                self::ZAM => [self::ISA, self::LAM],
                self::ISA => [self::ZAM],
                self::LAM => [],
                self::JOLO => [],
            ])
            ->set('origin', self::ZAM)
            ->assertSet('destination', '')
            ->set('destination', self::JOLO)
            ->assertSet('destination', '')
            ->set('destination', self::LAM)
            ->assertSet('destination', self::LAM)
            // Isabela only sails to Zamboanga, so there is nothing left to choose
            ->set('origin', self::ISA)
            ->assertSet('destination', self::ZAM)
            // No sailings leave Jolo, and a made-up port is not a port
            ->set('origin', self::JOLO)
            ->assertSet('origin', '')
            ->set('origin', 'Nowhere Port')
            ->assertSet('origin', '')
            ->assertSet('destination', '');
    }

    public function test_port_menus_know_the_crossing_time_and_lowest_fare_of_every_route(): void
    {
        // Two ferries on one route, an overnight crossing back, and a route whose only sailing is cancelled
        $this->sailing(self::ZAM, self::ISA, '2026-12-26', '08:00:00', $this->dear);
        $this->sailing(self::ZAM, self::ISA, '2026-12-27', '08:30:00', $this->cheap);
        $this->sailing(self::ISA, self::ZAM, '2026-12-26', '18:00:00', $this->dear);
        $this->sailing(self::ZAM, self::LAM, '2026-12-26');
        Schedules::where('arrival_port', self::ISA)->update(['arrival_time' => '10:00:00']);
        Schedules::where('departure_port', self::ISA)->update(['arrival_time' => '02:00:00']);
        Schedules::where('arrival_port', self::LAM)->update(['schedule_status' => 'Canceled']);

        $search = Livewire::test(TripSearch::class)->assertViewHas('places', [
            ['name' => self::ZAM, 'city' => 'Zamboanga City', 'sails' => [self::ISA => ['crossing' => '1 h 30 min to 2 h', 'fare' => '₱150']]],
            ['name' => self::ISA, 'city' => 'Isabela', 'sails' => [self::ZAM => ['crossing' => '8 h', 'fare' => '₱200']]],
            ['name' => self::LAM, 'city' => 'Lamitan', 'sails' => []],
            ['name' => self::JOLO, 'city' => 'Jolo Sulu', 'sails' => []],
        ]);

        // The calendar does not offer the cancelled day either
        $search->set('origin', self::ZAM)
            ->assertSet('destination', self::ISA)
            ->set('destination', self::LAM)
            ->assertSet('destination', self::ISA)
            ->assertViewHas('days', fn ($days) => array_column($days, 'sailings') === [1, 1]);
    }

    public function test_month_shows_sailings_and_lowest_fare_per_day(): void
    {
        $this->sailing(self::ZAM, self::ISA, '2027-01-10', '08:00:00', $this->dear);
        $this->sailing(self::ZAM, self::ISA, '2027-01-10', '15:00:00', $this->cheap);
        $this->sailing(self::ZAM, self::ISA, '2027-01-12', '08:00:00', $this->dear);
        $this->sailing(self::ZAM, self::LAM, '2027-01-12');   // another route
        $this->sailing(self::ISA, self::ZAM, '2027-01-14');   // the way back
        $this->sailing(self::ZAM, self::ISA, '2027-02-01');   // another month

        $route = Livewire::test(TripSearch::class)
            ->set('origin', self::ZAM)
            ->set('destination', self::ISA)
            ->call('showMonth', '2027-01')
            ->assertSet('month', '2027-01')
            ->assertViewHas('days', [
                '2027-01-10' => ['sailings' => 2, 'fare' => 150.0, 'times' => ['08:00:00', '15:00:00']],
                '2027-01-12' => ['sailings' => 1, 'fare' => 200.0, 'times' => ['08:00:00']],
            ])
            ->assertViewHas('lowest', 150.0)
            ->assertSeeHtml('aria-label="Sunday, January 10, 2 sailings, from 150 pesos"')
            ->assertSeeHtml('aria-label="Tuesday, January 12, 1 sailing, from 200 pesos"')
            ->assertSeeHtml('aria-label="Monday, January 11, no sailings"');

        // Only the cheaper day carries the lowest-fare mark
        $this->assertMatchesRegularExpression('/data-date="2027-01-10"[^>]*data-low/', $route->html());
        $this->assertDoesNotMatchRegularExpression('/data-date="2027-01-12"[^>]*data-low/', $route->html());

        // Before a destination is chosen the calendar counts every sailing out of the origin
        Livewire::test(TripSearch::class)
            ->set('origin', self::ZAM)
            ->call('showMonth', '2027-01')
            ->assertViewHas('days', fn ($days) => $days['2027-01-12']['sailings'] === 2 && $days['2027-01-12']['fare'] === 150.0)
            ->call('pickDay', '2027-01-12')
            ->assertHasErrors('date')
            ->assertSet('departDate', null);
    }

    public function test_a_busy_timetable_costs_no_more_queries(): void
    {
        $this->sailing(self::ZAM, self::ISA, '2027-01-10');
        $open = function () {
            $queries = 0;
            DB::listen(function () use (&$queries) { $queries++; });
            $page = Livewire::test(TripSearch::class)->set(['origin' => self::ZAM, 'destination' => self::ISA])->call('showMonth', '2027-01');

            return [$queries, $page];
        };
        [$quiet] = $open();

        foreach (range(1, 26) as $n) {
            Ports::create(['name' => "Port $n", 'location' => "Town $n"]);
        }
        foreach (range(1, 30) as $day) {
            foreach (range(6, 20) as $hour) {
                $this->sailing(self::ZAM, self::ISA, sprintf('2027-01-%02d', $day), sprintf('%02d:00:00', $hour));
            }
        }
        [$busy, $page] = $open();

        $this->assertSame($quiet, $busy);
        $page->assertViewHas('days', fn ($days) => count($days) === 30 && $days['2027-01-05']['sailings'] === 15)
            ->assertViewHas('places', fn ($places) => count($places) === 30)
            ->assertSee('15 sailings, first at 6:00 AM');
    }

    public function test_month_stays_inside_the_bookable_window(): void
    {
        Livewire::test(TripSearch::class)
            ->assertSet('month', '2026-12')
            ->call('showMonth', '2026-11')
            ->assertSet('month', '2026-12')
            ->call('showMonth', '2031-01')
            ->assertSet('month', '2027-11')
            ->set('month', 'not-a-month')
            ->assertSet('month', '2026-12');
    }

    public function test_only_days_with_a_sailing_still_to_leave_can_be_picked(): void
    {
        $this->sailing(self::ZAM, self::ISA, '2026-12-24');             // yesterday
        $this->sailing(self::ZAM, self::ISA, '2026-12-25', '06:00:00'); // today, already left
        $this->sailing(self::ZAM, self::ISA, '2026-12-28');
        $this->sailing(self::ZAM, self::LAM, '2026-12-29');             // another route

        $search = Livewire::test(TripSearch::class)->set('origin', self::ZAM)->set('destination', self::ISA);

        foreach (['2026-12-24', '2026-12-25', '2026-12-27', '2026-12-29', '2026-02-31', 'tomorrow'] as $day) {
            $search->call('pickDay', $day)->assertHasErrors('date')->assertSet('departDate', null);
            // The property itself can be rewritten by the browser
            $search->set('departDate', $day)->assertSet('departDate', null);
        }

        $search->call('pickDay', '2026-12-28')
            ->assertHasNoErrors()
            ->assertSet('departDate', '2026-12-28')
            ->assertSeeHtml('name="depart_date" value="2026-12-28"')
            ->assertViewHas('reason', null)
            // The day does not sail on the new route, so it is dropped
            ->set('destination', self::LAM)
            ->assertSet('departDate', null)
            ->assertViewHas('reason', 'Pick a departure day');
    }

    public function test_round_trip_takes_a_departure_then_a_return_then_starts_over(): void
    {
        foreach (['2026-12-26', '2026-12-28', '2026-12-30'] as $day) {
            $this->sailing(self::ZAM, self::ISA, $day);
        }
        foreach (['2026-12-27', '2026-12-28', '2026-12-31'] as $day) {
            $this->sailing(self::ISA, self::ZAM, $day, '16:00:00');
        }

        Livewire::test(TripSearch::class)
            ->set('type', 'Round Trip')
            ->set('origin', self::ZAM)
            ->set('destination', self::ISA)
            ->call('pickDay', '2026-12-28')
            ->assertSet('departDate', '2026-12-28')
            ->assertSet('returnDate', null)
            ->assertViewHas('reason', 'Pick a return day')
            // The calendar now shows the way back
            ->assertViewHas('days', fn ($days) => array_keys($days) === ['2026-12-28', '2026-12-31'])
            // Before the departure, and a day that only sails outbound
            ->call('pickDay', '2026-12-27')->assertHasErrors('date')->assertSet('returnDate', null)
            ->call('pickDay', '2026-12-30')->assertHasErrors('date')->assertSet('returnDate', null)
            ->set('returnDate', '2026-12-27')->assertSet('returnDate', null)
            ->call('pickDay', '2026-12-31')
            ->assertHasNoErrors()
            ->assertSet('returnDate', '2026-12-31')
            ->assertViewHas('reason', null)
            ->assertViewHas('dates', 'Mon, Dec 28 → Thu, Dec 31, 3 nights')
            ->assertSeeHtml('name="return_date" value="2026-12-31"')
            // A third click is a new departure
            ->call('pickDay', '2026-12-26')
            ->assertSet('departDate', '2026-12-26')
            ->assertSet('returnDate', null)
            // Same-day return is allowed, as the search itself allows it
            ->call('pickDay', '2026-12-28')
            ->assertSet('returnDate', '2026-12-28')
            ->call('pickDay', '2026-12-28')
            ->call('pickDay', '2026-12-31')
            // One way has no return; swapping keeps only what still sails
            ->set('type', 'One Way')
            ->assertSet('departDate', '2026-12-28')
            ->assertSet('returnDate', null)
            // The page swaps the two ports itself and sends both at once
            ->update(updates: ['origin' => self::ISA, 'destination' => self::ZAM])
            ->assertSet('origin', self::ISA)
            ->assertSet('destination', self::ZAM)
            ->assertSet('departDate', '2026-12-28')
            ->set('type', 'anything else')
            ->assertSet('type', 'One Way')
            ->set('passengers', 99)
            ->assertSet('passengers', Setting::get('max_passengers'))
            ->set('passengers', 'none')
            ->assertSet('passengers', 1);
    }

    public function test_search_page_posts_the_fields_the_sailings_list_expects(): void
    {
        $this->sailing(self::ZAM, self::ISA, '2026-12-28');

        $this->get('/booking/search')
            ->assertOk()
            ->assertSeeLivewire(TripSearch::class)
            ->assertSee('action="' . route('booking.schedule.show') . '"', false)
            ->assertSee('name="type"', false)
            ->assertSee('name="origin" value=""', false)
            ->assertSee('name="destination" value=""', false)
            ->assertSee('role="listbox"', false)
            ->assertSee('name="depart_date"', false)
            ->assertSee('name="return_date"', false)
            ->assertSee('name="passenger"', false);

        // A link can bring the route along; a day that does not sail is dropped, the ports stay
        $this->get('/booking/search?' . http_build_query(['origin' => self::ZAM, 'destination' => self::ISA, 'depart_date' => '2026-12-29', 'type' => ['x']]))
            ->assertOk()
            ->assertSee('name="origin" value="' . self::ZAM . '"', false)
            ->assertSee('name="destination" value="' . self::ISA . '"', false)
            ->assertSee('name="depart_date" value=""', false);

        // Sent back with an error, the search starts from what was asked for
        $this->withSession(['_old_input' => ['type' => 'One Way', 'origin' => self::ZAM, 'destination' => self::ISA, 'depart_date' => '2026-12-28', 'passenger' => '3']])
            ->get('/booking/search')
            ->assertOk()
            ->assertSee('name="origin" value="' . self::ZAM . '"', false)
            ->assertSee('name="destination" value="' . self::ISA . '"', false)
            ->assertSee('name="depart_date" value="2026-12-28"', false)
            ->assertSee('name="passenger" value="3"', false);

        $this->post(route('booking.schedule.show'), ['type' => 'One Way', 'origin' => self::ZAM, 'destination' => self::ISA, 'depart_date' => '2026-12-28', 'return_date' => '', 'passenger' => 3])
            ->assertOk()
            ->assertSessionHasNoErrors();
    }
}
