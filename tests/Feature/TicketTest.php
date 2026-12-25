<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmation;
use App\Mail\ReturnBookingConfirmation;
use App\Mail\TripNotification;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\User;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    /** The HTML the last PDF was made from; the PDF itself is compressed. */
    private ?string $html = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        View::composer(['components.generate-pdf', 'components.print-ticket'], function ($view) {
            // Rendered by path, not by name, or this composer would call itself
            $this->html = view()->file($view->getPath(), $view->getData())->render();
        });
    }

    private function booking(string $status = 'Paid', string $method = 'Gcash', ?Payment $payment = null, array $sailing = []): Booking
    {
        $payment ??= Payment::create([
            'payment_amount' => 1950, 'depart_total' => 400, 'return_total' => 0, 'discount_total' => 40,
            'service_total' => 90, 'payment_method' => $method, 'payment_status' => $status,
        ]);
        $contact = ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'address' => 'Zamboanga City']);
        $schedule = Schedules::factory()->create($sailing + [
            'ferry_id' => Ferries::factory()->create(['name' => 'MV Test'])->id,
            'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Isabela Port',
            'departure_date' => now()->addDays(5)->toDateString(), 'arrival_date' => now()->addDays(5)->toDateString(),
        ]);
        $booking = Booking::create([
            'contact_person_id' => $contact->id, 'schedule_id' => $schedule->id, 'payment_id' => $payment->id,
            'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
        ]);

        foreach ([['Ana', 'Ñunez', 'Peña', 'Regular'], ['Bea', null, 'Cruz', 'Student']] as [$first, $middle, $last, $fare]) {
            $booking->passengers()->create([
                'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'gender' => 'Female',
                'birthdate' => '1990-01-01', 'accommodation' => 'Economy', 'discount_type' => $fare,
            ]);
        }

        return $booking->fresh();
    }

    private function ticket(Booking $booking): string
    {
        $this->get(route('generate.pdf', ['booking' => $booking->id, 'reference' => $booking->reference_number]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        return $this->html;
    }

    public function test_a_guest_needs_the_reference_or_the_session_that_made_the_booking(): void
    {
        $mine = $this->booking();
        $other = $this->booking();

        foreach ([
            ['booking' => $other->id],
            ['booking' => $other->id, 'reference' => ''],
            ['booking' => $other->id, 'reference' => $mine->reference_number],
            ['booking' => $other->id, 'reference' => strrev($other->reference_number)],
            ['booking' => $other->id, 'reference' => [$other->reference_number]],
            ['booking' => $other->id, 'payment' => $other->payment_id, 'contact' => $other->contact_person_id],
            ['booking' => 999999, 'reference' => $other->reference_number],
            ['reference' => $other->reference_number],
        ] as $query) {
            $this->get(route('generate.pdf', $query))->assertNotFound()->assertDontSee($other->reference_number);
        }

        $this->withSession(['depart_book_id' => $mine->id, 'return_book_id' => null]);
        $this->get(route('generate.pdf', ['booking' => $mine->id]))->assertOk();
        $this->get(route('generate.pdf', ['booking' => $other->id]))->assertNotFound();
        $this->get(route('generate.pdf', ['booking' => $other->id, 'reference' => $other->reference_number]))->assertOk();
        $this->get(route('generate.pdf', ['booking' => $other->id, 'reference' => strtolower(str_replace('-', ' ', $other->reference_number))]))->assertOk();
    }

    public function test_the_payment_and_contact_in_a_link_must_belong_to_the_booking(): void
    {
        $mine = $this->booking();
        $other = $this->booking();
        $link = ['booking' => $mine->id, 'reference' => $mine->reference_number, 'payment' => $mine->payment_id, 'contact' => $mine->contact_person_id];

        $this->get(route('generate.pdf', $link))->assertOk();
        $this->get(route('generate.pdf', ['payment' => $other->payment_id] + $link))->assertNotFound();
        $this->get(route('generate.pdf', ['contact' => $other->contact_person_id] + $link))->assertNotFound();

        $this->actingAs(User::factory()->create(['type' => 2]));
        unset($link['reference']);
        $this->get(route('admin.generate.pdf', $link))->assertOk();
        $this->get(route('admin.generate.pdf', ['payment' => $other->payment_id] + $link))->assertNotFound();
    }

    public function test_only_roles_that_handle_bookings_open_tickets_in_the_back_office(): void
    {
        $booking = $this->booking();
        $url = route('admin.generate.pdf', ['booking' => $booking->id]);

        $this->get($url)->assertRedirect(route('login'));

        foreach (User::ROLES as $type => $role) {
            $user = User::factory()->create(['type' => $type]);
            $this->actingAs($user)->get($url)->assertStatus($user->may('bookings') ? 200 : 403);
        }
    }

    public function test_a_paid_booking_gives_one_boarding_pass_with_a_code_per_passenger(): void
    {
        $html = $this->ticket($this->booking());

        $this->assertSame(2, substr_count($html, 'alt="Boarding barcode"'));        foreach (['Boarding pass', 'Zamboanga Port', 'Isabela Port', '8:00 AM', 'MV Test', 'Ana Ñ. Peña', 'Bea Cruz', 'Economy', 'Student fare.', 'PHP 1,950.00', '- PHP 40.00', 'Before you board'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('not a ticket', $html);
        $this->assertStringNotContainsString('Vehicles and', $html);
        $this->assertStringNotContainsString('Return fares', $html);
        $this->assertStringNotContainsString('http', str_replace('http://www.w3.org', '', $html)); // nothing is fetched while rendering
    }

    public function test_an_unpaid_booking_is_never_a_ticket_and_names_its_deadline(): void
    {
        $counter = $this->booking('Pending', 'Otc');
        $html = $this->ticket($counter);
        $this->assertNoTicket($html);
        $this->assertStringContainsString('Booking details, not a ticket', $html);
        $this->assertStringContainsString('Pay PHP 1,950.00 at the port ticket counter by ' . $counter->heldUntil()->format('g:i A, D, j M Y'), $html);

        $online = $this->ticket($this->booking('Pending', 'Gcash'));
        $this->assertNoTicket($online);
        $this->assertStringContainsString('Finish paying PHP 1,950.00 online by', $online);

        $this->travel(25)->hours();
        $lapsed = $this->ticket($counter);
        $this->assertNoTicket($lapsed);
        $this->assertStringContainsString('no longer held', $lapsed);
    }

    public function test_a_cancelled_booking_or_sailing_is_never_a_ticket(): void
    {
        $booking = $this->ticket($this->booking('Canceled'));
        $this->assertNoTicket($booking);
        $this->assertStringContainsString('Cancelled booking, not a ticket', $booking);

        $sailing = $this->ticket($this->booking('Paid', sailing: ['schedule_status' => 'Canceled']));
        $this->assertNoTicket($sailing);
        $this->assertStringContainsString('Sailing cancelled, not a ticket', $sailing);
    }

    private function assertNoTicket(string $html): void
    {
        $this->assertStringNotContainsString('Boarding barcode', $html);
        $this->assertStringNotContainsString('Boarding pass', $html);
        $this->assertStringContainsString('not a ticket', $html);
    }

    /** Staff print a small black ticket, or the customer's one in colour. A customer cannot ask for the small one. */
    public function test_staff_choose_the_compact_or_the_full_ticket(): void
    {
        $booking = $this->booking();
        $this->get(route('generate.pdf', ['booking' => $booking->id, 'reference' => $booking->reference_number, 'copy' => 'compact']))->assertOk();
        $full = $this->html;
        $this->assertStringContainsString('#0f766e', $full);

        $this->actingAs(User::factory()->create(['type' => 1]));
        $this->get(route('admin.generate.pdf', ['booking' => $booking->id, 'copy' => 'full']))->assertOk();
        $this->assertSame($full, $this->html);

        foreach ([[], ['copy' => 'compact'], ['copy' => ['full']]] as $asked) {
            $this->get(route('admin.generate.pdf', ['booking' => $booking->id] + $asked))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertDoesNotMatchRegularExpression('/(?<!&)#(?!000\b)[0-9a-f]{3,6}\b|rgb\(/i', $this->html, 'Black ink only');
            foreach (['alt="Boarding barcode"', 'Zamboanga Port to Isabela Port', '8:00 AM', 'Ana Ñ. Peña', 'Student fare.', 'PHP 1,950.00'] as $text) {
                $this->assertStringContainsString($text, $this->html);
            }
        }

        foreach (['Pending', 'Canceled'] as $status) {
            $this->get(route('admin.generate.pdf', ['booking' => $this->booking($status)->id]))->assertOk();
            $this->assertNoTicket($this->html);
        }

        $this->get(route('admin.booking', ['booking' => $booking->id]))->assertSee('Print compact')->assertSee('Print full colour');
    }

    /** The page ends where the ticket ends, on one page, and never grows past A4. */
    public function test_the_page_is_cut_to_the_length_of_the_ticket(): void
    {
        $booking = $this->booking();
        $this->actingAs(User::factory()->create(['type' => 1]));
        $size = function () use ($booking) {
            $pdf = $this->get(route('admin.generate.pdf', ['booking' => $booking->id]))->getContent();
            preg_match_all('/\/MediaBox \[0\.000 0\.000 595\.280 ([\d.]+)\]/', $pdf, $page);
            preg_match('/\/Type \/Pages.*?\/Count (\d+)/s', $pdf, $count);

            return [(float) end($page[1]), (int) $count[1]];
        };

        [$height, $pages] = $size();
        $this->assertSame(1, $pages);
        $this->assertGreaterThan(200, $height);
        $this->assertLessThan(480, $height);

        for ($i = 0; $i < 8; $i++) {
            $booking->passengers->first()->replicate(['seat_id'])->save();
        }
        [$height, $pages] = $size();
        $this->assertEqualsWithDelta(841.89, $height, 0.01);
        $this->assertSame(2, $pages);
    }

    /** Checked against the Code 128 standard: start B, one pattern per character, check character, stop. */
    public function test_the_barcode_follows_code_128(): void
    {
        $svg = \App\Support\Barcode::svg('PJJ123C');

        // 7 characters, start and check are 11 modules each, the stop is 13, the quiet zones 10 each
        $this->assertStringContainsString('viewBox="0 0 ' . (9 * 11 + 13 + 20) . ' 50"', $svg);
        $this->assertSame(1, substr_count($svg, '<path'));
    }

    public function test_a_return_trip_with_a_vehicle_shows_both_legs_of_the_payment(): void
    {
        $payment = Payment::create([
            'payment_amount' => 3800, 'depart_total' => 400, 'return_total' => 400, 'discount_total' => 0,
            'service_total' => 0, 'payment_method' => 'Paymaya', 'payment_status' => 'Paid',
        ]);
        $depart = $this->booking(payment: $payment);
        $return = $this->booking(payment: $payment, sailing: ['departure_port' => 'Isabela Port', 'arrival_port' => 'Zamboanga Port']);

        foreach ([$depart, $return] as $leg) {
            $leg->cargo()->create(['name' => 'Car / sedan', 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => 1, 'details' => 'ABC 1234']);
        }

        $html = $this->ticket($return);

        foreach (['Payment for both trips', 'Return fares', 'Car / sedan', 'ABC 1234', 'PHP 1,500.00', 'PHP 3,000.00', 'Paid (Maya)', $return->reference_number] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString($depart->reference_number, $html);

        (new ReturnBookingConfirmation($return->fresh()))
            ->assertHasSubject('Your return ticket: Isabela Port to Zamboanga Port, ' . $return->schedule->departsAt()->format('j M Y'))
            ->assertSeeInHtml('Your return trip is booked')
            ->assertSeeInHtml('Paid for both trips')
            ->assertSeeInHtml('ABC 1234');
    }

    public function test_emails_say_what_is_paid_and_what_is_not(): void
    {
        $paid = $this->booking();
        (new BookingConfirmation($paid))
            ->assertHasSubject('Your ticket: Zamboanga Port to Isabela Port, ' . $paid->schedule->departsAt()->format('j M Y'))
            ->assertSeeInHtml(route('generate.pdf', ['booking' => $paid->id, 'reference' => $paid->reference_number]))
            ->assertDontSeeInHtml('Not paid yet');

        $unpaid = $this->booking('Pending', 'Otc');
        (new BookingConfirmation($unpaid))
            ->assertHasSubject('Not paid yet, pay by ' . $unpaid->heldUntil()->format('g:i A, j M') . ': Zamboanga Port to Isabela Port, ' . $unpaid->schedule->departsAt()->format('j M Y'))
            ->assertSeeInHtml('This is not a ticket.')
            ->assertSeeInHtml($unpaid->heldUntil()->format('g:i A, D, j M Y'))
            ->assertDontSeeInHtml('Download your ticket');

        (new TripNotification($paid->contactPerson, $paid->schedule))
            ->assertHasSubject('Your ferry to Isabela Port leaves at 8:00 AM')
            ->assertSeeInHtml('MV Test')
            ->assertSeeInHtml(route('booking.manage.show'));
    }

    public function test_a_mail_outage_does_not_undo_a_payment(): void
    {
        $booking = $this->booking('Pending');
        Fares::create(['ferry_id' => $booking->schedule->ferry_id, 'type' => 'Economy', 'price' => 200, 'seats' => 40]);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP is down'));

        $checkout = PaymentGateway::checkout(1950, 'gcash', ['type' => 'booking', 'payment_id' => $booking->payment_id], '/', '/');
        $this->assertTrue(PaymentGateway::settle((object) (['status' => 'paid', 'payment_id' => 'pay_1', 'paid_at' => time()] + (array) $checkout)));
        $this->assertSame('Paid', $booking->fresh()->status);
    }
}
