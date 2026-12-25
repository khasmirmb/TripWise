<?php

namespace Tests\Feature;

use App\Livewire\FerriesTable;
use App\Livewire\PortsTable;
use App\Models\City;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\User;
use App\Support\PortTowns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class FleetPagesTest extends TestCase
{
    use RefreshDatabase;

    private const ZAM = 'Zamboanga Port';
    private const ISA = 'Isabela Port';

    protected function setUp(): void
    {
        parent::setUp();

        City::create(['city' => 'Zamboanga City']);
        City::create(['city' => 'Isabela']);
    }

    private function signIn(int $type = 1): void
    {
        $this->actingAs(User::factory()->create(['type' => $type]));
    }

    private function port(string $name = self::ZAM, string $city = 'Zamboanga City'): Ports
    {
        return Ports::create(['name' => $name, 'location' => $city]);
    }

    private function ferry(string $name): Ferries
    {
        $ferry = Ferries::factory()->create(['name' => $name, 'capacity' => 10]);
        Fares::create(['ferry_id' => $ferry->id, 'type' => 'Economy', 'price' => 150, 'seats' => 10]);

        return $ferry;
    }

    private function sailing(Ferries $ferry, string $from = self::ZAM, string $to = self::ISA, array $more = []): Schedules
    {
        return Schedules::factory()->create(['ferry_id' => $ferry->id, 'departure_port' => $from, 'arrival_port' => $to] + $more);
    }

    public function test_only_roles_with_the_fleet_ability_may_use_the_pages(): void
    {
        $port = $this->port();

        foreach (User::ROLES as $type => $role) {
            $this->signIn($type);
            $allowed = in_array($role['key'], ['admin', 'operations'], true);

            foreach (['admin.ferry', 'admin.port'] as $route) {
                $this->get(route($route))->assertStatus($allowed ? 200 : 403);
            }

            if (! $allowed) {
                Livewire::test(FerriesTable::class)->assertForbidden();
                Livewire::test(PortsTable::class)->assertForbidden();
                $this->post(route('admin.port.addport'), ['name' => 'Jolo Port', 'location' => 'Isabela'])->assertForbidden();
                $this->post(route('admin.port.editport'), ['id' => $port->id, 'name' => 'X', 'location' => 'Isabela'])->assertForbidden();
                $this->delete(route('admin.port.delete', $port))->assertForbidden();
            }
        }

        $this->assertSame([self::ZAM], Ports::pluck('name')->all());
    }

    public function test_a_port_is_added(): void
    {
        $this->signIn(5);

        $this->post(route('admin.port.addport'), ['name' => self::ISA, 'location' => 'Isabela'])
            ->assertRedirect(route('admin.port', ['port' => Ports::value('id')]))->assertSessionHas('success');

        $this->assertDatabaseHas('ports', ['name' => self::ISA, 'location' => 'Isabela']);
    }

    public function test_a_port_needs_its_own_name_and_a_city(): void
    {
        $this->signIn();
        $this->port();
        $isabela = $this->port(self::ISA, 'Isabela');

        // The same name is refused in its own city and in another: a schedule only knows the name
        foreach (['Zamboanga City', 'Isabela'] as $city) {
            $this->post(route('admin.port.addport'), ['name' => self::ZAM, 'location' => $city])->assertSessionHasErrors('name');
        }

        $this->post(route('admin.port.addport'), ['name' => 'Atlantis Port', 'location' => '404'])->assertSessionHasErrors('location');
        $this->post(route('admin.port.addport'), [])->assertSessionHasErrors(['name', 'location']);
        $this->post(route('admin.port.editport'), ['id' => $isabela->id, 'name' => self::ZAM, 'location' => 'Isabela'])->assertSessionHasErrors('name');
        $this->post(route('admin.port.editport'), ['id' => 999, 'name' => 'Jolo Port', 'location' => 'Isabela'])->assertSessionHasErrors('id');

        $this->assertSame([self::ZAM, self::ISA], Ports::orderBy('id')->pluck('name')->all());
    }

    public function test_renaming_a_port_renames_it_on_its_schedules_only(): void
    {
        $this->signIn();
        $port = $this->port();
        $ferry = $this->ferry('MV Test');
        $out = $this->sailing($ferry);
        $back = $this->sailing($ferry, self::ISA, self::ZAM);
        $other = $this->sailing($ferry, self::ISA, 'Jolo Port');

        $this->post(route('admin.port.editport'), ['id' => $port->id, 'name' => 'Zamboanga Pier', 'location' => 'Zamboanga City'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.port', ['port' => $port->id]));

        $this->assertSame('Zamboanga Pier', $port->refresh()->name);
        $this->assertSame(['Zamboanga Pier', self::ISA], [$out->refresh()->departure_port, $out->arrival_port]);
        $this->assertSame([self::ISA, 'Zamboanga Pier'], [$back->refresh()->departure_port, $back->arrival_port]);
        $this->assertSame([self::ISA, 'Jolo Port'], [$other->refresh()->departure_port, $other->arrival_port]);
    }

    public function test_a_port_can_keep_its_name_and_move_city(): void
    {
        $this->signIn();
        $port = $this->port();

        $this->post(route('admin.port.editport'), ['id' => $port->id, 'name' => self::ZAM, 'location' => 'Isabela'])->assertSessionHasNoErrors();

        $this->assertSame('Isabela', $port->refresh()->location);
    }

    public function test_a_port_on_any_schedule_cannot_be_deleted(): void
    {
        $this->signIn();
        $from = $this->port();
        $to = $this->port(self::ISA, 'Isabela');
        $unused = $this->port('Jolo Port', 'Isabela');
        $this->sailing($this->ferry('MV Test'), more: ['departure_date' => '2024-01-01', 'arrival_date' => '2024-01-01', 'schedule_status' => 'Completed']);

        foreach ([$from, $to] as $port) {
            $this->delete(route('admin.port.delete', $port))->assertSessionHas('error');
            $this->assertModelExists($port);
        }

        $this->delete(route('admin.port.delete', $unused))->assertSessionHas('success');
        $this->assertModelMissing($unused);
    }

    public function test_the_ports_page_shows_routes_and_the_next_departure(): void
    {
        $this->signIn();
        $this->port();
        $this->port(self::ISA, 'Isabela');
        $ferry = $this->ferry('MV Test');
        $day = now('Asia/Manila')->addDays(3)->toDateString();
        $this->sailing($ferry, more: ['departure_date' => $day, 'arrival_date' => $day, 'departure_time' => '09:15', 'arrival_time' => '10:45']);
        // Sooner, but canceled: not the next departure
        $this->sailing($ferry, more: ['departure_date' => now('Asia/Manila')->addDay()->toDateString(), 'departure_time' => '05:05', 'schedule_status' => 'Canceled']);

        Livewire::test(PortsTable::class)->call('show', Ports::firstWhere('name', self::ZAM)->id)
            ->assertSee('9:15 AM')->assertSee('To Isabela on MV Test')->assertSee('1 h 30 min')
            ->assertDontSee('5:05 AM');
    }

    /** Posts the form of an existing port, with only what matters to the test filled in. */
    private function save(Ports $port, array $more)
    {
        return $this->from(route('admin.port', ['edit' => $port->id]))
            ->post(route('admin.port.editport'), ['id' => $port->id, 'name' => $port->name, 'location' => $port->location] + $more);
    }

    /** A one-pixel PNG: fake()->image() needs the GD extension, which this PC does not have. */
    private function picture(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'port');
        File::put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        return new UploadedFile($path, 'port.png', 'image/png', null, true);
    }

    private function route(int $hours, int $minutes = 0, array $more = ['open' => 1]): array
    {
        return ['hours' => $hours, 'minutes' => $minutes] + $more;
    }

    public function test_a_port_keeps_its_details_and_can_bring_its_own_city_and_routes(): void
    {
        $this->signIn();
        $isabela = $this->port(self::ISA, 'Isabela');
        $jolo = $this->port('Jolo Port', 'Isabela');

        $this->post(route('admin.port.addport'), [
            'name' => 'Bongao Port', 'location' => 'Bongao', 'address' => 'Pier road', 'phone' => '(068) 268 0000', 'opening_hours' => '5 AM to 9 PM',
            'checkin_minutes' => 90, 'notes' => 'Gate 2', 'map_url' => 'https://maps.example.com/bongao', 'is_active' => 1,
            'routes' => [$isabela->id => $this->route(1, 30, ['open' => 1, 'both' => 1]), $jolo->id => $this->route(4, 0, [])],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertDatabaseHas('cities', ['city' => 'Bongao']);
        $this->assertDatabaseHas('ports', ['name' => 'Bongao Port', 'location' => 'Bongao', 'checkin_minutes' => 90, 'map_url' => 'https://maps.example.com/bongao', 'is_active' => 1]);

        // The route to Jolo is switched off, and only the one to Isabela was saved both ways
        $this->assertSame([self::ISA => 90], Ports::firstWhere('name', 'Bongao Port')->destinations());
        $this->assertSame(['Bongao Port' => 90], $isabela->destinations());
        $this->assertDatabaseCount('port_routes', 3);

        Livewire::test(PortsTable::class)->assertSee('90 minutes before')->assertSee('Gate 2')->assertSee('Switched off, no new sailings');
    }

    public function test_port_details_are_checked(): void
    {
        $this->signIn();
        $port = $this->port();

        foreach (['map_url' => 'javascript:alert(1)', 'checkin_minutes' => -5, 'phone' => 'call me', 'photo' => 'not a file', 'notes' => str_repeat('x', 1001)] as $field => $value) {
            $this->save($port, [$field => $value])->assertSessionHasErrors($field);
        }

        // A place on the map is both numbers, in or around the Philippines, or none at all
        $this->save($port, ['latitude' => 6.9])->assertSessionHasErrors('longitude');
        $this->save($port, ['latitude' => 35.6, 'longitude' => 139.7])->assertSessionHasErrors(['latitude', 'longitude']);
        $this->save($port, ['latitude' => '6.902', 'longitude' => '122.075'])->assertSessionHasNoErrors();
        $this->assertSame([6.902, 122.075], [$port->refresh()->latitude, $port->longitude]);
        $this->save($port, ['latitude' => '', 'longitude' => ''])->assertSessionHasNoErrors();
        $this->assertNull($port->refresh()->latitude);

        $this->save($port, ['photo' => UploadedFile::fake()->create('page.php', 10, 'application/x-php')])->assertSessionHasErrors('photo');
        $this->assertNull($port->refresh()->photo);
    }

    public function test_a_new_photo_replaces_the_old_one_on_disk(): void
    {
        $this->signIn();
        $port = $this->port();
        $files = [];

        try {
            foreach ([1, 2] as $n) {
                $this->save($port, ['photo' => $this->picture()])->assertSessionHasNoErrors();
                $files[] = public_path('ports/' . $port->refresh()->photo);
            }

            $this->assertFileDoesNotExist($files[0]);
            $this->assertFileExists($files[1]);

            $this->delete(route('admin.port.delete', $port))->assertSessionHas('success');
            $this->assertFileDoesNotExist($files[1]);
        } finally {
            File::delete($files);
        }
    }

    public function test_a_route_needs_another_port_and_a_crossing_time(): void
    {
        $this->signIn();
        $port = $this->port();
        $isabela = $this->port(self::ISA, 'Isabela');

        $this->save($port, ['routes' => [$port->id => $this->route(1)]])->assertSessionHasErrors("routes.{$port->id}");
        $this->save($port, ['routes' => [999 => $this->route(1)]])->assertSessionHasErrors('routes.999');
        $this->save($port, ['routes' => [$isabela->id => $this->route(0)]])->assertSessionHasErrors("routes.{$isabela->id}");
        $this->save($port, ['routes' => [$isabela->id => $this->route(1, 75)]])->assertSessionHasErrors("routes.{$isabela->id}.minutes");
        $this->assertDatabaseCount('port_routes', 0);

        // Saving the same route twice updates it: there is one per direction
        $this->save($port, ['routes' => [$isabela->id => $this->route(1)]])->assertSessionHasNoErrors();
        $this->save($port, ['routes' => [$isabela->id => $this->route(2)]])->assertSessionHasNoErrors();
        $this->assertSame([self::ISA => 120], $port->destinations());
        $this->assertDatabaseCount('port_routes', 1);
    }

    public function test_a_route_with_sailings_coming_up_is_switched_off_not_removed(): void
    {
        $this->signIn();
        $port = $this->port();
        $isabela = $this->port(self::ISA, 'Isabela');
        $port->routes()->attach($isabela, ['crossing_minutes' => 90]);
        $day = now('Asia/Manila')->addDays(2)->toDateString();
        $sailing = $this->sailing($this->ferry('MV Test'), more: ['departure_date' => $day, 'arrival_date' => $day]);

        $this->save($port, ['name' => 'Renamed', 'routes' => ''])->assertSessionHasErrors('routes');
        $this->assertSame([self::ZAM, [self::ISA => 90]], [$port->refresh()->name, $port->destinations()]);

        $this->save($port, ['routes' => [$isabela->id => $this->route(1, 30, [])]])->assertSessionHasNoErrors();
        $this->assertSame([], $port->destinations());
        $this->assertModelExists($sailing);

        $sailing->update(['schedule_status' => 'Canceled']);
        $this->save($port, ['routes' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('port_routes', 0);
    }

    public function test_a_closed_port_offers_no_new_sailings_in_or_out(): void
    {
        $this->signIn();
        $port = $this->port();
        $isabela = $this->port(self::ISA, 'Isabela');
        $port->routes()->attach($isabela, ['crossing_minutes' => 90]);
        $isabela->routes()->attach($port, ['crossing_minutes' => 90]);

        $this->save($isabela, ['is_active' => 0])->assertSessionHasNoErrors();

        $this->assertSame([self::ZAM => []], Ports::network());
        $this->assertSame([], $isabela->destinations());
        Livewire::test(PortsTable::class)->assertSee('Closed. It takes no new sailings.');
    }

    public function test_a_port_with_routes_cannot_be_deleted(): void
    {
        $this->signIn();
        $port = $this->port();
        $isabela = $this->port(self::ISA, 'Isabela');
        $port->routes()->attach($isabela, ['crossing_minutes' => 90]);

        $this->delete(route('admin.port.delete', $port))->assertSessionHas('error');
        $this->delete(route('admin.port.delete', $isabela))->assertSessionHas('error', fn ($text) => str_contains($text, 'from ' . self::ZAM));
        $this->assertDatabaseCount('ports', 2);
    }

    public function test_the_pages_work_before_the_migration_and_it_makes_routes_of_the_sailings(): void
    {
        $this->signIn();
        $port = $this->port();
        $this->port(self::ISA, 'Isabela');
        $ferry = $this->ferry('MV Test');
        $this->sailing($ferry, more: ['departure_time' => '08:00', 'arrival_time' => '09:30']);
        $this->sailing($ferry, self::ISA, self::ZAM, ['departure_time' => '23:00', 'arrival_time' => '01:00']);
        $this->sailing($ferry, self::ISA, 'Gone Port');

        $migration = require database_path('migrations/2026_12_26_000300_add_port_details_and_routes.php');
        $positions = require database_path('migrations/2026_12_26_000600_add_port_positions.php');
        $positions->down();
        Ports::$positions = false;

        // With only the first of the two run, the form has routes but no map, and ignores a posted place
        Livewire::test(PortsTable::class)->call('open', $port->id)->assertSee('Routes from here')->assertDontSee('Place on the map');
        $this->save($port, ['latitude' => '6.902', 'longitude' => '122.075'])->assertSessionHasNoErrors();

        $migration->down();
        Ports::$ready = false;

        Livewire::test(PortsTable::class)->call('show', $port->id)->assertSee(self::ZAM)->call('open', $port->id)->assertSee('php artisan migrate')->assertDontSee('Routes from here');
        $this->save($port, ['address' => 'Pier road', 'routes' => [999 => $this->route(1)], 'photo' => $this->picture()])->assertSessionHasNoErrors();
        $this->assertSame([self::ISA => null], $port->destinations());

        $migration->up();
        $positions->up();
        $this->assertSame([self::ISA => [self::ZAM => 120], self::ZAM => [self::ISA => 90]], Ports::network());
        $this->assertSame(PortTowns::find('Zamboanga City'), [$port->refresh()->latitude, $port->longitude]);
    }

    public function test_the_open_port_and_vessel_stay_open_on_another_page_of_the_list(): void
    {
        $this->signIn();

        foreach (range(10, 34) as $n) {
            $port = $this->port("Port $n");
            $ferry = $this->ferry("MV Number $n");
        }

        // The last ones are on page 2 of 20 a page, yet open while page 1 is shown
        Livewire::withQueryParams(['port' => $port->id])->test(PortsTable::class)
            ->assertViewHas('place', fn ($place) => $place->is($port))->assertViewHas('ports', fn ($ports) => $ports->count() === 20)
            ->call('gotoPage', 2)->call('show', $port->id - 1)
            ->assertViewHas('ports', fn ($ports) => $ports->currentPage() === 2);

        Livewire::withQueryParams(['vessel' => $ferry->id])->test(FerriesTable::class)
            ->assertViewHas('ferry', fn ($open) => $open->is($ferry))->assertViewHas('ferries', fn ($ferries) => $ferries->count() === 20);
    }

    public function test_the_form_opens_for_the_chosen_port_and_after_a_rejected_form(): void
    {
        $this->signIn();
        $port = $this->port();

        Livewire::test(PortsTable::class)
            ->assertDontSee('port-form')
            ->call('open', $port->id)->assertSee('Edit ' . self::ZAM)
            ->call('open')->assertSee('Add a port');

        $this->from(route('admin.port'))->followingRedirects()
            ->post(route('admin.port.editport'), ['id' => $port->id, 'name' => 'Pier 9', 'location' => ''])
            ->assertSee('Edit ' . self::ZAM)->assertSee('value="Pier 9"', false)->assertSee('Choose the city or town the port is in');

        // A port that is gone, or an address someone made up, shows the list
        $this->get(route('admin.port', ['edit' => 999]))->assertOk()->assertSee('Add port');
        $this->get(route('admin.port', ['edit' => 'abc']))->assertOk();
    }

    public function test_the_ferry_page_shows_the_chosen_vessel_and_its_real_occupancy(): void
    {
        $this->signIn();
        $first = $this->ferry('MV Alpha');
        $second = $this->ferry('MV Beta');
        $sailing = $this->sailing($second, more: ['schedule_number' => 'S-777001']);

        foreach (range(1, 10) as $n) {
            Seat::create(['ferry_id' => $second->id, 'schedule_id' => $sailing->id, 'seat_number' => "E$n", 'class' => 'Economy', 'seat_status' => $n < 4 ? 'booked' : 'available']);
        }

        Livewire::test(FerriesTable::class)
            ->assertViewHas('ferry', fn ($ferry) => $ferry->is($first))
            ->assertSee('MV Alpha is not on the timetable.')->assertDontSee('S-777001')
            ->call('show', $second->id)
            ->assertSee('S-777001')->assertSee('3 of 10')
            ->call('show', 9999)
            ->assertViewHas('ferry', fn ($ferry) => $ferry->is($first));

        $this->get(route('admin.ferry', ['vessel' => 'abc']))->assertOk();
    }

    public function test_the_ferry_cards_say_what_the_timetable_says_for_today(): void
    {
        $this->signIn();
        $this->travelTo(now('Asia/Manila')->setTime(12, 0));
        $today = now('Asia/Manila')->toDateString();
        $dates = ['departure_date' => $today, 'arrival_date' => $today];

        $atSea = $this->ferry('MV Alpha');
        $this->sailing($atSea, more: $dates + ['departure_time' => '08:00', 'arrival_time' => '10:00']);
        $this->sailing($atSea, more: $dates + ['departure_time' => '11:00', 'arrival_time' => '13:30']);
        $this->sailing($this->ferry('MV Beta'), more: $dates + ['departure_time' => '15:00', 'arrival_time' => '17:00']);

        Livewire::test(FerriesTable::class)
            ->assertSee('At sea, due in Isabela at 1:30 PM')
            ->assertSee('Leaves Zamboanga today at 3:00 PM');
    }

    public function test_the_pages_do_not_query_per_row(): void
    {
        $this->signIn();

        $count = function (string $component): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test($component);
            DB::disableQueryLog();

            // The site-wide view composer reads the social links for every view, whatever the page: not counted here
            return collect(DB::getQueryLog())->reject(fn ($query) => str_contains($query['query'], 'from "socials"'))->count();
        };

        $add = function (int $n) {
            $this->port("Port $n A", 'Isabela');
            $this->port("Port $n B", 'Isabela');
            $this->sailing($this->ferry("MV Number $n"), "Port $n A", "Port $n B");
            $this->sailing(Ferries::where('name', 'MV Number 1')->first(), "Port $n A", "Port $n B");
        };

        $add(1);
        // The first run also asks once whether the optional tables exist
        [$count(FerriesTable::class), $count(PortsTable::class)];
        $before = [$count(FerriesTable::class), $count(PortsTable::class)];

        $add(2);
        $add(3);

        $this->assertSame($before, [$count(FerriesTable::class), $count(PortsTable::class)]);
    }
}
