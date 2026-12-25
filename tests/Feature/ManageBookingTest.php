<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What the found booking says and offers in each state it can be in (manage/ticket.blade.php). */
class ManageBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
    }

    private function booking(string $status = 'Paid', string $method = 'Gcash', bool $seated = true, ?Payment $payment = null, ?ContactPerson $contact = null, int $skip = 20): Booking
    {
        $sailing = Schedules::upcoming()->skip($skip)->first();
        $payment ??= Payment::create(['payment_amount' => 250, 'depart_total' => 250, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_date' => now(), 'payment_method' => $method, 'payment_status' => $status]);
        $contact ??= ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'address' => 'Zamboanga City']);
        $booking = Booking::create(['schedule_id' => $sailing->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id, 'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference()]);
        $seat = $seated ? Seat::where('schedule_id', $sailing->id)->where('class', 'Economy')->where('seat_status', 'available')->first() : null;
        $seat?->update(['seat_status' => 'booked']);
        Passenger::create(['booking_id' => $booking->id, 'first_name' => 'ana', 'middle_name' => null, 'last_name' => 'cruz', 'birthdate' => '1990-01-01', 'gender' => 'Female', 'accommodation' => 'Economy', 'discount_type' => 'Regular', 'seat_id' => $seat?->id]);

        return $booking->fresh();
    }

    private function find(Booking $booking)
    {
        return $this->post('/booking/manage/find', ['booking_reference' => $booking->reference_number, 'email' => 'juan@example.com'])->assertOk();
    }

    public function test_paid_with_seats_is_a_ticket_and_can_be_rebooked(): void
    {
        $this->find($this->booking())->assertSee('Ready to sail')->assertSee('Download e-ticket')->assertSee('Rebook to another sailing')->assertDontSee('Choose seats');
    }

    public function test_paid_without_seats_asks_for_them_first(): void
    {
        $this->find($this->booking(seated: false))->assertSee('Choose 1 seat')->assertSee('Choose seats')->assertDontSee('Download e-ticket');
    }

    public function test_unpaid_counter_booking_names_its_deadline(): void
    {
        $booking = $this->booking('Pending', 'Otc', false);

        $this->find($booking)->assertSee('Pay by ' . $booking->heldUntil()->format('D, M j, g:i'))->assertSee('Download booking')->assertDontSee('Rebook to another sailing');
    }

    public function test_unpaid_online_booking_before_and_after_its_hold(): void
    {
        $booking = $this->booking('Pending', 'Gcash', false);
        $this->find($booking)->assertSee('Payment not finished');

        $booking->created_at = now()->subDays(3);
        $booking->save();
        $this->find($booking)->assertSee('Your places were released')->assertSee('Book this trip again')->assertDontSee('Download');
    }

    public function test_cancelled_departed_and_boarded_bookings_offer_no_changes(): void
    {
        $this->find($this->booking('Canceled', seated: false))->assertSee('This trip is cancelled')->assertDontSee('Download e-ticket')->assertDontSee('Rebook to another sailing');

        $boarded = $this->booking();
        $boarded->passengers[0]->update(['boarded_at' => now()]);
        $this->find($boarded)->assertSee('Everyone is on board')->assertDontSee('Rebook to another sailing');

        $sailed = $this->booking(skip: 25);
        $sailed->schedule->update(['departure_date' => now()->subDays(2)->toDateString(), 'arrival_date' => now()->subDays(2)->toDateString()]);
        $this->find($sailed)->assertSee('This ferry has left')->assertDontSee('Rebook to another sailing');
    }

    public function test_a_round_trip_shows_both_legs_but_never_a_booking_of_someone_else(): void
    {
        $there = $this->booking();
        $back = $this->booking(payment: $there->payment, contact: $there->contactPerson, skip: 25);
        $other = $this->booking();

        $this->find($there)->assertSee($there->reference_number)->assertSee($back->reference_number)->assertDontSee($other->reference_number);
    }

    public function test_rebooking_shows_one_month_of_sailings_at_a_time(): void
    {
        $booking = $this->booking();
        $from = $booking->schedule;
        $near = $this->sailingLike($from, $from->departsAt()->addDay());
        $far = $this->sailingLike($from, $from->departsAt()->addMonthsNoOverflow(2));
        $month = $near->departsAt()->format('Y-m');
        $url = "/booking/manage/rebook/{$booking->id}/{$booking->reference_number}/{$from->schedule_number}";
        $radio = fn ($sailing) => 'name="schedule" value="' . $sailing->id . '"';

        $this->get("$url?month=$month")->assertOk()->assertSee($radio($near), false)->assertDontSee($radio($far), false)
            ->assertSee('?month=' . $far->departsAt()->format('Y-m'), false);
        $this->get("$url?month=" . $far->departsAt()->format('Y-m'))->assertOk()->assertSee($radio($far), false)->assertDontSee($radio($near), false);

        // A month that does not exist, or no text at all, falls back to a real one
        $this->get("$url?month=1999-01")->assertOk()->assertSee('name="schedule"', false);
        $this->get("$url?month[]=x")->assertOk()->assertSee('name="schedule"', false);
    }

    private function sailingLike(Schedules $from, $departs): Schedules
    {
        $sailing = $from->replicate();
        $sailing->fill(['schedule_number' => 'S-T' . $departs->format('ymd'), 'departure_date' => $departs->toDateString(), 'arrival_date' => $departs->toDateString()])->save();
        Seat::where('schedule_id', $from->id)->get()->each(fn ($seat) => $seat->replicate()->fill(['schedule_id' => $sailing->id, 'seat_status' => 'available'])->save());

        return $sailing->fresh();
    }
}
