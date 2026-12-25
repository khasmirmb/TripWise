<?php

namespace Tests\Feature;

use App\Livewire\BoardingList;
use App\Livewire\TicketScanner;
use App\Models\Booking;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\DiscountCheck;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class BoardingTest extends TestCase
{
    use RefreshDatabase;

    private Schedules $sailing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2027-03-10 07:00', 'Asia/Manila'));

        $this->actingAs(User::factory()->create(['type' => 3]));
        $this->sailing = $this->sailing('2027-03-10', '08:00');
    }

    private function sailing(string $date, string $time, string $status = 'In Progress'): Schedules
    {
        return Schedules::factory()->create([
            'ferry_id' => Ferries::factory()->create(['name' => 'MV Test ' . $time])->id,
            'departure_port' => 'Zamboanga Port', 'arrival_port' => 'Lamitan Port',
            'departure_date' => $date, 'arrival_date' => $date, 'departure_time' => $time, 'arrival_time' => '23:00',
            'schedule_status' => $status,
        ]);
    }

    private function ticket(?Schedules $sailing = null, string $status = 'Paid', array $names = ['Ana', 'Ben']): Booking
    {
        $payment = Payment::create([
            'payment_amount' => 400, 'depart_total' => 400, 'return_total' => 0, 'discount_total' => 0,
            'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => $status,
        ]);
        $contact = ContactPerson::create(['name' => 'Buyer', 'phone' => '09123456789', 'email' => 'buyer@example.com', 'address' => 'Zamboanga']);
        $booking = Booking::create([
            'schedule_id' => ($sailing ?? $this->sailing)->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id,
            'trip_type' => 'One Way', 'status' => $status, 'reference_number' => Booking::newReference(),
        ]);

        foreach ($names as $name) {
            $booking->passengers()->create([
                'first_name' => $name, 'last_name' => 'Cruz', 'birthdate' => '1950-01-01', 'gender' => 'Female',
                'accommodation' => 'Economy', 'discount_type' => $name === 'Ana' ? 'Senior' : 'Regular',
            ]);
        }

        return $booking;
    }

    private function scan(Booking $booking, ?Schedules $boarding = null)
    {
        return Livewire::withQueryParams(['sailing' => ($boarding ?? $this->sailing)->id])
            ->test(TicketScanner::class)->call('check', $booking->reference_number);
    }

    private function boarded(Booking $booking): int
    {
        return $booking->passengers()->whereNotNull('boarded_at')->count();
    }

    /** The answer is not "go", says why, and pressing Board anyway changes nothing. */
    private function assertRefused($scan, Booking $booking, string $key, string ...$says): void
    {
        $scan->assertViewHas('result', fn ($result) => $result['key'] === $key)->assertDontSeeHtml('wire:click="board"');

        foreach ($says as $text) {
            $scan->assertSee($text);
        }

        $scan->call('board');
        $this->assertSame(0, $this->boarded($booking));
    }

    public function test_the_gate_is_for_roles_that_scan(): void
    {
        $this->get(route('admin.scan'))->assertOk()->assertSee('Ready for the next ticket');
        $this->get(route('admin.boarding', ['sailing' => $this->sailing->id]))->assertOk()->assertSee('Print manifest');

        $this->actingAs(User::factory()->create(['type' => 6]));
        $this->get(route('admin.scan'))->assertForbidden();
        $this->get(route('admin.boarding'))->assertForbidden();
        Livewire::test(TicketScanner::class)->assertForbidden();
        Livewire::test(BoardingList::class)->assertForbidden();
    }

    public function test_the_next_departure_is_boarded_by_default(): void
    {
        $this->sailing('2027-03-10', '07:30', 'Canceled');
        $this->sailing('2027-03-10', '06:00');
        $this->sailing('2027-03-10', '14:00');

        Livewire::test(TicketScanner::class)->assertSet('sailingId', $this->sailing->id);
        Livewire::test(BoardingList::class)->assertSet('sailingId', $this->sailing->id)->assertSet('date', '2027-03-10');

        foreach ([999, 'abc', ['x']] as $junk) {
            Livewire::withQueryParams(['sailing' => $junk])->test(TicketScanner::class)->assertSet('sailingId', $this->sailing->id);
            Livewire::withQueryParams(['sailing' => $junk])->test(BoardingList::class)->assertSet('sailingId', $this->sailing->id);
        }
    }

    public function test_a_good_ticket_boards_everyone(): void
    {
        $booking = $this->ticket();
        $booking->cargo()->create(['cargo_rate_id' => CargoRate::create(['name' => 'Car / sedan', 'category' => 'vehicle', 'price' => 1500])->id,
            'name' => 'Car / sedan', 'category' => 'vehicle', 'unit_price' => 1500, 'quantity' => 1, 'details' => 'ABC 1234']);

        $this->scan($booking)
            ->assertViewHas('result', fn ($result) => $result['key'] === 'go')
            ->assertSee('Good to go')->assertSee('Ana')->assertSee('Ben')->assertSee('Senior citizen, check the ID')->assertSee('ABC 1234')
            ->assertSee('of 2 boarded')
            ->call('board')
            ->assertViewHas('result', fn ($result) => $result['key'] === 'done')
            ->assertViewHas('tally', fn ($tally) => $tally[$this->sailing->id]['Economy'] === ['total' => 2, 'boarded' => 2])
            ->call('next')->assertSee('Ready for the next ticket')->assertSee('Last on board')->assertSee('Ana Cruz');

        $this->assertSame(2, $this->boarded($booking));
    }

    public function test_an_id_that_staff_approved_is_not_asked_for_again(): void
    {
        $booking = $this->ticket();
        $check = DiscountCheck::fake(1, 'Senior', 'Ana', 'Cruz');
        $check->update(['passenger_id' => $booking->passengers->first()->id]);

        // 'matched' only means the scan found the name
        $this->scan($booking)->assertSee('Senior citizen, check the ID');

        $check->update(['state' => DiscountCheck::APPROVED]);
        $this->scan($booking)->assertSee('Senior citizen, ID checked')->assertDontSee('check the ID');
    }

    public function test_some_passengers_can_board_and_the_rest_later(): void
    {
        $booking = $this->ticket();
        [$ana, $ben] = $booking->passengers->all();

        $this->scan($booking)->set('picked', [(string) $ana->id])->call('board')->assertSee('1 on this ticket still to come');
        $this->assertNotNull($ana->fresh()->boarded_at);
        $this->assertNull($ben->fresh()->boarded_at);

        $this->scan($booking)->assertSet('picked', [$ben->id])->assertSee('1 of 2 still to board')->call('board');
        $this->assertSame(2, $this->boarded($booking));
    }

    public function test_passengers_of_another_ticket_cannot_be_slipped_in(): void
    {
        $other = $this->ticket();

        $this->scan($this->ticket())->set('picked', $other->passengers->pluck('id')->all())->call('board');

        $this->assertSame(0, $this->boarded($other));
    }

    public function test_a_second_scan_says_when_they_boarded(): void
    {
        $booking = $this->ticket();
        $this->scan($booking)->call('board');
        $first = $booking->passengers()->pluck('boarded_at', 'id');

        $this->travel(10)->minutes();
        $this->scan($booking)
            ->assertViewHas('result', fn ($result) => $result['key'] === 'boarded')
            ->assertSee('Already on board')->assertSee('used at 7:00 AM')
            ->call('board');

        $this->assertEquals($first, $booking->passengers()->pluck('boarded_at', 'id'));
    }

    public function test_two_gates_scanning_the_same_ticket_board_it_once(): void
    {
        $booking = $this->ticket();

        // Both gates see "Good to go" before either presses Board
        $gateA = $this->scan($booking)->assertSee('Good to go');
        $gateB = $this->scan($booking)->assertSee('Good to go');

        $gateA->call('board')->assertViewHas('result', fn ($result) => $result['key'] === 'done');
        $first = $booking->passengers()->pluck('boarded_at', 'id');

        $this->travel(5)->minutes();
        $gateB->call('board')->assertSet('justBoarded', [])->assertViewHas('result', fn ($result) => $result['key'] === 'boarded')->assertSee('used at 7:00 AM');

        $this->assertEquals($first, $booking->passengers()->pluck('boarded_at', 'id'));
    }

    public function test_boarding_never_overwrites_a_time_written_in_between(): void
    {
        $booking = $this->ticket();
        $gate = $this->scan($booking);
        $done = false;

        // Another gate gets in after this one has read who is waiting, just before it writes
        DB::listen(function ($query) use ($booking, &$done) {
            if (! $done && str_contains($query->sql, 'boarded_at') && str_starts_with($query->sql, 'select "id"')) {
                $done = true;
                DB::table('passengers')->where('booking_id', $booking->id)->update(['boarded_at' => '2027-03-09 22:00:00']);
            }
        });

        $gate->call('board')->assertSet('justBoarded', [])->assertSee('Already on board');

        $this->assertTrue($done);
        $this->assertSame(2, $booking->passengers()->where('boarded_at', '2027-03-09 22:00:00')->count());
    }

    public function test_unpaid_and_cancelled_tickets_are_refused(): void
    {
        $this->assertRefused($this->scan($pending = $this->ticket(status: 'Pending')), $pending, 'unpaid', 'Not paid', 'ticket counter');
        $this->assertRefused($this->scan($canceled = $this->ticket(status: 'Canceled')), $canceled, 'unpaid', 'Not valid');

        $refund = $this->ticket(status: 'Canceled');
        $refund->payment->update(['payment_status' => Payment::REFUND_DUE]);
        $this->assertRefused($this->scan($refund), $refund, 'refund', 'Not valid', 'has to be refunded');
    }

    public function test_a_reference_retyped_from_paper_is_found(): void
    {
        $booking = $this->ticket();

        Livewire::test(TicketScanner::class)
            ->call('check', ' ' . strtoupper(str_replace('-', ' ', $booking->reference_number)))
            ->assertSet('bookingId', $booking->id)->assertSee('Good to go');
    }

    public function test_a_ticket_for_another_sailing_or_day_is_refused(): void
    {
        $later = $this->ticket($this->sailing('2027-03-10', '14:00'));
        $this->assertRefused($this->scan($later), $later, 'wrong-sailing', 'Wrong sailing', '2:00 PM');

        $tomorrow = $this->ticket($next = $this->sailing('2027-03-11', '08:00'));
        $this->assertRefused($this->scan($tomorrow), $tomorrow, 'other-day', 'Wrong day', 'Thursday, March 11, 2027');

        // Choosing tomorrow's sailing does not open its gate today
        $this->assertRefused($this->scan($tomorrow, $next), $tomorrow, 'other-day', 'Wrong day');
    }

    public function test_choosing_the_right_sailing_judges_the_ticket_again(): void
    {
        $booking = $this->ticket($later = $this->sailing('2027-03-10', '14:00'));

        $this->scan($booking)->assertSee('Wrong sailing')->call('choose', $later->id)->assertSee('Good to go')->call('board');

        $this->assertSame(2, $this->boarded($booking));
    }

    public function test_departed_and_cancelled_sailings_are_refused(): void
    {
        $gone = $this->ticket($left = $this->sailing('2027-03-10', '06:00'));
        $this->assertRefused($this->scan($gone, $left), $gone, 'departed', 'Sailing has left', '6:00 AM');

        $stopped = $this->ticket($off = $this->sailing('2027-03-10', '09:00', 'Canceled'));
        $this->assertRefused($this->scan($stopped, $off), $stopped, 'cancelled', 'Sailing cancelled');

        // The ferry leaves while the ticket is on screen
        $gate = $this->scan($late = $this->ticket())->assertSee('Good to go');
        $this->travelTo(Carbon::parse('2027-03-10 08:01', 'Asia/Manila'));
        $gate->call('board')->assertSee('Sailing has left');
        $this->assertSame(0, $this->boarded($late));
    }

    public function test_an_unknown_reference_is_not_found(): void
    {
        Livewire::test(TicketScanner::class)->call('check', ' nope ')
            ->assertSet('checked', 'nope')->assertViewHas('result', fn ($result) => $result['key'] === 'not-found')
            ->call('board')->assertSee('Not found');
    }

    public function test_the_scan_form_works_as_a_plain_form_and_keeps_the_reference_out_of_the_address(): void
    {
        $booking = $this->ticket();

        $this->post(route('admin.check.booking'), ['reference' => " {$booking->reference_number} "])->assertRedirect(route('admin.scan'));
        $this->get(route('admin.scan'))->assertSee('Good to go')->assertSee('Ana');
    }

    public function test_the_list_shows_paid_passengers_of_one_sailing_and_filters_them(): void
    {
        $this->scan($this->ticket(names: ['Ana']))->call('board');
        $this->ticket(names: ['Ben']);
        $this->ticket(status: 'Pending', names: ['Unpaid']);
        $this->ticket($later = $this->sailing('2027-03-10', '14:00'), names: ['Later']);

        $names = fn ($component) => $component->viewData('classes')->flatten()->pluck('first_name')->all();
        $list = Livewire::withQueryParams(['sailing' => $this->sailing->id])->test(BoardingList::class);

        $this->assertSame(['Ana', 'Ben'], $names($list));
        $this->assertSame(['Ana'], $names($list->set('show', 'boarded')));
        $this->assertSame(['Ben'], $names($list->set('show', 'waiting')));
        $this->assertSame([], $names($list->set('search', 'ana')));
        $this->assertSame(['Ana'], $names($list->set('show', '')));

        // The paper manifest ignores the filter
        $this->assertSame(['Ana', 'Ben'], $list->viewData('everyone')->pluck('first_name')->all());

        $this->assertSame(['Later'], $names($list->call('choose', $later->id)));
    }

    public function test_another_day_can_be_opened(): void
    {
        $next = $this->sailing('2027-03-11', '08:00');

        Livewire::test(BoardingList::class)
            ->set('date', '2027-03-11')->assertSet('sailingId', $next->id)
            ->set('date', '2027-05-01')->assertSet('sailingId', null)->assertSee('No sailings on this day')
            ->set('date', 'rubbish')->assertSet('date', '2027-03-10');
    }

    public function test_boarding_can_be_undone_only_before_departure_and_only_on_that_sailing(): void
    {
        $booking = $this->ticket();
        $this->scan($booking)->call('board');
        [$ana, $ben] = $booking->passengers->all();
        $other = $this->sailing('2027-03-10', '14:00');

        Livewire::withQueryParams(['sailing' => $other->id])->test(BoardingList::class)->call('undo', $ana->id);
        $this->assertSame(2, $this->boarded($booking));

        $list = Livewire::withQueryParams(['sailing' => $this->sailing->id])->test(BoardingList::class)->call('undo', $ana->id)->assertHasNoErrors();
        $this->assertNull($ana->fresh()->boarded_at);

        $this->travelTo(Carbon::parse('2027-03-10 08:01', 'Asia/Manila'));
        $list->call('undo', $ben->id)->assertHasErrors('undo');
        $this->assertNotNull($ben->fresh()->boarded_at);
    }

    /** Own process, because Passenger::tracksBoarding() remembers a "yes" for the rest of a process. */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_tickets_can_be_checked_before_the_boarding_migration_has_run(): void
    {
        DB::statement('alter table passengers drop column boarded_at');
        $booking = $this->ticket();

        $this->assertFalse(Passenger::tracksBoarding());

        $this->scan($booking)->assertSee('Good to go')->assertSee('Ana')->assertSee('boarding cannot be recorded yet')
            ->assertDontSeeHtml('wire:click="board"')->call('board')->assertSee('Good to go');

        Livewire::test(BoardingList::class)->assertSee('Ana')->assertSee('boarding cannot be recorded yet')
            ->call('undo', $booking->passengers->first()->id)->assertHasNoErrors();
        $this->get(route('admin.scan'))->assertOk();
    }
}
