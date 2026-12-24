<?php

namespace Tests\Feature;

use App\Livewire\SeatPicker;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\TestCase;

class TmpBookingTest extends TestCase
{
    use RefreshDatabase;

    private function booking(string $status = 'Paid'): Booking
    {
        $schedule = Schedules::with('ferries.fares')->firstOrFail();
        $booking = Booking::create([
            'schedule_id' => $schedule->id,
            'contact_person_id' => ContactPerson::create(['name' => 'Juan Cruz', 'phone' => '09561234567', 'email' => 'juan@example.com', 'address' => 'Zamboanga City'])->id,
            'payment_id' => Payment::create(['payment_amount' => 500, 'depart_total' => 500, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_date' => now(), 'payment_method' => 'gcash', 'payment_status' => $status])->id,
            'trip_type' => 'One Way', 'status' => $status, 'reference_number' => 'TW-TEST-' . $status,
        ]);
        foreach (['ana' => 'Economy', 'ben' => 'Economy', 'cara' => 'Aircon'] as $name => $class) {
            Passenger::create(['booking_id' => $booking->id, 'first_name' => $name, 'middle_name' => 'reyes', 'last_name' => 'cruz', 'birthdate' => '1990-01-01', 'gender' => 'Female', 'accommodation' => $class, 'discount_type' => 'Regular']);
        }

        return $booking->load('passengers');
    }

    public function test_seat_picker(): void
    {
        $this->seed();
        $this->withoutVite();
        $booking = $this->booking();
        [$ana, $ben, $cara] = $booking->passengers->all();
        $economy = Seat::where('schedule_id', $booking->schedule_id)->where('class', 'Economy')->orderBy('id')->get();
        $aircon = Seat::where('schedule_id', $booking->schedule_id)->where('class', 'Aircon')->orderBy('id')->get();
        $elsewhere = Seat::where('schedule_id', '!=', $booking->schedule_id)->where('class', 'Economy')->first();
        $claim = fn ($seat, $passenger) => ['calls' => [['method' => 'claim', 'params' => [$seat->id], 'path' => '']], 'updates' => ['passengerId' => $passenger->id]];

        // the real page: both decks, dearest class on top, opened on the first passenger's deck
        $html = $this->get(route('booking.seats', ['booking' => $booking->id, 'reference' => $booking->reference_number]))->assertOk()
            ->assertSeeLivewire('seat-picker')->assertSeeInOrder(['Upper deck', 'Aircon', 'Main deck', 'Economy'])
            ->assertSee('--deck: 1;', false)->assertSee('wire:poll.5s', false)->assertSee('Seat ' . $economy[0]->seat_number . ', available')->getContent();
        $this->assertSame($economy->count() + $aircon->count(), substr_count($html, 'data-state="available"') - 2, 'every seat of both classes is drawn (2 more in the legend)');

        $picker = Livewire::test(SeatPicker::class, ['bookingId' => $booking->id, 'reference' => $booking->reference_number])->assertSet('passengerId', $ana->id);

        // wrong class, another sailing, a passenger of another booking: all refused, nothing changes
        $picker->update(...$claim($aircon[0], $ana))->assertHasErrors('seat');
        $picker->update(...$claim($elsewhere, $ana))->assertHasErrors('seat');
        $other = $this->booking('Pending');
        $picker->update(...$claim($economy[0], $other->passengers[0]))->assertHasErrors('seat');
        $this->assertSame(0, Seat::where('seat_status', 'booked')->count());

        // claim: seat becomes "yours" with the passenger's number, and the next passenger is up
        $picker->update(...$claim($economy[0], $ana))->assertHasNoErrors()->assertSet('passengerId', $ben->id)
            ->assertSeeHtml('aria-label="Seat ' . $economy[0]->seat_number . ', yours, passenger 1"');
        $this->assertSame($economy[0]->id, $ana->fresh()->seat_id);

        // someone else takes a seat: the next poll draws it taken and a claim on it is refused
        $economy[1]->update(['seat_status' => 'booked']);
        $picker->call('$refresh')->assertSeeHtml('aria-label="Seat ' . $economy[1]->seat_number . ', taken"');
        $picker->update(...$claim($economy[1], $ben))->assertHasErrors('seat');
        $picker->update(...$claim($economy[0], $ben))->assertHasErrors('seat');
        $this->assertNull($ben->fresh()->seat_id);

        // picking the Aircon passenger opens on the upper deck
        $picker->set('passengerId', $cara->id)->assertSee('--deck: 0;', false);
        $picker->update(...$claim($aircon[3], $cara))->assertHasNoErrors();
        $picker->update(...$claim($economy[2], $ben))->assertHasNoErrors()->assertSee('All seats are chosen')->assertSee('Download e-ticket')->assertDontSee('wire:poll', false);

        // wrong reference in a fresh session: nothing shown, nothing claimable
        Passenger::whereKey($ben->id)->update(['seat_id' => null]);
        Seat::whereKey($economy[2]->id)->update(['seat_status' => 'available']);
        Livewire::test(SeatPicker::class, ['bookingId' => $booking->id, 'reference' => 'wrong'])
            ->assertSee('We could not confirm this booking is yours')->assertDontSee($booking->reference_number)
            ->update(...$claim($economy[2], $ben))->assertHasErrors('seat');
        $this->assertSame('available', $economy[2]->fresh()->seat_status);

        // not paid: the vessel is shown view-only and a claim is refused
        Livewire::test(SeatPicker::class, ['bookingId' => $other->id, 'reference' => $other->reference_number])
            ->assertSee('Seats can be chosen once this booking is paid')->assertSee('Upper deck')->assertDontSee('wire:poll', false)->assertDontSee('Confirm seat')
            ->update(...$claim($economy[2], $other->passengers[0]))->assertHasErrors('seat');
        $this->assertSame('available', $economy[2]->fresh()->seat_status);
    }

    public function test_seating_page_after_payment_and_asset_injection(): void
    {
        $this->seed();
        $this->withoutVite();
        $return = $this->booking();
        $return->update(['reference_number' => 'TW-TEST-RETURN']);
        $depart = $this->booking();

        // the page right after an online payment: one live vessel per leg, no reference needed in this session
        $this->withSession(['depart_book_id' => $depart->id, 'return_book_id' => $return->id])->get('/booking/online')->assertOk()
            ->assertSee('TW-TEST-Paid')->assertSee('TW-TEST-RETURN')->assertSee('Departure')->assertSee('Return')->assertSee('Deck plan of');

    }

    public function test_asset_injection_without_a_livewire_component(): void
    {
        // read-only on a page with no Livewire component: Alpine still arrives with Livewire's script
        \Illuminate\Support\Facades\Route::get('/tmp-ferry', fn () => Blade::render('<html><body><x-ferry-decks :decks="[[\'name\' => \'Main deck\', \'class\' => \'Economy\', \'seats\' => 8]]" /></body></html>'));
        $this->get('/tmp-ferry')->assertOk()->assertSee('data-update-uri', false)->assertSee('data-wide', false)->assertDontSee('Deck up');
    }

    public function test_read_only_decks(): void
    {
        $html = Blade::render('<x-ferry-decks :decks="$decks" />', ['decks' => [
            ['name' => 'Upper deck', 'class' => 'Aircon', 'seats' => 24],
            ['name' => 'Deck 2', 'class' => 'Tourist', 'seats' => 90],
            ['name' => 'Main deck', 'class' => 'Economy', 'seats' => 0],
        ]]);
        $this->assertSame(114, substr_count($html, 'class="ferry-seat"'));
        $this->assertSame(0, substr_count($html, '<button type="button" class="ferry-seat"'));
        $this->assertStringContainsString('--side: 3; --rows: 15', $html);
        $this->assertStringNotContainsString(' data-wide', $html); // 15 rows: too long to lie lengthwise
        $this->assertStringNotContainsString('allow !==', $html);
    }
}
