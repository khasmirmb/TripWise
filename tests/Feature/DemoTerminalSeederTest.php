<?php

namespace Tests\Feature;

use App\Http\Controllers\PaymentController;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\ContactPerson;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Database\Seeders\DemoTerminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoTerminalSeederTest extends TestCase
{
    use RefreshDatabase;

    private Booking $real;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00', 'Asia/Manila')->utc());
        $this->seed();
        // Five days on, so the first seeded sailings have departed and can have boarded passengers
        Carbon::setTestNow(now()->addDays(5));

        // A real customer's booking, which the demo must neither move nor sell over
        $sailing = Schedules::orderBy('departure_date')->orderBy('departure_time')->first();
        $seat = Seat::where('schedule_id', $sailing->id)->where('class', 'Economy')->orderBy('id')->first();
        $seat->update(['seat_status' => 'booked']);
        $payment = Payment::create(['payment_amount' => 200, 'depart_total' => 200, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0, 'payment_method' => 'Otc', 'payment_status' => 'Paid']);
        $contact = ContactPerson::create(['name' => 'Real Customer', 'phone' => '09170000000', 'email' => 'real@example.com', 'address' => 'Zamboanga City']);
        $this->real = Booking::create(['schedule_id' => $sailing->id, 'contact_person_id' => $contact->id, 'payment_id' => $payment->id, 'trip_type' => 'One Way', 'status' => 'Paid', 'reference_number' => 'REAL-booking']);
        $this->real->passengers()->create(['first_name' => 'Real', 'last_name' => 'Customer', 'birthdate' => '1990-01-01', 'gender' => 'Male', 'accommodation' => 'Economy', 'seat_id' => $seat->id, 'discount_type' => 'Regular']);
    }

    private function demo()
    {
        return Booking::whereHas('contactPerson', fn ($q) => $q->where('email', 'like', '%' . DemoTerminal::DOMAIN));
    }

    private function counts(): array
    {
        return [
            'bookings' => Booking::count(),
            'passengers' => Passenger::count(),
            'payments' => Payment::count(),
            'contacts' => ContactPerson::count(),
            'cargo' => BookingCargo::count(),
            'booked seats' => Seat::where('seat_status', 'booked')->count(),
        ];
    }

    public function test_it_fills_the_terminal_believably_without_overselling(): void
    {
        $this->seed(DemoTerminal::class);

        $demo = $this->demo()->with('passengers', 'payment', 'schedule')->get();
        $passengers = $demo->flatMap->passengers;

        $this->assertGreaterThan(100, $demo->count());
        $this->assertEqualsCanonicalizing(['Paid', 'Pending', 'Canceled'], $demo->pluck('status')->unique()->values()->all());
        $this->assertContains('Otc', $demo->pluck('payment.payment_method'));
        $this->assertNotEmpty($demo->pluck('payment.payment_method')->intersect(['Gcash', 'Paymaya', 'Grab_pay', 'Card']));
        $this->assertEmpty(array_diff(['Regular', 'Student', 'Senior', 'PWD'], $passengers->pluck('discount_type')->unique()->all()));
        $this->assertContains('Round Trip', $demo->pluck('trip_type'));
        $this->assertGreaterThan(50, $passengers->whereNotNull('seat_id')->count());
        $this->assertTrue(BookingCargo::whereIn('booking_id', $demo->modelKeys())->where('category', 'vehicle')->exists());
        $this->assertTrue(BookingCargo::whereIn('booking_id', $demo->modelKeys())->where('category', 'cargo')->exists());

        // Boarded only on sailings that have left, and only when paid
        $boarded = $passengers->whereNotNull('boarded_at');
        $this->assertNotEmpty($boarded);
        foreach ($boarded as $passenger) {
            $booking = $demo->find($passenger->booking_id);
            $this->assertSame('Paid', $booking->status);
            $this->assertTrue($booking->schedule->departsAt()->isPast());
        }

        // No pending booking on a sailing that already left, and all within the window
        foreach ($demo as $booking) {
            $this->assertFalse($booking->status === 'Pending' && $booking->schedule->departsAt()->isPast());
            $this->assertTrue($booking->schedule->departure_date >= now('Asia/Manila')->subDays(14)->toDateString());
            $this->assertTrue($booking->schedule->departure_date <= now('Asia/Manila')->addDays(7)->toDateString());
            $this->assertStringEndsWith(DemoTerminal::DOMAIN, $booking->contactPerson->email);
        }

        // Never oversold: booked seats plus unseated holding passengers fit every class; vehicles fit the deck
        $sailings = Schedules::with('ferries.fares')->get();
        $fills = [];
        foreach ($sailings as $sailing) {
            $taken = 0;
            foreach ($sailing->ferries->fares as $fare) {
                $used = Seat::where('schedule_id', $sailing->id)->where('class', $fare->type)->where('seat_status', 'booked')->count()
                    + Booking::holding()->where('schedule_id', $sailing->id)->join('passengers', 'passengers.booking_id', '=', 'bookings.id')
                        ->whereNull('passengers.seat_id')->where('passengers.accommodation', $fare->type)->count();
                $this->assertLessThanOrEqual($fare->seats, $used, "Sailing {$sailing->id} {$fare->type} is oversold");
                $taken += $used;
            }
            $this->assertLessThanOrEqual($sailing->ferries->vehicle_capacity, BookingCargo::vehiclesOn($sailing->id));
            if ($sailing->departure_date <= now('Asia/Manila')->addDays(7)->toDateString()) {
                $fills[] = $taken / $sailing->ferries->fares->sum('seats');
            }
        }
        $this->assertContains(0, array_map(fn ($f) => $f == 0 ? 0 : 1, $fills)); // some empty
        $this->assertNotEmpty(array_filter($fills, fn ($f) => $f >= 0.8)); // some nearly full

        // Every seat a passenger holds is booked, and no seat is held twice
        $held = Passenger::whereNotNull('seat_id')->pluck('seat_id');
        $this->assertSame($held->count(), $held->unique()->count());
        $this->assertSame(0, Seat::whereKey($held)->where('seat_status', '!=', 'booked')->count());

        // Each payment is what PaymentController would have charged for the same trip
        $totals = new \ReflectionMethod(PaymentController::class, 'totals');
        $controller = app(PaymentController::class);

        foreach ($demo->groupBy('payment_id') as $legs) {
            $legs = $legs->sortBy('id')->values();
            $payment = $legs[0]->payment;
            session()->flush();
            session([
                'dep_sched_id' => $legs[0]->schedule_id,
                'dep_sched_type' => $legs[0]->passengers[0]->accommodation,
                'ret_sched_id' => $legs[1]->schedule_id ?? null,
                'ret_sched_type' => isset($legs[1]) ? $legs[1]->passengers[0]->accommodation : null,
                'passengers' => $legs[0]->passengers->map(fn ($p) => ['classification' => $p->discount_type, 'firstname' => $p->first_name, 'lastname' => $p->last_name])->all(),
                'cargo' => $legs[0]->cargo->mapWithKeys(fn ($line) => [$line->cargo_rate_id => ['quantity' => $line->quantity, 'details' => $line->details]])->all(),
            ]);
            // Online a discount needs an ID that was matched
            foreach ($legs[0]->passengers as $i => $p) {
                $p->discount_type === 'Regular' || \App\Models\DiscountCheck::fake($i + 1, $p->discount_type, $p->first_name, $p->last_name);
            }
            // The trip as Schedules::chosen() hands it over: each leg with everyone's fare as `riders` (chosen() itself refuses departed sailings)
            $trip = [];
            foreach (['dep' => $legs[0], 'ret' => $legs[1] ?? null] as $key => $leg) {
                if ($leg) {
                    $trip[$key] = $leg->schedule->load('ferries.fares')->setRelation('riders', $leg->passengers->map(fn ($p) => $leg->schedule->ferries->fares->firstWhere('type', $p->accommodation)));
                }
            }
            $t = $totals->getNumberOfParameters() ? $totals->invoke($controller, $trip) : $totals->invoke($controller);
            $amount = $t['dep_total'] + $t['ret_total'] + $t['cargo_total'] - $t['totalDiscount'];
            $method = $payment->payment_method === 'Otc' ? 'counter' : strtolower($payment->payment_method);
            $service = PaymentGateway::serviceCharge($amount, $method);

            $this->assertEquals(round($amount + $service, 2), (float) $payment->payment_amount, "Payment {$payment->id}");
            $this->assertEquals(round($t['dep_total'], 2), (float) $payment->depart_total);
            $this->assertEquals(round($t['ret_total'], 2), (float) $payment->return_total);
            $this->assertEquals(round($t['totalDiscount'], 2), (float) $payment->discount_total);
            $this->assertEquals($service, (float) $payment->service_total);
            $this->assertSame($payment->payment_status, $legs[0]->status);
        }
    }

    public function test_a_rerun_replaces_only_its_own_rows_and_remove_takes_them_all_out(): void
    {
        $before = $this->counts();
        $realSeat = $this->real->passengers[0]->seat_id;

        $this->seed(DemoTerminal::class);
        $first = $this->counts();
        $this->seed(DemoTerminal::class);

        $this->assertSame($first, $this->counts(), 'A second run must not add copies');

        $this->assertGreaterThan(0, DemoTerminal::remove());
        $this->assertSame($before, $this->counts(), 'Removing must leave exactly what was there before');
        $this->assertSame(0, $this->demo()->count());

        $real = $this->real->fresh('passengers');
        $this->assertSame('Paid', $real->status);
        $this->assertSame($realSeat, $real->passengers[0]->seat_id);
        $this->assertSame('booked', Seat::find($realSeat)->seat_status);
    }
}
