<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Ports;
use App\Models\User;
use App\Support\PortTowns;
use Database\Seeders\City as Cities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhilippineTownsTest extends TestCase
{
    use RefreshDatabase;

    private function add(string $name, string $location)
    {
        return $this->actingAs(User::factory()->create(['type' => 1]))->post(route('admin.port.addport'), compact('name', 'location'));
    }

    /** The ports as the map of the home page gets them, by name. */
    private function map()
    {
        auth()->logout(); // staff are sent on to the back office

        preg_match('~id="hero-data">(.*?)</script>~s', $this->withoutVite()->get('/')->assertOk()->getContent(), $found);

        return collect(json_decode($found[1], true)['ports'])->mapWithKeys(fn ($port) => [$port['name'] => [$port['lat'], $port['lon']]]);
    }

    public function test_every_city_is_there_with_a_place_of_its_own_in_the_philippines(): void
    {
        $towns = array_filter(config('port_towns'), fn ($town) => isset($town[2]));

        $this->assertCount(149, array_filter($towns, fn ($town) => $town[3]));
        $this->assertCount(count($towns), array_unique(array_map(fn ($town) => "$town[0],$town[1]", $towns)));

        foreach (config('port_towns') as $name => [$latitude, $longitude]) {
            $this->assertTrue($latitude > 4.5 && $latitude < 21 && $longitude > 116.9 && $longitude < 126.6, $name);
        }
    }

    public function test_the_list_offers_each_city_once_and_keeps_the_saved_ones(): void
    {
        $this->seed(Cities::class);
        $options = collect(PortTowns::options());

        $this->assertSame(City::count(), $options->keys()->intersect(City::pluck('city'))->count());
        $this->assertCount($options->count(), $options->map(fn ($option) => $option['label'] . '|' . ($option['hint'] ?? ''))->unique());
        $this->assertEmpty($options->reject(fn ($option) => isset($option['hint'])), 'Every seeded city is known');
        $this->assertSame(['label' => 'Isabela City', 'hint' => 'Basilan'], $options['Isabela']);
        $this->assertSame(['label' => 'Jolo', 'hint' => 'Sulu'], $options['Jolo Sulu']);
        $this->assertArrayNotHasKey('Jolo', $options);

        // All of them can be put on the map
        $this->assertEmpty($options->keys()->filter(fn ($city) => PortTowns::find($city) === null));
        $this->assertSame([10.208, 123.760], PortTowns::find('Naga Cebu'));
        $this->assertNull(PortTowns::find('Naga'));
    }

    public function test_a_port_in_a_new_town_adds_its_city_once_and_shows_on_the_map(): void
    {
        City::create(['city' => 'Zamboanga City']);

        $this->add('Mapun Port', 'Mapun')->assertSessionHasNoErrors();
        $this->add('Mapun Pier 2', 'mapun')->assertSessionHasNoErrors();
        $this->add('Zamboanga Port', 'Zamboanga')->assertSessionHasNoErrors();
        $this->add('Tabawan Port', 'Tabawan')->assertSessionHasNoErrors();

        $this->assertSame(['Zamboanga City', 'Mapun', 'Tabawan'], City::orderBy('id')->pluck('city')->all());
        $this->assertSame(['Mapun', 'Mapun', 'Zamboanga City', 'Tabawan'], Ports::orderBy('id')->pluck('location')->all());

        $map = $this->map();
        $this->assertSame([6.98, 118.51], $map['Mapun Port']);
        $this->assertSame([6.902, 122.075], $map['Zamboanga Port']);
        $this->assertSame([null, null], $map['Tabawan Port']); // nobody knows where it is until it is put on the map

        $this->add('Bad Port', '<b>Town</b>')->assertSessionHasErrors('location');
        $this->add('Bad Port', '')->assertSessionHasErrors('location');
        $this->assertDatabaseCount('cities', 3);
    }
}
