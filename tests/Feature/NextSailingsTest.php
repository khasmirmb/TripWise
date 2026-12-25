<?php

namespace Tests\Feature;

use App\Livewire\NextSailings;
use App\Models\Fares;
use App\Models\Schedules;
use App\Models\Seat;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NextSailingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // the asset manifest is missing while a build is running
    }

    public function test_board_lists_only_sailings_that_have_not_left(): void
    {
        $now = Carbon::now('Asia/Manila');

        Schedules::factory()->create(['departure_date' => $now->copy()->subDay()->toDateString(), 'arrival_port' => 'Departed Port']);
        Schedules::factory()->create(['departure_date' => $now->copy()->addDay()->toDateString(), 'arrival_port' => 'Tomorrow Port']);

        Livewire::test(NextSailings::class)
            ->assertSee('Tomorrow')
            ->assertDontSee('Departed');
    }

    public function test_home_page_renders_with_the_live_board(): void
    {
        Schedules::factory()->create(['departure_date' => Carbon::now('Asia/Manila')->addDay()->toDateString()]);

        $this->get('/')->assertOk()->assertSeeLivewire(NextSailings::class);
    }

    public function test_status_and_countdown_come_from_the_timetable(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 05:00', 'Asia/Manila'));

        $at = fn (string $date, string $time) => ['departure_date' => $date, 'arrival_date' => $date, 'departure_time' => $time, 'arrival_time' => '23:00'];

        $soon = Schedules::factory()->create($at('2026-12-25', '05:30'));
        Schedules::factory()->create($at('2026-12-25', '09:10'));
        Schedules::factory()->create($at('2026-12-26', '08:00'));
        Schedules::factory()->create($at('2026-12-28', '08:00'));

        Livewire::test(NextSailings::class)
            ->assertSeeInOrder([$soon->stage(), 'in 30 min', 'Leaves today', 'in 4 h 10 min', 'Leaves tomorrow', 'in 1 d 3 h', 'Leaves Mon, Dec 28'])
            ->assertSee('17 h 30 min, arrives 11:00 PM');
    }

    public function test_seats_left_subtract_booked_seats_per_class(): void
    {
        $sailing = Schedules::factory()->create(['departure_date' => Carbon::now('Asia/Manila')->addDay()->toDateString()]);
        Fares::create(['ferry_id' => $sailing->ferry_id, 'type' => 'Economy', 'price' => 200, 'seats' => 40]);
        Fares::create(['ferry_id' => $sailing->ferry_id, 'type' => 'Aircon', 'price' => 280, 'seats' => 24]);

        foreach (['Economy' => 40, 'Aircon' => 24] as $class => $count) {
            for ($i = 1; $i <= $count; $i++) {
                Seat::create(['ferry_id' => $sailing->ferry_id, 'schedule_id' => $sailing->id, 'seat_number' => "$class $i", 'class' => $class, 'seat_status' => $class === 'Economy' && $i <= 3 ? 'booked' : 'available']);
            }
        }

        Livewire::test(NextSailings::class)
            ->assertSee('37 of 40 seats left')
            ->assertSee('24 of 24 seats left')
            ->assertSee('61 seats left')
            ->assertSee('₱ 200.00');
    }

    public function test_vessels_page_reads_routes_and_crossing_time_from_the_timetable(): void
    {
        // Leaves in the evening and arrives after midnight: still an 8 hour crossing
        $sailing = Schedules::factory()->create([
            'departure_date' => Carbon::now('Asia/Manila')->addDay()->toDateString(),
            'departure_port' => 'Jolo Port', 'arrival_port' => 'Zamboanga Port',
            'departure_time' => '18:00', 'arrival_time' => '02:00',
        ]);
        Fares::create(['ferry_id' => $sailing->ferry_id, 'type' => 'Aircon', 'price' => 1300, 'seats' => 32]);

        $this->get(route('accommodation'))->assertOk()
            ->assertSeeInOrder(['6:00 PM', 'Jolo', '2:00 AM', 'Zamboanga', '8 h'])
            ->assertSee('32 seats')
            ->assertSee('Main deck'); // a one-class vessel has a single deck
    }

    public function test_origin_filter_ignores_ports_nothing_sails_from(): void
    {
        $date = Carbon::now('Asia/Manila')->addDay()->toDateString();

        Schedules::factory()->create(['departure_date' => $date, 'departure_port' => 'Alpha Port', 'arrival_port' => 'Xray Port']);
        Schedules::factory()->create(['departure_date' => $date, 'departure_port' => 'Bravo Port', 'arrival_port' => 'Yankee Port']);

        Livewire::test(NextSailings::class)
            ->set('from', 'Bravo Port')->assertSee('Yankee')->assertDontSee('Xray')
            ->set('from', "nowhere' or 1=1")->assertSee('Yankee')->assertSee('Xray');
    }
}
