<?php

namespace Tests\Feature;

use App\Livewire\SailingPicker;
use App\Livewire\SeatPicker;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Ferries;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Seat;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** What open booking pages learn about seats other people take, and what happens when those run out. */
class SeatsLiveTest extends TestCase
{
    use RefreshDatabase;

    private const ZAM = 'Zamboanga Port';
    private const ISA = 'Isabela Port';

    private Schedules $sailing;
    private Fares $economy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila'));

        Ports::create(['name' => self::ZAM, 'location' => 'Zamboanga City']);
        Ports::create(['name' => self::ISA, 'location' => 'Isabela']);
        $ferry = Ferries::factory()->create();
        $this->economy = Fares::create(['ferry_id' => $ferry->id, 'type' => 'Economy', 'price' => 150, 'seats' => 4]);
        $this->sailing = Schedules::factory()->create([
            'ferry_id' => $ferry->id, 'departure_port' => self::ZAM, 'arrival_port' => self::ISA, 'schedule_status' => 'In Progress',
            'departure_date' => '2026-12-26', 'arrival_date' => '2026-12-26', 'departure_time' => '08:00:00', 'arrival_time' => '10:00:00',
        ]);

        foreach (range(1, 4) as $n) {
            Seat::create(['ferry_id' => $ferry->id, 'schedule_id' => $this->sailing->id, 'seat_number' => "E$n", 'class' => 'Economy', 'seat_status' => 'available']);
        }
    }

    private function booked(int $people, string $status = 'Pending'): Booking
    {
        $contact = ContactPerson::create(['name' => 'Secret Person', 'phone' => '09561234567', 'email' => 'secret@example.com', 'address' => 'Zamboanga City']);
        $payment = Payment::create(['payment_amount' => 150 * $people, 'depart_total' => 150 * $people, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Gcash', 'payment_status' => $status]);
        $booking = Booking::create(['schedule_id' => $this->sailing->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id, 'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference()]);

        for ($x = 1; $x <= $people; $x++) {
            $booking->passengers()->create(['first_name' => 'Hidden', 'last_name' => "Name$x", 'gender' => 'Female', 'birthdate' => '1990-01-01', 'accommodation' => 'Economy', 'discount_type' => 'Regular']);
        }

        return $booking;
    }

    private function live(): array
    {
        return $this->getJson(Schedules::liveUrl([$this->sailing->id]))->assertOk()->json($this->sailing->id);
    }

    private function claim(Booking $booking, string $seat)
    {
        return Livewire::test(SeatPicker::class, ['bookingId' => $booking->id, 'reference' => $booking->reference_number])
            ->call('claim', Seat::where('seat_number', $seat)->value('id'));
    }

    private function choose(int $party)
    {
        $this->from('/booking/search')->post('/booking/schedule', ['type' => 'One Way', 'origin' => self::ZAM, 'destination' => self::ISA, 'depart_date' => '2026-12-26', 'passenger' => $party])->assertOk();

        return Livewire::test(SailingPicker::class)->call('select', 'depart', $this->sailing->id, $this->economy->id)->assertHasNoErrors();
    }

    private function details(int $party): array
    {
        $form = ['contact-person' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'confirm-email' => 'juan@example.com', 'address' => 'Zamboanga City'];

        for ($x = 1; $x <= $party; $x++) {
            $form += ["firstname$x" => 'Ana', "lastname$x" => 'Cruz', "gender$x" => 'Female', "birthday$x" => '1990-01-01'];
        }

        return $form;
    }

    public function test_the_answer_changes_when_a_booking_is_held_lapses_is_paid_or_cancelled(): void
    {
        $free = $this->live();
        $this->assertSame(['left' => ['Economy' => 4], 'open' => true], array_diff_key($free, ['seats' => 1]));

        $booking = $this->booked(2);
        $this->assertSame(2, $this->live()['left']['Economy'], 'held from the moment Pay is pressed');

        $this->travel(31)->minutes();
        $this->assertSame($free, $this->live(), 'the hold ran out');

        $booking->update(['status' => 'Paid']);
        $this->assertSame(2, $this->live()['left']['Economy'], 'paid seats stay taken');

        $booking->update(['status' => 'Canceled']);
        $this->assertSame($free, $this->live());

        $this->sailing->update(['schedule_status' => 'Canceled']);
        $this->assertFalse($this->live()['open']);
    }

    public function test_the_fingerprint_changes_when_a_seat_is_claimed_and_matches_the_seat_map(): void
    {
        $booking = $this->booked(1, 'Paid');
        $before = $this->live();
        $this->claim($booking, 'E2')->assertHasNoErrors()->assertViewHas('seats', $this->live()['seats']);

        $this->assertNotSame($before['seats'], $this->live()['seats']);
        $this->assertSame($before['left'], $this->live()['left'], 'the place was counted already');
    }

    public function test_two_claims_for_the_same_seat_have_one_winner(): void
    {
        [$first, $second] = [$this->booked(1, 'Paid'), $this->booked(1, 'Paid')];

        $this->claim($first, 'E1')->assertHasNoErrors();
        $this->claim($second, 'E1')->assertSee('That seat has just been taken')->assertSee('Seat E1, taken');

        $this->assertNotNull($first->passengers()->value('seat_id'));
        $this->assertNull($second->passengers()->value('seat_id'));
    }

    public function test_the_address_shows_seat_states_only_and_cannot_be_changed(): void
    {
        $booking = $this->booked(2, 'Paid');
        $url = Schedules::liveUrl([$this->sailing->id]);
        $response = $this->getJson($url)->assertOk();

        $this->assertSame(['seats', 'left', 'open'], array_keys($response->json($this->sailing->id)));
        foreach (['Hidden', 'Name1', 'Secret', 'secret@example.com', $booking->reference_number] as $private) {
            $this->assertStringNotContainsString($private, $response->content());
        }
        $this->assertEmpty($response->headers->getCookies(), 'no session is started');

        $this->getJson(str_replace('ids=', 'ids=9', $url))->assertForbidden();
        $this->getJson("$url&own={$booking->id}")->assertForbidden();
        $this->getJson('/seats/live?ids=' . $this->sailing->id)->assertForbidden();
    }

    public function test_the_sailing_choice_says_when_the_chosen_class_no_longer_fits(): void
    {
        $page = $this->choose(2)->assertDontSee('now has only');
        $this->booked(3);

        $page->call('$refresh')
            ->assertSee('Economy on the 8:00 AM sailing now has only 1 seat left, not enough for your party of 2.')
            ->assertSeeHtml('wire:key="go-off"')
            ->call('proceed')->assertHasErrors('proceed');
    }

    public function test_a_sold_out_class_blocks_the_payment_page(): void
    {
        $this->choose(2);
        $this->get('/booking/passenger')->assertOk()->assertSee('data-wanted', false);
        $this->post('/booking/payment', $this->details(2))->assertOk()->assertSee('"left":{"Economy":4}');

        $this->booked(4, 'Paid');
        $this->get('/booking/payment')->assertOk()->assertSee('"left":{"Economy":0}')->assertSee('Choose another sailing');
        $this->post('/booking/process', ['payment_method' => 'gcash'])->assertRedirect(route('booking.schedule.show'));
        $this->assertSame(1, Booking::count());
    }

    public function test_the_hold_counts_down_while_paying_and_does_not_count_against_the_same_customer(): void
    {
        $this->choose(3);
        $this->post('/booking/payment', $this->details(3))->assertOk();
        $checkout = $this->post('/booking/process', ['payment_method' => 'gcash'])->headers->get('Location');

        $this->travel(5)->minutes();
        $this->get($checkout)->assertOk()->assertSee('data-seconds="1500"', false)->assertSee('25:00');
        $this->assertSame(1, $this->live()['left']['Economy']);
        // Back from the gateway: their own three places are still theirs
        $this->get('/booking/payment')->assertOk()->assertSee('"left":{"Economy":4}');
    }
}
