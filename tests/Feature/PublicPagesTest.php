<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Fee;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Schedules;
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

    public function test_unknown_address_gets_the_404_page_with_the_ways_forward(): void
    {
        $this->get('/no/such/page')->assertNotFound()->assertSee('No ferry sails to this address.')
            ->assertSee(route('booking.search.show'), false)->assertSee(route('booking.manage.show'), false)->assertSee(route('contact'), false)
            // Alpine comes with Livewire's scripts, which are not auto-injected on a 404
            ->assertSee('livewire.js', false);
    }
}
