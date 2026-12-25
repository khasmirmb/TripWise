<?php

namespace Tests\Feature;

use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Setting;
use App\Support\PortTowns;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // the asset manifest is missing while a build is running
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila'));

        foreach (['North Port' => 'Northtown', 'South Port' => 'Southtown', 'Quiet Port' => 'Quietville'] as $name => $location) {
            Ports::create(compact('name', 'location'));
        }
    }

    private function sailing(array $more = []): Schedules
    {
        return Schedules::factory()->create($more + [
            'departure_port' => 'North Port', 'arrival_port' => 'South Port', 'schedule_status' => 'In Progress',
            'departure_date' => '2026-12-27', 'arrival_date' => '2026-12-27', 'departure_time' => '08:00', 'arrival_time' => '10:00',
        ]);
    }

    /** What the hero's ticket and map were given: today, the ports with their positions, and the routes that can be booked. */
    private function hero(): array
    {
        preg_match('~id="hero-data">(.*?)</script>~s', $this->get('/')->assertOk()->getContent(), $m);

        return json_decode($m[1] ?? '{}', true);
    }

    public function test_the_ticket_offers_only_routes_and_days_that_can_still_be_booked(): void
    {
        $this->sailing();
        $this->sailing(['departure_time' => '15:00']);                                              // same day, offered once
        $this->sailing(['departure_date' => '2026-12-25', 'departure_time' => '09:00']);            // left this morning
        $this->sailing(['departure_date' => '2026-12-28', 'schedule_status' => 'Cancelled']);
        $this->sailing(['departure_date' => '2026-12-29', 'arrival_port' => 'Unknown Port']);       // no such port

        $this->sailing(['departure_port' => 'South Port', 'arrival_port' => 'North Port', 'departure_date' => '2027-03-01']); // months away, still a route

        $this->assertSame([
            'North Port' => ['South Port' => ['days' => [2], 'at' => '8:00 AM', 'minutes' => 120]],
            'South Port' => ['North Port' => ['days' => [66], 'at' => '8:00 AM', 'minutes' => 120]],
        ], $this->hero()['legs']);
    }

    public function test_the_ticket_carries_its_values_into_the_search(): void
    {
        $this->sailing();

        $this->get('/')->assertSee('action="' . route('booking.search.show') . '"', false)
            ->assertSee('name="origin"', false)->assertSee('name="destination"', false)->assertSee('name="depart_date"', false)
            ->assertSeeText('Sun, Dec 27 at 8:00 AM, Northtown to Southtown');

        $this->get(route('booking.search.show', ['origin' => 'North Port', 'destination' => 'South Port', 'depart_date' => '2026-12-27']))
            ->assertOk()->assertSee('name="origin" value="North Port"', false)
            ->assertSee('name="destination" value="South Port"', false)->assertSee('name="depart_date" value="2026-12-27"', false);
    }

    public function test_the_home_page_says_so_when_nothing_can_be_booked(): void
    {
        $this->get('/')->assertOk()->assertSee('No sailings are open for booking right now.')->assertDontSee('Find my ferry');
    }

    public function test_the_map_places_ports_by_their_town_and_leaves_the_others_to_the_ticket(): void
    {
        Ports::create(['name' => 'Isabela Port', 'location' => 'Isabela']);

        $places = collect($this->hero()['ports'])->keyBy('name');
        $this->assertEqualsWithDelta(6.703, $places['Isabela Port']['lat'], 0.001);
        $this->assertEqualsWithDelta(121.975, $places['Isabela Port']['lon'], 0.001);
        $this->assertNull($places['North Port']['lat']);

        $this->assertSame([12.595, 121.525], PortTowns::find('Roxas, Oriental Mindoro'));
        $this->assertSame([11.6, 122.715], PortTowns::find('Roxas City'));
        $this->assertNull(PortTowns::find('San Fernando', null, 'Manilatown'));
    }

    public function test_the_hero_is_a_map_a_sea_or_a_photo(): void
    {
        $this->get('/')->assertSee('data-route-map', false)->assertDontSee('data-living-sea', false)->assertSee('Where are you sailing?');

        Setting::put(['hero_style' => 'sea']);
        $this->get('/')->assertSee('data-living-sea', false)->assertDontSee('data-route-map', false);

        Setting::put(['hero_style' => 'photo']);
        $this->get('/')->assertSee(Setting::photo('hero_photo'), false)->assertDontSee('data-route-map', false);
    }

    /** The page must not grow a query with every port, and every port must have its place */
    public function test_the_map_takes_any_number_of_ports(): void
    {
        $towns = array_keys(config('port_towns'));
        $queries = [];
        $made = 0;

        foreach ([4, 40, 120] as $many) {
            while ($made < $many) {
                Ports::create(['name' => 'Pier ' . ++$made, 'location' => $towns[$made % count($towns)]]);
                $made > 1 && $this->sailing(['departure_port' => 'Pier ' . ($made - 1), 'arrival_port' => "Pier $made"]);
            }
            DB::enableQueryLog();
            DB::flushQueryLog();
            $hero = $this->hero();
            $queries[] = count(DB::getQueryLog());

            $this->assertCount($many, array_filter($hero['ports'], fn ($port) => $port['lat'] !== null));
            $this->assertCount($many - 1, $hero['legs']);
        }

        // The first load also carries what is looked up once
        $this->assertSame($queries[1], $queries[2], 'The home page runs more queries when there are more ports');
    }

    public function test_hero_texts_come_from_settings_and_are_escaped(): void
    {
        Setting::put(['hero_style' => 'photo', 'hero_title' => 'Sail <b>north</b>', 'hero_photo_alt' => 'A "quoted" boat']);

        $this->get('/')->assertSee('Sail &lt;b&gt;north&lt;/b&gt;', false)->assertDontSee('<b>north</b>', false)
            ->assertSee('alt="A &quot;quoted&quot; boat"', false);
    }

    public function test_the_navbar_names_the_tasks_and_marks_the_current_page(): void
    {
        $this->get('/vessels')->assertOk()
            ->assertSeeTextInOrder(['Sailing times', 'Our ferries', 'My booking', 'How to book', 'Change my trip', 'Contact us'])
            ->assertSee('id="theme-toggle"', false)->assertDontSee(route('login'), false); // staff type the address

        foreach (['/vessels' => 'accommodation', '/booking/manage' => 'booking.manage.show', '/contact' => 'contact', '/booking/search' => 'booking.search.show'] as $url => $name) {
            $this->assertMatchesRegularExpression(
                '~<a href="' . preg_quote(route($name), '~') . '"[^>]*aria-current="page"~',
                $this->get($url)->getContent(), "$url is not marked in the navbar");
        }
    }

    public function test_sailing_times_leaves_the_navbar_with_the_board(): void
    {
        $this->get('/')->assertSee('id="sailings"', false)->assertSee(url('/') . '#sailings', false);

        Setting::put(['show_sailings' => false]);

        $this->get('/contact')->assertDontSee('Sailing times');
    }
}
