<?php

namespace Tests\Feature;

use App\Livewire\SeatPicker;
use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class FerryDeckTest extends TestCase
{
    use RefreshDatabase;

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Uploads land in a throwaway folder, never in the real public/ferries
        $this->public = sys_get_temp_dir() . '/tripwise-' . uniqid();
        File::ensureDirectoryExists($this->public . '/ferries');
        File::ensureDirectoryExists($this->public . '/logo');
        File::put($this->public . '/logo/tripwise.png', ''); // the page header asks for its age
        $this->app->usePublicPath($this->public);

        foreach (['Economy', 'Aircon', 'Tourist'] as $type) {
            Accommodation::create(['acc_type' => $type]);
        }

        $this->actingAs(User::factory()->create(['type' => 1]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->public);
        parent::tearDown();
    }

    /** A one-pixel PNG: UploadedFile::fake()->image() needs the GD extension, which this PC does not have. */
    private function picture(string $name): UploadedFile
    {
        // A plain file: a fake one stays open, and Windows keeps a deleted file listed until it is closed
        File::put($path = "{$this->public}/" . uniqid('upload'), base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function fare(array $with = []): array
    {
        return $with + ['type' => 'Economy', 'price' => 200];
    }

    /** Two decks: Economy with an Aircon room of 3 seats at the stern, then Economy only. 10 Economy, 3 Aircon. */
    private function mixed(): array
    {
        return ['classes' => ['Economy', 'Aircon'], 'decks' => [
            ['name' => 'Upper deck', 'rows' => ['aa_aa', 'aaXa_', 'bb___', 'b_T__'], 'rooms' => [['name' => 'Aircon room', 'class' => 'Aircon', 'top' => 2, 'left' => 0, 'bottom' => 3, 'right' => 1]]],
            ['name' => 'Main deck', 'rows' => ['aaa'], 'rooms' => []],
        ]];
    }

    private function one(array $rows, string $class = 'Economy'): string
    {
        return json_encode(['classes' => [$class], 'decks' => [['name' => 'Main deck', 'rows' => $rows, 'rooms' => []]]]);
    }

    private function add(array $fares, array $with = [])
    {
        return $this->from('/admin/ferries/add')->post('/admin/ferries/add/process', $with + ['name' => 'MV Test', 'fares' => $fares, 'drawing' => $this->one(['aa_aa', 'aa_a_'])]);
    }

    private function edit(Ferries $ferry, array $with)
    {
        return $this->from("/admin/ferries/edit/{$ferry->id}")->post("/admin/ferries/edit/process/{$ferry->id}", $with + ['name' => $ferry->name]);
    }

    /** The drawn ferry of mixed(). */
    private function ferry(): Ferries
    {
        $ferry = Ferries::factory()->create(['capacity' => 13, 'decks' => $this->mixed()]);
        Fares::create(['ferry_id' => $ferry->id, 'type' => 'Economy', 'price' => 200, 'seats' => 10, 'fare_image1' => 'economy.jpg']);
        Fares::create(['ferry_id' => $ferry->id, 'type' => 'Aircon', 'price' => 300, 'seats' => 3]);

        return $ferry;
    }

    private function booked(Schedules $sailing, string $class): Booking
    {
        $booking = Booking::create([
            'schedule_id' => $sailing->id, 'trip_type' => 'One Way', 'status' => 'Paid', 'reference_number' => 'TW-DECK-1',
            'contact_person_id' => ContactPerson::create(['name' => 'Juan Cruz', 'email' => 'juan@example.com', 'phone' => '09561234567', 'address' => 'Zamboanga City'])->id,
            'payment_id' => Payment::create(['depart_total' => 300, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_amount' => 300, 'payment_method' => 'Otc', 'payment_status' => 'Paid'])->id,
        ]);
        Passenger::create(['booking_id' => $booking->id, 'first_name' => 'Ana', 'last_name' => 'Cruz', 'birthdate' => '1990-01-01', 'gender' => 'Female', 'accommodation' => $class, 'discount_type' => 'Regular']);

        return $booking;
    }

    private function sail(Ferries $ferry, string $class, array $with = []): Schedules
    {
        $sailing = Schedules::factory()->create($with + ['ferry_id' => $ferry->id, 'schedule_status' => 'In Progress']);
        Seat::create(['ferry_id' => $ferry->id, 'schedule_id' => $sailing->id, 'seat_number' => $class[0] . '1', 'class' => $class, 'seat_status' => 'available']);

        return $sailing;
    }

    public function test_a_mixed_drawing_round_trips_and_sets_seats_and_capacity(): void
    {
        $this->add([$this->fare(['photo1' => $this->picture('deck.jpg'), 'seats' => 999]), $this->fare(['type' => 'Aircon'])], ['capacity' => 999, 'vehicle_capacity' => 6, 'drawing' => json_encode($this->mixed() + ['extra' => 1])])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.ferry'));

        $ferry = Ferries::with('fares')->where('name', 'MV Test')->sole();
        $this->assertSame([13, 6], [(int) $ferry->capacity, (int) $ferry->vehicle_capacity]);
        $this->assertEquals(['Economy' => 10, 'Aircon' => 3], $ferry->fares->pluck('seats', 'type')->all());
        $this->assertSame($this->mixed(), $ferry->decks);
        $this->assertFileExists($this->public . '/ferries/' . $ferry->fares->firstWhere('type', 'Economy')->fare_image1);

        // The form opens with it, and saving that again changes nothing
        $this->get("/admin/ferries/edit/{$ferry->id}")->assertOk()->assertSee('Aircon room')->assertSee('aaXa_', false);
        $this->edit($ferry, ['drawing' => json_encode($ferry->drawing())])->assertSessionHasNoErrors();
        $this->assertSame($this->mixed(), $ferry->refresh()->decks);
    }

    public static function badDrawings(): array
    {
        $deck = fn (array $with) => fn (array $d) => array_replace_recursive($d, ['decks' => [0 => $with]]);
        $rows = fn (array $rows) => function (array $d) use ($rows) { $d['decks'][1]['rows'] = $rows; return $d; };
        $room = fn (array $with) => $deck(['rooms' => [0 => $with]]);

        return [
            'not a drawing' => [fn () => 'x'],
            'no decks' => [fn ($d) => ['decks' => []] + $d],
            'too many decks' => [fn ($d) => ['decks' => array_fill(0, 7, $d['decks'][0])] + $d],
            'deck is a text' => [fn ($d) => ['decks' => ['aaa']] + $d],
            'no rows' => [$rows([])],
            'not a list' => [$rows(['x' => 'aaa'])],
            'uneven rows' => [$rows(['aaa', 'aa'])],
            'too wide' => [$rows([str_repeat('a', 11)])],
            'too long' => [$rows(array_fill(0, 41, 'a'))],
            'nested' => [$rows([['a']])],
            'unknown cell' => [$rows(['a?a'])],
            'letter of no class' => [$rows(['aca'])],
            'class without a fare' => [fn ($d) => ['classes' => ['Economy', 'Aircon', 'Tourist']] + $d],
            'a class twice' => [fn ($d) => ['classes' => ['Economy', 'Economy']] + $d],
            'a fare without seats' => [function ($d) { $d['decks'] = [$d['decks'][1]]; return $d; }],
            'deck without a name' => [$deck(['name' => ' '])],
            'room is a text' => [function ($d) { $d['decks'][0]['rooms'] = ['x']; return $d; }],
            'room without a name' => [$room(['name' => ''])],
            'room outside the deck' => [$room(['bottom' => 4])],
            'room upside down' => [$room(['top' => 3, 'bottom' => 2])],
            'room with a text for a wall' => [$room(['top' => '2'])],
            'room of another class than its seats' => [$room(['class' => 'Economy'])],
            'room of an unknown class' => [$room(['class' => 'Suite'])],
            'rooms that overlap' => [function ($d) { $d['decks'][0]['rooms'][] = ['name' => 'Second'] + $d['decks'][0]['rooms'][0]; return $d; }],
        ];
    }

    /** @dataProvider badDrawings */
    public function test_a_bad_drawing_saves_nothing(\Closure $break): void
    {
        $this->add([$this->fare(['photo1' => $this->picture('deck.jpg')]), $this->fare(['type' => 'Aircon'])], ['drawing' => json_encode($break($this->mixed()))])->assertSessionHasErrors('drawing');

        $this->assertSame(0, Ferries::count());
        $this->assertSame([], File::files($this->public . '/ferries'));
    }

    public function test_the_biggest_deck_fits(): void
    {
        $this->add([$this->fare()], ['drawing' => $this->one(array_fill(0, 40, str_repeat('a', 10)))])->assertSessionHasNoErrors();
        $this->assertSame(400, (int) Ferries::sole()->capacity);
    }

    public function test_classes_come_from_the_accommodations_table_once_each(): void
    {
        $this->add([$this->fare(), $this->fare(['type' => 'economy'])])->assertSessionHasErrors('fares.0.type');
        $this->add([$this->fare(['type' => 'Suite', 'photo1' => $this->picture('deck.jpg')])])->assertSessionHasErrors('fares.0.type');
        $this->add([])->assertSessionHasErrors('fares');
        $this->add([$this->fare()], ['drawing' => null])->assertSessionHasErrors('drawing');

        // Everything rolled back, the upload included
        $this->assertSame(0, Ferries::count());
        $this->assertSame([], File::files($this->public . '/ferries'));

        $ferry = $this->ferry();
        $this->edit($ferry, ['fares' => [$this->fare()]])->assertSessionHasErrors('fares.0.type');
        $this->assertSame(2, $ferry->fares()->count());
    }

    public function test_only_real_pictures_are_stored(): void
    {
        $this->add([$this->fare(['photo2' => UploadedFile::fake()->create('shell.php', 4, 'application/x-php')])])->assertSessionHasErrors('fares.0.photo2');
        $this->assertSame([], File::files($this->public . '/ferries'));
    }

    public function test_classes_are_added_changed_and_removed_in_one_save(): void
    {
        $ferry = $this->ferry();
        [$economy, $aircon] = $ferry->fares()->orderBy('id')->get()->all();
        File::put($this->public . '/ferries/economy.jpg', 'old');

        // Nothing drawn: a price, a photo and one class less. The rest of the drawing stays.
        $this->edit($ferry, [
            'name' => 'MV Renamed',
            'fares' => [3 => ['id' => $economy->id, 'type' => 'Business', 'price' => 250, 'photo1' => $this->picture('new.png')]],
            'remove' => [$aircon->id],
        ])->assertSessionHasNoErrors();

        $ferry->refresh();
        $economy->refresh();
        $this->assertSame(['MV Renamed', 10], [$ferry->name, (int) $ferry->capacity]);
        $this->assertSame(['Economy', 250.0, 10], [$economy->type, (float) $economy->price, (int) $economy->seats]);
        $this->assertSame([['Economy'], ['aa_aa', 'aaXa_', '_____', '__T__'], []], [$ferry->decks['classes'], $ferry->decks['decks'][0]['rows'], $ferry->decks['decks'][0]['rooms']]);
        $this->assertFileDoesNotExist($this->public . '/ferries/economy.jpg');
        $this->assertFileExists($this->public . '/ferries/' . $economy->fare_image1);

        // A new class needs seats on the drawing
        $this->edit($ferry, ['fares' => [$this->fare(['type' => 'Tourist'])]])->assertSessionHasErrors('drawing');
        $this->edit($ferry, ['fares' => [$this->fare(['type' => 'Tourist'])], 'drawing' => json_encode(['classes' => ['Tourist', 'Economy'], 'decks' => [['name' => 'Main deck', 'rows' => ['aabbb'], 'rooms' => []]]])])->assertSessionHasNoErrors();
        $this->assertEquals(['Economy' => 3, 'Tourist' => 2], $ferry->fares()->pluck('seats', 'type')->all());
    }

    public function test_a_fare_of_another_ferry_cannot_be_changed(): void
    {
        $other = $this->ferry()->fares()->first();
        $ferry = $this->ferry();

        $this->edit($ferry, ['fares' => [['id' => $other->id, 'type' => 'Economy', 'price' => 1]]])->assertSessionHasErrors('fares.0.id');
        $this->edit($ferry, ['remove' => [$other->id]])->assertSessionHasErrors('remove.0');
        $this->assertSame(200.0, (float) $other->refresh()->price);
    }

    public function test_drawing_leaves_sailings_on_the_timetable_alone(): void
    {
        $ferry = $this->ferry();
        $sailing = $this->sail($ferry, 'Economy');
        $drawing = $this->mixed();
        $drawing['decks'][1]['rows'] = ['aaaa_aaaa'];

        $this->edit($ferry, ['drawing' => json_encode($drawing)])->assertSessionHasNoErrors();

        $this->assertSame(18, (int) $ferry->refresh()->capacity);
        $this->assertSame(1, $sailing->seats()->count());

        // Its seats no longer match the drawing, so that sailing keeps the plain plan
        $plan = $ferry->deckPlan(collect(['Economy' => [['id' => 1, 'number' => 'E1', 'state' => 'available']]]));
        $this->assertSame([['Economy']], $plan->pluck('classes')->all());
        $this->assertArrayNotHasKey('layout', $plan[0]);
    }

    public function test_seats_are_numbered_per_class_from_the_top_deck_down(): void
    {
        $ferry = $this->ferry();
        $numbers = fn ($deck) => implode(' ', array_column($deck['seats'], 'number'));

        [$upper, $main] = $ferry->deckPlan()->all();
        $this->assertSame('E1 E2 E3 E4 E5 E6 E7 A1 A2 A3', $numbers($upper));
        $this->assertSame('E8 E9 E10', $numbers($main));
        $this->assertSame(['Economy', 'Aircon'], $upper['classes']);

        // A sailing's own seats take the same places
        $seats = fn ($class, $count) => array_map(fn ($n) => ['id' => $class . $n, 'number' => $class[0] . $n, 'state' => 'available'], range(1, $count));
        $plan = $ferry->deckPlan(collect(['Aircon' => $seats('Aircon', 3), 'Economy' => $seats('Economy', 10)]));
        $this->assertSame('E1 E2 E3 E4 E5 E6 E7 A1 A2 A3', $numbers($plan[0]));
        $this->assertSame(['Aircon', 'Aircon3', 1], [$plan[0]['seats'][9]['class'], $plan[0]['seats'][9]['id'], $plan[0]['seats'][9]['tint']]);

        // Nothing drawn: one deck per class, dearest on top, as before
        $ferry->fill(['decks' => null, 'vehicle_capacity' => 0]);
        $this->assertSame([['Upper deck', 'Aircon', 3], ['Main deck', 'Economy', 10]], $ferry->deckPlan()->map(fn ($d) => [$d['name'], $d['class'], $d['seats']])->all());
        $this->assertSame(['aa_a_'], $ferry->drawing()['decks'][0]['rows']);

        // The vehicle deck is the lowest one on the public ship, and not on a sailing's seat plan
        $ferry->fill(['vehicle_capacity' => 4, 'vehicle_deck' => ['TV', 'XM', 'VX']]);
        $this->assertSame(['TV', 'XM', 'VX'], $ferry->deckPlan()->last()['bays']);
        $this->assertStringContainsString('data-bay="T"', Blade::render('<x-ferry-decks :decks="$d" />', ['d' => $ferry->deckPlan()]));
        $this->assertCount(1, $ferry->deckPlan(collect(['Aircon' => $seats('Aircon', 2)])));
    }

    public function test_passengers_pick_only_seats_of_their_own_class_on_a_mixed_deck(): void
    {
        $ferry = $this->ferry();
        $sailing = Schedules::factory()->create(['ferry_id' => $ferry->id, 'schedule_status' => 'In Progress', 'departure_date' => now()->addWeek()->toDateString()]);

        foreach (['Economy' => 10, 'Aircon' => 3] as $class => $count) {
            foreach (range(1, $count) as $n) {
                Seat::create(['ferry_id' => $ferry->id, 'schedule_id' => $sailing->id, 'seat_number' => $class[0] . $n, 'class' => $class, 'seat_status' => 'available']);
            }
        }

        $booking = $this->booked($sailing, 'Aircon');
        $passenger = $booking->passengers()->first();
        $seat = fn ($number) => Seat::where('schedule_id', $sailing->id)->where('seat_number', $number)->first();
        $page = Livewire::test(SeatPicker::class, ['bookingId' => $booking->id, 'reference' => $booking->reference_number])
            ->assertViewHas('start', 0)
            ->assertSee('Aircon room')
            ->assertSee(':disabled="allow !== \'Economy\'"', false)
            ->assertSee(':disabled="allow !== \'Aircon\'"', false);

        $page->set('passengerId', $passenger->id)->call('claim', $seat('E1')->id);
        $this->assertSame('available', $seat('E1')->seat_status);
        $page->call('claim', $seat('A3')->id);
        $this->assertSame($seat('A3')->id, (int) $passenger->fresh()->seat_id);
    }

    public function test_a_class_that_upcoming_sailings_sell_cannot_be_removed(): void
    {
        $ferry = $this->ferry();
        $economy = $ferry->fares()->where('type', 'Economy')->first();
        $aircon = $ferry->fares()->where('type', 'Aircon')->first();
        $sailing = $this->sail($ferry, 'Economy');

        $this->from('/admin/ferries')->delete("/admin/ferries/fares/{$economy->id}")->assertSessionHas('error');
        // The other changes of a refused save are not kept either
        $this->edit($ferry, ['name' => 'MV Renamed', 'remove' => [$economy->id]])->assertSessionHasErrors('fares');
        $this->assertNotSame('MV Renamed', $ferry->refresh()->name);

        // Nobody sells Aircon yet, but someone is booked in it
        $booking = $this->booked($sailing, 'Aircon');
        $this->from('/admin/ferries')->delete("/admin/ferries/fares/{$aircon->id}")->assertSessionHas('error');
        $this->assertSame(2, $ferry->fares()->count());

        $booking->update(['status' => 'Canceled']);
        $this->from('/admin/ferries')->delete("/admin/ferries/fares/{$aircon->id}")->assertSessionHas('success');
        $this->assertSame([10, ['Economy']], [(int) $ferry->refresh()->capacity, $ferry->decks['classes']]);

        // The last class stays, also once its sailing has left
        $sailing->update(['departure_date' => '2020-01-01']);
        $this->from('/admin/ferries')->delete("/admin/ferries/fares/{$economy->id}")->assertSessionHas('error');
    }

    public function test_a_ferry_with_sailings_cannot_be_deleted(): void
    {
        $ferry = $this->ferry();
        $sailing = $this->sail($ferry, 'Economy');

        $this->from('/admin/ferries')->delete("/admin/ferries/delete/{$ferry->id}")->assertSessionHas('error', fn ($text) => str_contains($text, '1 upcoming sailing'));
        $sailing->update(['departure_date' => '2020-01-01']);
        $this->from('/admin/ferries')->delete("/admin/ferries/delete/{$ferry->id}")->assertSessionHas('error', fn ($text) => str_contains($text, 'past sailings'));

        $free = $this->ferry();
        $this->from('/admin/ferries')->delete("/admin/ferries/delete/{$free->id}")->assertSessionHas('success');
        $this->assertNull(Ferries::find($free->id));
        $this->assertSame(0, Fares::where('ferry_id', $free->id)->count());
    }

    public function test_only_the_fleet_role_gets_the_form(): void
    {
        $ferry = $this->ferry();
        $this->actingAs(User::factory()->create(['type' => 2]))->get("/admin/ferries/edit/{$ferry->id}")->assertForbidden();
        $this->add([$this->fare()])->assertForbidden();
    }

    public function test_the_forms_offer_every_class_and_no_deck_plan_uploads(): void
    {
        $ferry = $this->ferry();

        foreach (['/admin/ferries/add', "/admin/ferries/edit/{$ferry->id}"] as $page) {
            $this->get($page)->assertOk()->assertSee('deckDesigner(', false)->assertSee('fares[2][price]', false)->assertDontSee('name="upper"', false);
        }

        // A refused save comes back with what was typed and drawn
        $this->followingRedirects()->add([1 => $this->fare(['type' => 'Aircon', 'price' => ''])], ['name' => 'MV Typed', 'drawing' => $this->one(['aX_aa'], 'Aircon')])
            ->assertSee('MV Typed')->assertSee('bX_bb', false);
    }

    public function test_the_plain_plan(): void
    {
        $this->assertSame(['aa_aa', 'aa_a_'], Ferries::plainRows(7));
        $this->assertSame([], Ferries::plainRows(0));
        $this->assertCount(11, Ferries::plainRows(61));
        $this->assertSame('a______', Ferries::plainRows(61)[10]);
    }

    public function test_the_ship_follows_a_layout_and_falls_back_without_one(): void
    {
        $seats = [['id' => 1, 'number' => 'E1', 'state' => 'available'], ['id' => 2, 'number' => 'E2', 'state' => 'taken', 'title' => 'E2, Ana Cruz'], ['id' => 3, 'number' => 'E3', 'state' => 'available']];
        $draw = fn (?array $layout, bool $manage = false) => Blade::render('<x-ferry-decks :decks="$decks" :manage="$manage" />', ['manage' => $manage, 'decks' => [['name' => 'Main deck', 'class' => 'Economy', 'seats' => $seats, 'layout' => $layout]]]);

        $drawn = $draw(['a__', '___', 'a_a']);
        $this->assertStringContainsString('--tracks: var(--seat) var(--aisle) var(--seat)', $drawn);
        $this->assertMatchesRegularExpression('/--r: 3; --c: 3"[^>]*title="Seat E3"/', $drawn);

        // A sailing with another number of seats than the drawing, and a deck nobody drew
        foreach ([['aa'], null] as $layout) {
            $this->assertStringContainsString('--side: 2; --rows: 1', $draw($layout));
        }

        // The back office opens taken seats too, without the public page's class lock
        $this->assertStringContainsString('disabled title="E2, Ana Cruz"', $drawn);
        $managed = $draw(null, true);
        $this->assertStringNotContainsString('allow !==', $managed);
        $this->assertStringNotContainsString('disabled title', $managed);
        $this->assertStringContainsString('pick.id === 2', $managed);
    }
}
