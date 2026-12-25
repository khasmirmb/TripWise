<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Fee;
use App\Models\Ferries;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public pages around the booking flow: contact, guides, manage-booking lookup, credits, staff sign-in, 404.
 */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function booking(): Booking
    {
        return Booking::create([
            'schedule_id' => Schedules::factory()->create(['departure_date' => Carbon::now('Asia/Manila')->addDay()->toDateString()])->id,
            'contact_person_id' => ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'address' => 'Zamboanga City'])->id,
            'payment_id' => Payment::create(['payment_amount' => 500, 'depart_total' => 500, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_date' => now(), 'payment_method' => 'gcash', 'payment_status' => 'Paid'])->id,
            'trip_type' => 'One Way', 'status' => 'Paid', 'reference_number' => Booking::newReference(),
        ]);
    }

    public function test_contact_form_rejects_bad_input_and_saves_nothing(): void
    {
        $this->get('/contact')->assertOk()->assertSee('Drop us a line')->assertSee('name="subject"', false);

        $this->from('/contact')->post('/contact/send', ['email' => 'not-an-email', 'subject' => '', 'message' => str_repeat('a', 5001)])
            ->assertRedirect('/contact')->assertSessionHasErrors(['email', 'subject', 'message']);

        $this->assertSame(0, Message::count());

        // the errors and what was typed come back on the card
        $this->get('/contact')->assertSee('not-an-email')->assertSee('aria-invalid="true"', false);
    }

    public function test_contact_form_saves_the_message_and_shows_the_sent_state_once(): void
    {
        $this->from('/contact')->post('/contact/send', ['email' => 'ana@example.com', 'subject' => 'Question about my booking', 'message' => 'Where do I board?'])
            ->assertRedirect('/contact')->assertSessionHas('success');

        $this->assertDatabaseHas('messages', ['email' => 'ana@example.com', 'subject' => 'Question about my booking', 'message' => 'Where do I board?', 'read' => false]);

        // the sent state replaces the form, and the navbar banner does not repeat it
        $this->get('/contact')->assertOk()->assertSee('Message sent.')->assertDontSee('name="message"', false)->assertDontSee('Message sent successfully!');
        $this->get('/contact')->assertSee('name="message"', false)->assertDontSee('Message sent.');
    }

    public function test_contact_form_stops_a_flood_and_keeps_what_was_typed(): void
    {
        $send = fn (string $text) => $this->from('/contact')->post('/contact/send', ['email' => 'ana@example.com', 'subject' => 'Hello', 'message' => $text]);

        foreach (range(1, 5) as $n) {
            $send("Message $n")->assertSessionHasNoErrors();
        }

        $send('One too many')->assertRedirect('/contact')->assertSessionHasErrors('message');
        $this->assertSame(5, Message::count());
        $this->get('/contact')->assertSee('Please try again in 10 minutes.')->assertSee('One too many');
    }

    public function test_guides_state_the_present_rules(): void
    {
        $this->get('/guideline/booking')->assertOk()->assertSee('held for 30 minutes')->assertSee('within 24 hours')
            ->assertSee('From and To lists')->assertDontSee('Bringing a vehicle or cargo?');
        $this->get('/guideline/rebooking')->assertOk()->assertSee('Once the trip has departed, or a passenger has boarded');

        // cargo is only promised once there is a rate to choose
        CargoRate::create(['name' => 'Motorcycle', 'category' => 'vehicle', 'price' => 500, 'is_active' => true]);
        $this->get('/guideline/booking')->assertSee('Bringing a vehicle or cargo?');
    }

    public function test_each_public_page_has_its_own_title_and_a_way_past_the_navigation(): void
    {
        foreach (['/vessels' => 'Our ferries','/contact' => 'Contact', '/credits' => 'Photo credits', '/guideline/booking' => 'Booking guide', '/no/such/page' => 'Page not found'] as $url => $title) {
            $this->get($url)->assertSee("<title>$title · ", false)->assertSee('href="#page-content"', false)->assertSee('id="page-content"', false);
        }
    }

    public function test_manage_lookup_opens_a_booking_with_its_reference_and_contact_email(): void
    {
        $booking = $this->booking();

        $this->get('/booking/manage')->assertOk()->assertSee('Find your booking')->assertSee('name="booking_reference"', false);

        // the email is matched without regard to case; the reference is posted with its dash, as the field formats it
        $this->post('/booking/manage/find', ['booking_reference' => $booking->reference_number, 'email' => 'JUAN@example.com'])
            ->assertOk()->assertSee('Your booking')->assertSee($booking->reference_number);
    }

    public function test_manage_lookup_miss_is_shown_on_the_ticket_and_keeps_what_was_typed(): void
    {
        $booking = $this->booking();

        foreach ([['abcd-efghijklmno', 'juan@example.com'], [$booking->reference_number, 'someone@else.com']] as [$reference, $email]) {
            $this->from('/booking/manage')->post('/booking/manage/find', ['booking_reference' => $reference, 'email' => $email])
                ->assertRedirect('/booking/manage')->assertSessionHas('error', 'No booking matches that reference number and email.');

            $this->get('/booking/manage')->assertOk()
                ->assertSee('No booking matches that reference number and email.')->assertSee('No match')
                ->assertSee('value="' . $reference . '"', false)->assertSee('value="' . $email . '"', false)
                ->assertDontSee('class="alert', false);
        }

        $this->from('/booking/manage')->post('/booking/manage/find', ['booking_reference' => '', 'email' => 'nope'])
            ->assertSessionHasErrors(['booking_reference', 'email']);
    }

    public function test_credits_gallery_shows_every_row_of_the_credits_file(): void
    {
        $rows = collect(file(public_path('images/CREDITS.md'), FILE_IGNORE_NEW_LINES))
            ->filter(fn ($line) => str_starts_with($line, '|') && ! str_contains($line, '---'))->skip(1)
            ->map(fn ($line) => array_map('trim', explode('|', trim($line, '| '))));

        $this->assertGreaterThan(0, $rows->count());
        $response = $this->get('/credits')->assertOk()->assertSee('Photo credits');

        foreach ($rows as [$usedFor, $title, $author, $licence]) {
            // every title and licence keeps its link, every author is named
            foreach ([$title, $licence] as $cell) {
                if (preg_match('/^\[(.+)\]\((.+)\)$/', $cell, $m)) {
                    $response->assertSee('href="' . e($m[2]) . '"', false)->assertSee($m[1]);
                } else {
                    $response->assertSee($cell);
                }
            }
            $response->assertSee($author)->assertSee($usedFor);
        }

        $this->assertSame($rows->count(), substr_count($response->getContent(), '<figcaption class="p-5">'));
    }

    public function test_guides_walk_through_the_real_flow_with_and_without_sailings(): void
    {
        // an empty timetable still renders both guides
        $this->get('/guideline/booking')->assertOk()->assertSeeInOrder(['Search your trip', 'Choose a sailing', 'Review and choose how to pay', 'Choose your seats', 'Get your e-ticket']);
        $this->get('/guideline/rebooking')->assertOk()->assertSee('Only paid bookings can be rebooked.');

        // with a timetable, the mocks use the next sailing, the configured service charges and the rebooking fee
        $day = Carbon::now('Asia/Manila')->addDay()->toDateString();
        $next = Schedules::factory()->create(['departure_date' => $day, 'departure_time' => '06:00:00']);
        Schedules::factory()->create(['departure_date' => Carbon::parse($day)->addDay()->toDateString(), 'departure_time' => '06:00:00',
            'ferry_id' => $next->ferry_id, 'departure_port' => $next->departure_port, 'arrival_port' => $next->arrival_port]);
        Fee::create(['rebooking_fee' => 150]);

        $this->get('/guideline/booking')->assertOk()->assertSee($next->ferries->name)->assertSee('value="counter"', false)->assertSee('+ 2.5%')
            ->assertSee(route('booking.search.show'), false);
        $this->get('/guideline/rebooking')->assertOk()->assertSee('fee: 150', false)->assertSee('Move to')->assertSee('name="guide-sail"', false)
            ->assertDontSee('value="counter"', false)->assertSee(route('booking.manage.show'), false);
    }

    public function test_staff_sign_in_rejects_wrong_credentials_and_has_no_registration(): void
    {
        User::factory()->create(['email' => 'crew@example.com']);

        $this->get('/login')->assertOk()->assertSee('Staff sign in')->assertSee('Show password', false);
        $this->get('/password/reset')->assertOk()->assertSee('Reset your password');
        $this->get('/register')->assertNotFound();

        $this->from('/login')->post('/login', ['email' => 'crew@example.com', 'password' => 'wrong-password'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->get('/login')->assertSee('These credentials do not match our records.')->assertSee('aria-invalid="true"', false);
    }

    public function test_home_sections_follow_settings(): void
    {
        $sections = ['sailings', 'fleet', 'steps', 'manage'];
        Schedules::factory()->create(['departure_date' => Carbon::now('Asia/Manila')->addDay()->toDateString()]);

        $page = $this->get('/')->assertOk()->assertSeeInOrder(array_map(fn ($name) => e(Setting::field($name . '_title')['default']), $sections), false);
        $page->assertSee('id="find-booking"', false)->assertDontSee('aria-label="Announcement"', false);

        Setting::put(['sailings_title' => 'Boats <b>today</b>']);
        $this->get('/')->assertSee('Boats <b>today</b>')->assertDontSee('Boats <b>today</b>', false);

        // one section off leaves the others; all off still renders the page
        Setting::put(['show_manage' => false]);
        $this->get('/')->assertOk()->assertDontSee('id="find-booking"', false)->assertSee(Setting::get('steps_title'));
        Setting::put(array_fill_keys(array_map(fn ($name) => "show_$name", $sections), false));
        $this->get('/')->assertOk()->assertDontSee(Setting::get('steps_title'))->assertSee('</main>', false);
    }

    public function test_a_big_fleet_shows_one_vessel_at_a_time_and_the_same_number_of_queries(): void
    {
        $queries = function (string $address) {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $this->get($address)->assertOk();

            return count(\DB::getQueryLog());
        };
        $sail = fn () => Schedules::factory()->create(['departure_date' => Carbon::now('Asia/Manila')->addDay()->toDateString(),
            'ferry_id' => Ferries::factory()->create(['name' => 'Ferry ' . (Ferries::count() + 1)])->id])->ferry_id;

        $first = $sail();
        Fares::create(['ferry_id' => $first, 'type' => 'Aircon', 'price' => 1300, 'seats' => 32]);
        $this->get('/'); // what is looked up once per process is out of the way
        [$home, $vessels] = [$queries('/'), $queries('/vessels')];
        $this->get('/vessels')->assertSee('Walk the decks')->assertDontSee('type="search"', false);

        for ($i = 0; $i < 24; $i++) {
            $last = $sail();
            Fares::create(['ferry_id' => $last, 'type' => 'Economy', 'price' => 700, 'seats' => 40]);
        }

        $this->assertSame($vessels, $queries('/vessels'));
        $this->assertSame($home, $queries('/'));

        $page = $this->get('/vessels')->assertSee('Search 25 ferries')->assertSee('Ferry 25');
        $this->assertSame(1, substr_count($page->getContent(), '<article'));
        $this->get("/vessels?ship=$last")->assertSee('40 seats')->assertDontSee('32 seats');
        $this->get('/vessels?ship=999999')->assertOk()->assertSee('32 seats');

        $home = $this->get('/')->assertSee('All 25 ferries');
        $this->assertSame(5, substr_count($home->getContent(), 'id="fleet-tab-'));
    }

    public function test_contact_details_and_texts_come_from_settings_and_empty_ones_stay_hidden(): void
    {
        $this->get('/contact')->assertOk()->assertSee(Setting::field('tagline')['default'])
            ->assertSee('<meta name="description" content="' . e(Setting::field('meta_description')['default']) . '">', false)
            ->assertDontSee('Other ways to reach us')->assertDontSee('mailto:', false)->assertDontSee('tel:', false);

        Setting::put(['contact_phone' => '+63 (62) 555-0100', 'office_hours' => 'Daily, 5 AM to 5 PM', 'tagline' => 'Boats <i>and</i> more']);

        $this->get('/contact')->assertSee('Other ways to reach us')->assertSee('href="tel:+63625550100"', false)->assertSee('Daily, 5 AM to 5 PM')
            ->assertSee('Boats <i>and</i> more')->assertDontSee('<i>and</i>', false)->assertDontSee('mailto:', false);
        // the footer shows them on the other pages
        $this->get('/credits')->assertSee('href="tel:+63625550100"', false)->assertDontSee('Other ways to reach us');
    }

    public function test_announcement_is_on_every_public_page_and_escaped(): void
    {
        // switched on without a text: nothing to announce
        Setting::put(['notice_on' => true]);
        $this->get('/')->assertDontSee('aria-label="Announcement"', false);

        Setting::put(['notice_text' => 'No trips <script>alert(1)</script> today', 'notice_link' => 'https://example.com/?a=1&b="2"']);

        foreach (['/', '/vessels', '/contact', '/credits', '/guideline/booking', '/booking/search', '/booking/manage', '/login', '/no/such/page'] as $address) {
            $this->get($address)->assertSee('aria-label="Announcement"', false)->assertSee('No trips <script>alert(1)</script> today')
                ->assertDontSee('<script>alert(1)</script>', false)->assertSee('href="https://example.com/?a=1&amp;b=&quot;2&quot;"', false);
        }

        Setting::put(['notice_link' => 'javascript:alert(1)']);
        $this->get('/')->assertSee('aria-label="Announcement"', false)->assertDontSee('javascript:alert', false);
    }

    public function test_guides_and_home_follow_the_booking_settings(): void
    {
        Setting::put(['pay_counter' => false, 'pay_card' => false, 'hold_online_minutes' => 45]);

        $this->get('/guideline/booking')->assertOk()->assertSee('45 minutes')->assertDontSee('value="counter"', false)
            ->assertDontSee('value="card"', false)->assertDontSee('Or pay at the port');
        $this->get('/')->assertOk()->assertSee('GCash, Maya or GrabPay')->assertDontSee('Pay at the port');
    }

    public function test_unknown_address_gets_the_404_page_with_the_ways_forward(): void
    {
        $this->get('/no/such/page')->assertNotFound()->assertSee('No ferry sails to this address.')
            ->assertSee(route('booking.search.show'), false)->assertSee(route('booking.manage.show'), false)->assertSee(route('contact'), false)
            // Alpine comes with Livewire's scripts, which are not auto-injected on a 404
            ->assertSee('livewire.js', false);
    }
}
