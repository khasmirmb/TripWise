<?php

namespace Tests\Feature;

use App\Livewire\NextSailings;
use App\Livewire\TicketScanner;
use App\Models\Booking;
use App\Models\ContactPerson;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Ports;
use App\Models\Schedules;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TripTimelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('09:00');
    }

    private function at(string $time, string $date = '2026-12-25'): void
    {
        Carbon::setTestNow(Carbon::parse("$date $time", 'Asia/Manila'));
    }

    private function sailing(string $time = '17:00', array $with = []): Schedules
    {
        return Schedules::factory()->create($with + [
            'departure_date' => '2026-12-25', 'arrival_date' => '2026-12-25', 'departure_time' => $time, 'arrival_time' => '23:00', 'schedule_status' => 'In Progress',
        ]);
    }

    private function times(Schedules $sailing): array
    {
        return array_map(fn ($time) => $time->format('H:i'), $sailing->timeline());
    }

    private function onTicket(Schedules $sailing): Booking
    {
        $payment = Payment::create([
            'payment_amount' => 400, 'depart_total' => 400, 'return_total' => 0, 'discount_total' => 0,
            'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => 'Paid',
        ]);
        $contact = ContactPerson::create(['name' => 'Buyer', 'phone' => '09123456789', 'email' => 'buyer@example.com', 'address' => 'Zamboanga']);
        $booking = Booking::create([
            'schedule_id' => $sailing->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id,
            'trip_type' => 'One Way', 'status' => 'Paid', 'reference_number' => Booking::newReference(),
        ]);
        $booking->passengers()->create([
            'first_name' => 'Ana', 'last_name' => 'Cruz', 'birthdate' => '1990-01-01', 'gender' => 'Female', 'accommodation' => 'Economy', 'discount_type' => 'Regular',
        ]);

        return $booking;
    }

    public function test_a_five_o_clock_sailing_counts_its_steps_back_from_departure(): void
    {
        $sailing = $this->sailing();

        $this->assertSame(['checkin' => '14:00', 'arrive' => '15:00', 'boarding' => '16:00', 'closes' => '16:45', 'departs' => '17:00'], $this->times($sailing));
        $this->assertSame('3:00 PM', $sailing->stepTime('arrive'));

        $this->blade('<x-trip-timeline :sailing="$sailing" />', compact('sailing'))
            ->assertSeeInOrder(['Check-in opens in 5 h', 'Be at the port by', '3:00 PM', 'Boarding', '4:00 to 4:45 PM', 'Wait on board', 'Leaves', '5:00 PM']);
    }

    public function test_the_stage_changes_exactly_at_each_step(): void
    {
        $sailing = $this->sailing();

        foreach ([
            '13:59:59' => 'Scheduled', '14:00' => 'Check-in open', '15:59:59' => 'Check-in open', '16:00' => 'Boarding', '16:44:59' => 'Boarding',
            '16:45' => 'Boarding closed', '16:59:59' => 'Boarding closed', '17:00' => 'Departed',
        ] as $time => $stage) {
            $this->assertSame($stage, $sailing->stage(Carbon::parse("2026-12-25 $time", 'Asia/Manila')), $time);
        }

        $this->at('16:35');
        $this->blade('<x-trip-timeline :sailing="$sailing" compact />', compact('sailing'))->assertSeeInOrder(['Boarding', 'Boarding closes in 10 min']);

        $this->assertSame('Canceled', $this->sailing('17:00', ['schedule_status' => 'Canceled'])->stage());
        $this->assertSame('Departed', $this->sailing('17:00', ['schedule_status' => 'Completed'])->stage());
    }

    public function test_a_sailing_at_one_in_the_morning_starts_the_day_before(): void
    {
        $sailing = $this->sailing('01:00', ['departure_date' => '2026-12-26', 'arrival_date' => '2026-12-26']);

        $this->assertSame('2026-12-25 22:00', $sailing->timeline()['checkin']->format('Y-m-d H:i'));
        $this->assertSame('11:00 PM on Fri, Dec 25', $sailing->stepTime('arrive'));
        $this->assertSame('12:00 AM', $sailing->stepTime('boarding'));

        $this->blade('<x-trip-timeline :sailing="$sailing" />', compact('sailing'))->assertSeeInOrder(['11:00 PM', 'Fri, Dec 25', '1:00 AM', 'Sat, Dec 26']);
    }

    public function test_the_settings_and_the_port_move_the_steps(): void
    {
        Setting::put(['checkin_opens_minutes' => 240, 'arrive_minutes' => 90, 'boarding_opens_minutes' => 45, 'boarding_closes_minutes' => 0]);
        $sailing = $this->sailing();

        $this->assertSame(['checkin' => '13:00', 'arrive' => '15:30', 'boarding' => '16:15', 'closes' => '17:00', 'departs' => '17:00'], $this->times($sailing));
        $this->blade('<x-trip-timeline :sailing="$sailing" />', compact('sailing'))->assertDontSee('Wait on board');

        // The port's own check-in wins, and nobody is called there before it opens
        Ports::create(['name' => $sailing->departure_port, 'location' => 'Here', 'checkin_minutes' => 60]);
        app()->forgetScopedInstances();

        $this->assertSame(['checkin' => '16:00', 'arrive' => '16:00', 'boarding' => '16:15'], array_slice($this->times($sailing), 0, 3));
    }

    public function test_settings_in_an_order_that_makes_no_sense_are_refused(): void
    {
        $this->actingAs(User::factory()->create(['type' => 1]));
        $good = ['checkin_opens_minutes' => 180, 'arrive_minutes' => 120, 'boarding_opens_minutes' => 60, 'boarding_closes_minutes' => 15];

        foreach ([
            'arrive_minutes' => ['arrive_minutes' => 200],
            'boarding_opens_minutes' => ['boarding_opens_minutes' => 130],
            'boarding_closes_minutes' => ['boarding_closes_minutes' => 60],
        ] as $field => $wrong) {
            $this->post(route('admin.settings.save', 'terminal'), $wrong + $good)->assertSessionHasErrors($field);
        }

        // A field put back to its default still has to fit the others
        $this->post(route('admin.settings.save', 'terminal'), ['checkin_opens_minutes' => 90, 'reset' => ['arrive_minutes']] + $good)->assertSessionHasErrors('arrive_minutes');
        $this->assertSame(180, Setting::get('checkin_opens_minutes'));

        $this->post(route('admin.settings.save', 'terminal'), ['arrive_minutes' => 180] + $good)->assertSessionHasNoErrors();
        $this->assertSame(180, Setting::get('arrive_minutes'));
    }

    public function test_the_plan_of_new_sailings_names_the_terminal_times(): void
    {
        $ferry = Ferries::factory()->create();
        [$from, $to] = [Ports::create(['name' => 'Here Port', 'location' => 'Here']), Ports::create(['name' => 'There Port', 'location' => 'There'])];
        $from->routes()->attach($to->id, ['crossing_minutes' => 90, 'is_active' => true]);
        $plan = fn (string $leaves, string $lands) => $this->getJson(route('admin.schedule.ferry-info', [
            'origin' => 'Here Port', 'destination' => 'There Port', 'vessel' => $ferry->id, 'start_date' => '2026-12-28', 'departure_time' => $leaves, 'arrival_time' => $lands,
        ]))->assertOk()->json('terminal');

        $this->actingAs(User::factory()->create(['type' => 1]));

        $this->assertSame('Passengers are at the port by 3:00 PM. Boarding is from 4:00 PM to 4:45 PM.', $plan('17:00', '18:30'));
        $this->assertSame('Passengers are at the port by 11:00 PM the day before. Boarding is from 12:00 AM to 12:45 AM.', $plan('01:00', '02:30'));
    }

    public function test_the_public_board_names_the_stage(): void
    {
        $this->sailing();

        foreach (['15:30' => 'Check-in open', '16:30' => 'Boarding', '16:50' => 'Boarding closed'] as $time => $stage) {
            $this->at($time);
            Livewire::test(NextSailings::class)->assertSee(">$stage</span>", false);
        }
    }

    public function test_a_ferry_just_after_midnight_boards_the_evening_before(): void
    {
        $sailing = $this->sailing('00:30', ['departure_date' => '2026-12-26', 'arrival_date' => '2026-12-26']);
        $this->actingAs(User::factory()->create(['type' => 3]));
        $scan = fn () => Livewire::test(TicketScanner::class)->call('choose', $sailing->id)->call('check', $this->onTicket($sailing)->reference_number);

        $this->at('23:45');
        $scan()->assertSee('Good to go')->assertDontSee('Boarding starts at');

        $this->at('12:00');
        $scan()->assertSee('Wrong day');
    }

    public function test_the_scanner_warns_outside_boarding_hours_but_lets_the_officer_decide(): void
    {
        $sailing = $this->sailing();
        $this->actingAs(User::factory()->create(['type' => 3]));
        $scan = fn () => Livewire::test(TicketScanner::class)->call('choose', $sailing->id)->call('check', $this->onTicket($sailing)->reference_number);

        $this->at('15:00');
        $scan()->assertSee('Good to go')->assertSee('Boarding starts at 4:00 PM')->call('board')->assertSee('On board');
        $this->assertSame(1, Passenger::whereNotNull('boarded_at')->count());

        $this->at('16:20');
        $scan()->assertSee('Good to go')->assertDontSee('Boarding starts at')->assertDontSee('Boarding closed at');

        $this->at('16:50');
        $scan()->assertSee('Good to go')->assertSee('Boarding closed at 4:45 PM')->call('board')->assertSee('On board');
        $this->assertSame(2, Passenger::whereNotNull('boarded_at')->count());

        $this->at('17:05');
        $scan()->assertSee('Sailing has left')->call('board');
        $this->assertSame(2, Passenger::whereNotNull('boarded_at')->count());
    }
}
