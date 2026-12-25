<?php

namespace Tests\Feature;

use App\Livewire\MessagesInbox;
use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Fee;
use App\Models\Ferries;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Social;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // The logo is written to public/: point that at a throwaway folder, never the real one
        $this->public = storage_path('framework/testing/public-' . getmypid());
        File::ensureDirectoryExists($this->public . '/logo');
        File::put($this->public . '/logo/tripwise.png', 'old logo');
        $this->app->usePublicPath($this->public);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->public);
        parent::tearDown();
    }

    private function signIn(int $type = 1): void
    {
        $this->actingAs(User::factory()->create(['type' => $type]));
    }

    private function message(array $with = []): Message
    {
        return Message::create($with + ['email' => 'ana@example.com', 'subject' => 'Lost bag', 'message' => 'Left on deck 2', 'read' => false]);
    }

    /** A real PNG without the GD extension. */
    private function png(int $side = 64, string $extra = ''): string
    {
        $chunk = fn ($type, $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $side, $side, 8, 0, 0, 0, 0)) . $extra
            . $chunk('IDAT', gzcompress(str_repeat("\0" . str_repeat("\x80", $side), $side))) . $chunk('IEND', '');
    }

    private function upload(string $bytes, string $name = 'logo.png')
    {
        return $this->from('/admin/settings')->post(route('admin.update.logo'), ['picture-upload' => UploadedFile::fake()->createWithContent($name, $bytes)]);
    }

    private function logo(): string
    {
        return File::get($this->public . '/logo/tripwise.png');
    }

    // Access

    public function test_only_roles_with_settings_reach_the_settings_page_and_its_forms(): void
    {
        $this->get('/admin/settings')->assertRedirect('/login');

        foreach ([0, 2, 3, 4, 5, 6, 7] as $type) {
            $this->signIn($type);
            $this->get('/admin/settings')->assertForbidden();
            $this->post(route('admin.update.fee'), ['rebooking_fee' => 1])->assertForbidden();
            $this->upload($this->png())->assertForbidden();
            $this->post(route('admin.socials.update'), [])->assertForbidden();
            $this->post(route('admin.accommodation.add'), ['name' => 'Deluxe'])->assertForbidden();
            $this->post(route('admin.cargo-rate.add'), ['name' => 'Bus', 'category' => 'vehicle', 'price' => 1])->assertForbidden();
        }

        $this->assertSame(0, Accommodation::count() + CargoRate::count() + Fee::count());
        $this->assertSame('old logo', $this->logo());
    }

    public function test_every_settings_page_opens_and_draws_all_its_fields(): void
    {
        $this->seed();
        $this->signIn();

        foreach (config('site.tabs') as $tab => $page) {
            $response = $this->get(route('admin.settings', $tab))->assertOk()->assertSee($page['about']);

            foreach (array_keys($page['fields']) as $key) {
                $response->assertSee('name="' . $key . '"', false);
            }
        }

        $this->get('/admin/settings')->assertOk()->assertSee('name="picture-upload"', false);
        $this->get('/admin/settings/fees')->assertOk()->assertSee('name="rebooking_fee"', false);
        $this->get('/admin/settings/rates')->assertOk()->assertSee('₱ 1,500.00');
        $this->get('/admin/settings/classes')->assertOk()->assertSee('Economy');
        $this->get('/admin/settings/social')->assertOk()->assertSee('https://www.facebook.com/');
    }

    public function test_a_tab_added_to_the_config_is_drawn_without_other_changes(): void
    {
        $this->signIn();
        config(['site.tabs.extra' => ['label' => 'Extra', 'about' => 'Added later', 'fields' => [
            'extra_choice' => ['type' => 'choice', 'label' => 'Pick', 'default' => 'b', 'options' => ['a' => 'First', 'b' => 'Second']],
        ]]]);

        $this->get('/admin/settings/fees')->assertOk()->assertSee('/admin/settings/extra', false);
        $this->get('/admin/settings/extra')->assertOk()->assertSee('name="extra_choice"', false)->assertSee('Second');
    }

    public function test_settings_say_so_when_they_cannot_be_saved_yet(): void
    {
        $this->signIn();
        $this->get('/admin/settings/home')->assertOk()->assertDontSee('it cannot be saved yet');

        Schema::drop('settings');
        $this->get('/admin/settings/home')->assertOk()->assertSee('it cannot be saved yet');
    }

    public function test_only_roles_with_messages_open_the_inbox(): void
    {
        $this->message();

        foreach ([0, 2, 3, 4, 5, 6] as $type) {
            $this->signIn($type);
            $this->get('/admin/messages')->assertForbidden();
            Livewire::test(MessagesInbox::class)->assertForbidden();
        }

        $this->signIn(7);
        $this->get('/admin/messages')->assertOk()->assertSee('Lost bag');
    }

    // Messages

    public function test_opening_a_message_marks_it_read_and_escapes_it(): void
    {
        $this->signIn(7);
        $message = $this->message(['subject' => '<script>alert(1)</script>', 'message' => '<img src=x onerror=alert(2)>', 'email' => 'a?bcc=x@example.com']);

        Livewire::test(MessagesInbox::class)
            ->call('open', $message->id)
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertDontSeeHtml('<img src=x')
            ->assertSee('<img src=x onerror=alert(2)>')
            ->assertSeeHtml('mailto:a%3Fbcc%3Dx@example.com?subject=Re%3A%20%3Cscript');

        $this->assertTrue($message->fresh()->read);
    }

    public function test_a_role_change_locks_an_inbox_that_is_already_open(): void
    {
        $this->signIn(7);
        $message = $this->message();
        $inbox = Livewire::test(MessagesInbox::class);

        $this->signIn(3);
        $inbox->call('open', $message->id)->assertForbidden();

        $this->assertFalse($message->fresh()->read);
    }

    public function test_the_open_message_can_be_marked_unread_or_deleted_but_not_chosen_by_the_browser(): void
    {
        $this->signIn(7);
        $first = $this->message();
        $second = $this->message(['subject' => 'Other']);

        Livewire::test(MessagesInbox::class)->call('open', $first->id)->call('markUnread')->assertSet('openId', null);
        $this->assertFalse($first->fresh()->read);

        // Nothing open, nothing deleted
        Livewire::test(MessagesInbox::class)->call('delete');
        $this->assertSame(2, Message::count());

        Livewire::test(MessagesInbox::class)->call('open', $first->id)->call('delete')->assertSet('openId', null);
        $this->assertModelMissing($first);
        $this->assertModelExists($second);
    }

    public function test_unread_messages_come_first_and_the_filters_count(): void
    {
        $this->signIn(7);
        $waiting = $this->message(['subject' => 'Waiting']);
        $done = $this->message(['subject' => 'Finished', 'read' => true]);
        DB::table('messages')->where('id', $done->id)->update(['created_at' => now()->addHour()]);

        Livewire::test(MessagesInbox::class)
            ->assertSeeInOrder(['Waiting', 'Finished'])
            ->assertViewHas('counts', ['' => 2, 'unread' => 1, 'read' => 1])
            ->set('filter', 'unread')->assertSee('Waiting')->assertDontSee('Finished')
            ->call('open', $waiting->id)->assertSee('Waiting') // stays listed while it is being read
            ->set('filter', 'read')->assertSee('Finished');
    }

    public function test_the_pane_finds_the_booking_named_in_the_message(): void
    {
        $contact = ContactPerson::create(['name' => 'Ben', 'email' => 'ben@example.com', 'phone' => '0917', 'address' => 'Isabela']);
        $payment = Payment::create(['payment_amount' => 100, 'depart_total' => 100, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => 'Pending']);
        Booking::create(['schedule_id' => Schedules::factory()->create()->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id, 'trip_type' => 'One Way', 'status' => 'Pending', 'reference_number' => 'Ab12-Cd34Ef56Gh7']);
        $this->message(['message' => 'My booking is Ab12-Cd34Ef56Gh7.']);

        $this->signIn(7);
        Livewire::test(MessagesInbox::class)->call('next')->assertSee('Their bookings')->assertSee('booked with another email')
            ->call('next')->assertSet('openId', Message::value('id')); // nothing unread left: stays where it is
    }

    // Logo

    public function test_a_png_replaces_the_logo_without_its_metadata(): void
    {
        $this->signIn();
        $text = pack('N', 7) . 'tEXt' . 'a' . "\0" . '<?php' . pack('N', crc32("tEXta\0<?php"));

        $this->upload($this->png(64, $text))->assertRedirect('/admin/settings')->assertSessionHas('success');

        $this->assertSame($this->png(), $this->logo());
        $this->assertCount(1, File::files($this->public . '/logo')); // no temporary file left
    }

    public function test_anything_but_a_clean_png_is_refused_and_the_old_logo_stays(): void
    {
        $this->signIn();

        $refused = [
            'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'logo.svg'],
            'svg named png' => ['<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'logo.png'],
            'code after the picture' => [$this->png() . '<?php echo 1;', 'logo.png'],
            'cut off' => [substr($this->png(), 0, -20), 'logo.png'],
            'too small' => [$this->png(16), 'logo.png'],
            'too large' => [$this->png(3000), 'logo.png'],
        ];

        foreach ($refused as $case => [$bytes, $name]) {
            $this->upload($bytes, $name)->assertSessionHasErrors('picture-upload');
            $this->assertSame('old logo', $this->logo(), $case);
        }
    }

    // Fees

    public function test_the_rebooking_fee_has_bounds(): void
    {
        $this->signIn();

        foreach (['', -1, 'abc', '1e3', 10.555, 1000000] as $fee) {
            $this->post(route('admin.update.fee'), ['rebooking_fee' => $fee])->assertSessionHasErrors('rebooking_fee');
        }

        $this->post(route('admin.update.fee'), ['rebooking_fee' => 150.5])->assertSessionHas('success');
        $this->post(route('admin.update.fee'), ['rebooking_fee' => 0])->assertSessionHas('success');
        $this->assertSame(['0.00'], Fee::pluck('rebooking_fee')->map(fn ($fee) => number_format($fee, 2))->all());
    }

    // Classes

    public function test_renaming_a_class_moves_its_fares_seats_and_passengers(): void
    {
        $this->seed();
        $this->signIn();
        $class = Accommodation::firstWhere('acc_type', 'Economy');
        $fares = Fares::where('type', 'Economy')->count();
        $seats = DB::table('seats')->where('class', 'Economy')->count();
        $aircon = DB::table('seats')->where('class', 'Aircon')->count();

        $this->post(route('admin.accommodation.edit'), ['id' => $class->id, 'name' => 'Standard'])->assertSessionHas('success');

        $this->assertGreaterThan(0, $fares);
        $this->assertSame($fares, Fares::where('type', 'Standard')->count());
        $this->assertSame($seats, DB::table('seats')->where('class', 'Standard')->count());
        $this->assertSame($aircon, DB::table('seats')->where('class', 'Aircon')->count());
        $this->assertFalse(Accommodation::isUsed('Economy'));
    }

    public function test_class_names_are_plain_unique_and_never_merge_two_classes(): void
    {
        $this->signIn();
        $economy = Accommodation::create(['acc_type' => 'Economy']);
        $aircon = Accommodation::create(['acc_type' => 'Aircon']);

        foreach (['', 'economy', '../Economy', '1st', ['x'], str_repeat('a', 41)] as $name) {
            $this->post(route('admin.accommodation.add'), ['name' => $name])->assertSessionHasErrorsIn('accommodation', 'name');
        }

        $this->post(route('admin.accommodation.edit'), ['id' => $aircon->id, 'name' => 'ECONOMY'])->assertSessionHasErrorsIn('accommodation', 'name');
        $this->post(route('admin.accommodation.edit'), ['id' => 999, 'name' => 'New'])->assertSessionHasErrorsIn('accommodation', 'id');

        // A class that is off the list but still on a ferry
        Fares::create(['ferry_id' => Ferries::factory()->create()->id, 'type' => 'Tourist', 'price' => 100, 'seats' => 5]);
        $this->post(route('admin.accommodation.edit'), ['id' => $aircon->id, 'name' => 'Tourist'])->assertSessionHasErrorsIn('accommodation', 'name');
        $this->assertSame('Aircon', $aircon->fresh()->acc_type);

        // Its own name in another case is fine
        $this->post(route('admin.accommodation.edit'), ['id' => $economy->id, 'name' => 'ECONOMY'])->assertSessionHas('success');
    }

    public function test_a_class_in_use_cannot_be_deleted(): void
    {
        $this->signIn();
        $used = Accommodation::create(['acc_type' => 'Economy']);
        $free = Accommodation::create(['acc_type' => 'Suite']);
        Fares::create(['ferry_id' => Ferries::factory()->create()->id, 'type' => 'Economy', 'price' => 100, 'seats' => 5]);

        $this->delete(route('admin.accommodation.delete', $used->id))->assertSessionHas('error');
        $this->delete(route('admin.accommodation.delete', $free->id))->assertSessionHas('success');

        $this->assertModelExists($used);
        $this->assertModelMissing($free);
    }

    // Rates

    public function test_rates_are_positive_and_unique_and_the_switch_keeps_the_price(): void
    {
        $this->signIn();
        $car = CargoRate::create(['name' => 'Car', 'category' => 'vehicle', 'price' => 1500]);

        foreach ([0, -5, '', 'free', 1.999] as $price) {
            $this->post(route('admin.cargo-rate.add'), ['name' => 'Bus', 'category' => 'vehicle', 'price' => $price])->assertSessionHasErrorsIn('cargoRate', 'price');
        }

        $this->post(route('admin.cargo-rate.add'), ['name' => 'car', 'category' => 'vehicle', 'price' => 10])->assertSessionHasErrorsIn('cargoRate', 'name');
        $this->assertSame(1, CargoRate::count());

        $this->post(route('admin.cargo-rate.edit'), ['id' => $car->id, 'name' => 'Car', 'price' => 1600, 'is_active' => 1])->assertSessionHas('success');
        $this->post(route('admin.cargo-rate.edit'), ['id' => $car->id])->assertSessionHas('success');
        $this->assertDatabaseHas('cargo_rates', ['id' => $car->id, 'name' => 'Car', 'price' => 1600, 'is_active' => false]);
    }

    public function test_the_price_list_can_be_filled_changed_and_deleted(): void
    {
        $this->actingAs(User::factory()->create(['type' => 2]))->post('/admin/settings/cargo-rate/starter')->assertForbidden();
        $bike = CargoRate::create(['name' => 'Bicycle', 'category' => 'vehicle', 'price' => 50]);
        $this->delete("/admin/settings/cargo-rate/{$bike->id}")->assertForbidden();

        $this->signIn();
        $this->post('/admin/settings/cargo-rate/starter')->assertSessionHas('error'); // never on top of real prices

        // A bicycle: any number of wheels, no plate, its own limit and note
        $this->post(route('admin.cargo-rate.edit'), ['id' => $bike->id, 'category' => 'vehicle', 'name' => 'Bicycle', 'price' => 60, 'is_active' => 1, 'wheels' => 2, 'needs_plate' => 0, 'max_quantity' => 2, 'note' => 'No motor'])->assertSessionHas('success');
        $this->withViewErrors([])->view('booking.partials.cargo-fields')->assertSee('2-wheeler')->assertSee('No motor')->assertDontSee('Plate number, e.g.');
        $this->assertArrayHasKey($bike->id, CargoRate::selection([$bike->id => ['quantity' => 2, 'details' => '']]));
        $this->assertThrows(fn () => CargoRate::selection([$bike->id => ['quantity' => 3]]), \Illuminate\Validation\ValidationException::class);

        // The on/off switch leaves the rest alone
        $this->post(route('admin.cargo-rate.edit'), ['id' => $bike->id, 'is_active' => 1]);
        $this->assertFalse($bike->fresh()->needsPlate());
        $this->assertSame(2, $bike->fresh()->most());

        $this->delete("/admin/settings/cargo-rate/{$bike->id}")->assertSessionHas('success');
        $this->get('/admin/settings/rates')->assertSee('Add the usual list');
        $this->post('/admin/settings/cargo-rate/starter')->assertSessionHas('success');
        $this->get('/admin/settings/rates')->assertDontSee('Add the usual list')->assertSee('3-wheeler');
    }

    public function test_a_rate_keeps_its_deck_spaces_and_weight_within_limits(): void
    {
        $this->signIn();
        $add = fn (array $with) => $this->post(route('admin.cargo-rate.add'), $with + ['name' => 'Truck', 'category' => 'vehicle', 'price' => 10]);

        foreach (['deck_spaces' => [0, 21, 'wide', 1.555], 'weight_kg' => [-1, 100001, 2.5], 'wheels' => [0, 31, 'four'], 'max_quantity' => [0, 11], 'note' => [str_repeat('x', 121)]] as $field => $values) {
            foreach ($values as $value) {
                $add([$field => $value])->assertSessionHasErrorsIn('cargoRate', $field);
            }
        }

        $add(['deck_spaces' => 2.5, 'weight_kg' => 6000])->assertSessionHas('success');
        $this->assertDatabaseHas('cargo_rates', ['name' => 'Truck', 'deck_spaces' => 2.5, 'weight_kg' => 6000]);

        // Loose cargo takes no deck space, whatever the form sends
        $add(['name' => 'Box', 'category' => 'cargo', 'deck_spaces' => 9, 'weight_kg' => 20])->assertSessionHas('success');
        $this->assertDatabaseMissing('cargo_rates', ['name' => 'Box', 'deck_spaces' => 9]);

        $this->get('/admin/settings/rates')->assertOk()->assertSee('6-wheeler')->assertSee('2.5 deck spaces, 6,000 kg'); // the type is read from the name

        // What the owner picks counts more than the name
        $add(['name' => 'Mini truck', 'wheels' => 4])->assertSessionHas('success');
        $wheels = fn (string $name) => (new CargoRate(['name' => $name, 'category' => 'vehicle']))->wheels();
        $this->assertSame([4, 2, 3, 4, null], [(int) CargoRate::firstWhere('name', 'Mini truck')->wheels(), $wheels('Motorcycle'), $wheels('Tricycle'), $wheels('SUV / van'), CargoRate::firstWhere('name', 'Box')->wheels()]);
    }

    // Social links

    public function test_social_links_are_web_addresses_and_an_empty_one_leaves_the_site(): void
    {
        $this->signIn();
        $links = array_fill_keys(Social::NETWORKS, '');
        $save = fn (array $with) => $this->post(route('admin.socials.update'), $with + $links);

        foreach (['javascript:alert(1)', 'ftp://example.com', 'facebook'] as $url) {
            $save(['facebook' => $url])->assertSessionHasErrorsIn('socials', 'facebook');
        }

        $save(['facebook' => 'https://example.com/a', 'twitter' => 'https://example.com/A'])->assertSessionHas('error');
        $this->assertSame(0, Social::count());

        $save(['facebook' => 'https://example.com/a', 'instagram' => 'https://example.com/b', 'evil' => 'https://example.com/c'])->assertSessionHas('success');
        // Two networks may swap addresses
        $save(['facebook' => 'https://example.com/b', 'instagram' => 'https://example.com/a'])->assertSessionHas('success');
        $this->assertSame(['facebook' => 'https://example.com/b', 'instagram' => 'https://example.com/a'], Social::orderBy('name')->pluck('url', 'name')->all());

        $save(['facebook' => 'https://example.com/b'])->assertSessionHas('success');
        $this->assertSame(['facebook'], Social::pluck('name')->all());
    }
}
