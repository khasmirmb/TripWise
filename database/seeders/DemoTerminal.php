<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Seat;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Demo bookings on the EXISTING sailings of the past 14 and next 7 days, so the back office has
 * something to show: `php artisan db:seed --class=DemoTerminal`. Every contact email ends in
 * DOMAIN; a re-run first removes those rows (and only those) and seeds them again.
 * To take them out for good: `php artisan tinker --execute="Database\Seeders\DemoTerminal::remove()"`.
 */
class DemoTerminal extends Seeder
{
    const DOMAIN = '@demo.example.com';

    private const SEED = 20261225;

    // Share of a sailing's seats to fill, by the sailing's place in the list: uneven on purpose
    private const FILL = [0.92, 0.15, 0.6, 0.0, 0.8, 0.35, 0.98, 0.5, 0.25, 0.7, 0.0, 0.85, 0.45, 0.1];

    private const MEN = ['Jose', 'Juan', 'Mark', 'John Paul', 'Christian', 'Rommel', 'Ramon', 'Abdul', 'Nasser', 'Arnel', 'Jericho', 'Dennis', 'Rogelio', 'Kevin', 'Ali', 'Fernando', 'Jun', 'Ronaldo', 'Hassan', 'Michael'];
    private const WOMEN = ['Maria', 'Ana', 'Kristine', 'Jasmine', 'Angelica', 'Rosario', 'Fatima', 'Nur-Aina', 'Lourdes', 'Mary Grace', 'Princess', 'Jocelyn', 'Aisha', 'Erlinda', 'Camille', 'Rowena', 'Sitti', 'Marites', 'Joy', 'Nicole'];
    private const SURNAMES = ['Santos', 'Reyes', 'Cruz', 'Bautista', 'Garcia', 'Mendoza', 'Torres', 'Fernandez', 'Ramos', 'Villanueva', 'Abubakar', 'Hassan', 'Jaafar', 'Tan', 'Lim', 'Delos Santos', 'Aquino', 'Castillo', 'Navarro', 'Salazar', 'Alonto', 'Sali', 'Francisco', 'Enriquez'];
    private const PLACES = ['Tetuan, Zamboanga City', 'Sta. Maria, Zamboanga City', 'Guiwan, Zamboanga City', 'Putik, Zamboanga City', 'Canelar, Zamboanga City', 'Sunrise, Isabela City', 'Kumalarang, Isabela City', 'Maganda, Lamitan City', 'Bulingan, Lamitan City', 'Walled City, Jolo', 'San Raymundo, Jolo'];
    private const GOODS = ['Rice', 'Dried fish', 'Balikbayan box', 'Fruit', 'Household goods', 'School supplies'];

    private array $left = [];   // [sailing id][class] => seats still for sale
    private array $free = [];   // [sailing id][class] => ids of seats nobody holds
    private array $added = [];  // [sailing id] => demo passengers holding a place
    private int $seq = 0;

    public function run(): void
    {
        mt_srand(self::SEED);

        Model::unguarded(fn () => DB::transaction(function () {
            self::remove();
            $this->fill();
        }));
    }

    /** Deletes every demo row (and frees the seats they held). Returns how many bookings went. */
    public static function remove(): int
    {
        return DB::transaction(function () {
            $contacts = fn () => ContactPerson::select('id')->where('email', 'like', '%' . self::DOMAIN);
            $bookings = fn () => Booking::select('id')->whereIn('contact_person_id', $contacts());
            $paymentIds = Booking::whereIn('contact_person_id', $contacts())->distinct()->pluck('payment_id');
            $count = $bookings()->count();

            Seat::whereIn('id', Passenger::select('seat_id')->whereIn('booking_id', $bookings())->whereNotNull('seat_id'))
                ->update(['seat_status' => 'available']);
            Passenger::whereIn('booking_id', $bookings())->delete();

            if (CargoRate::ready()) {
                BookingCargo::whereIn('booking_id', $bookings())->delete();
            }

            Booking::whereIn('contact_person_id', $contacts())->delete();

            // A payment is ours only if no booking of anyone else's still points at it
            $payments = Payment::whereKey($paymentIds)->whereDoesntHave('bookings')->pluck('id');

            if (Schema::hasTable('payment_events')) {
                DB::table('payment_events')->whereIn('payment_id', $payments)->delete();
            }

            Payment::whereKey($payments)->delete();
            ContactPerson::where('email', 'like', '%' . self::DOMAIN)->delete();

            return $count;
        });
    }

    private function fill(): void
    {
        $today = Carbon::today('Asia/Manila');

        $sailings = Schedules::with('ferries.fares')
            ->whereBetween('departure_date', [$today->copy()->subDays(14)->toDateString(), $today->copy()->addDays(7)->toDateString()])
            ->whereIn('schedule_status', ['In Progress', 'Completed'])
            ->orderBy('departure_date')->orderBy('departure_time')->orderBy('id')
            ->get();

        if ($sailings->isEmpty()) {
            return;
        }

        // Start from what real bookings already hold, so the demo can never oversell a sailing
        $this->left = Schedules::seatsLeft($sailings);

        Seat::whereIn('schedule_id', $sailings->modelKeys())
            ->where('seat_status', 'available')
            ->whereNotIn('id', Passenger::select('seat_id')->whereNotNull('seat_id'))
            ->orderBy('id')
            ->get(['id', 'schedule_id', 'class'])
            ->each(function ($seat) {
                $this->free[$seat->schedule_id][$seat->class][] = $seat->id;
            });

        $rates = CargoRate::ready() ? CargoRate::where('is_active', true)->get()->groupBy('category') : collect();

        foreach ($sailings->values() as $i => $sailing) {
            $target = (int) round($sailing->ferries->fares->sum('seats') * self::FILL[$i % count(self::FILL)]);

            for ($tries = 0; $tries < 80 && ($this->added[$sailing->id] ?? 0) < $target; $tries++) {
                if (! $this->book($sailing, $sailings, $rates)) {
                    break; // full
                }
            }
        }
    }

    /** One customer's booking (both legs of a round trip). False when the sailing has no seat left. */
    private function book(Schedules $sailing, Collection $sailings, Collection $rates): bool
    {
        $now = now();
        $past = ! $sailing->departsAt()->isFuture();
        $status = $this->pick($past ? ['Paid' => 88, 'Canceled' => 12] : ['Paid' => 68, 'Pending' => 18, 'Canceled' => 14]);
        $holds = $status !== 'Canceled';

        $types = $sailing->ferries->fares->pluck('type')->all();
        $class = in_array('Economy', $types) && mt_rand(1, 100) <= 65 ? 'Economy' : $this->any($types);
        $left = $this->left[$sailing->id] ?? [];

        if ($holds && ($left[$class] ?? 0) < 1) {
            arsort($left);
            $class = array_key_first($left);

            if (! $class || $left[$class] < 1) {
                return false;
            }
        }

        $n = $this->pick([1 => 35, 2 => 30, 3 => 15, 4 => 12, 5 => 8]);
        $n = $holds ? min($n, $this->left[$sailing->id][$class]) : $n;

        // Round trip: the same vessel back on the reverse route within three days
        $back = null;

        if (mt_rand(1, 100) <= 25) {
            $options = $sailings->filter(fn ($r) => $r->ferry_id == $sailing->ferry_id
                && $r->departure_port === $sailing->arrival_port && $r->arrival_port === $sailing->departure_port
                && $r->departsAt()->gt($sailing->departsAt()) && $r->departsAt()->lte($sailing->departsAt()->addDays(3))
                && (! $holds || ($this->left[$r->id][$class] ?? 0) >= $n))->values();
            $back = $options->isEmpty() ? null : $options[mt_rand(0, $options->count() - 1)];
        }

        $legs = array_filter([$sailing, $back]);

        // Vehicles and cargo, priced by CargoRate::priced exactly like a customer's selection
        $selection = [];

        if ($rates->isNotEmpty() && mt_rand(1, 100) <= 22) {
            if ($rates->has('vehicle') && mt_rand(1, 100) <= 55) {
                $selection[$this->any($rates['vehicle']->all())->id] = ['quantity' => 1, 'details' => $this->plate()];
            }
            if ($rates->has('cargo') && (! $selection || mt_rand(1, 100) <= 40)) {
                $selection[$this->any($rates['cargo']->all())->id] = ['quantity' => mt_rand(1, 3), 'details' => $this->any(self::GOODS)];
            }
        }

        $cargo = CargoRate::priced($selection);

        if ($holds && $cargo->isNotEmpty() && collect($legs)->contains(fn ($leg) => BookingCargo::doesNotFit(BookingCargo::room(collect([$leg]))[$leg->id], $cargo))) {
            $cargo = collect();
        }

        $method = $status === 'Pending'
            ? (mt_rand(1, 100) <= 75 ? 'counter' : $this->any(PaymentGateway::METHODS))
            : $this->pick(['counter' => 35, 'gcash' => 30, 'paymaya' => 15, 'grab_pay' => 8, 'card' => 12]);

        // When it was booked: a counter hold lasts 24 h, an online one 30 min
        if ($status === 'Pending') {
            $created = $now->copy()->subMinutes($method === 'counter' ? mt_rand(30, 20 * 60) : mt_rand(3, 25));
        } else {
            $created = $sailing->departsAt()->subMinutes(mt_rand(120, 10 * 24 * 60))->setTimezone(config('app.timezone'));
            $created = $created->lt($now) ? $created : $now->copy()->subMinutes(mt_rand(5, 180));
        }

        $party = $this->party($n);

        // The amounts as PaymentController::totals() and paymentProcess() compute them
        $fare = fn ($leg) => $leg ? (float) $leg->ferries->fares->firstWhere('type', $class)->price : 0.0;
        $depart = $fare($sailing);
        $return = $fare($back);
        $depTotal = $depart * $n;
        $retTotal = $return * $n;
        $cargoTotal = $cargo->sum('total') * ($back ? 2 : 1);
        $discount = collect($party)->sum(fn ($p) => Passenger::discountOn($p['discount_type'], $depart) + Passenger::discountOn($p['discount_type'], $return));
        $amount = $depTotal + $retTotal + $cargoTotal - $discount;
        $service = PaymentGateway::serviceCharge($amount, $method);

        $this->seq++;
        $online = $method !== 'counter';
        $gatewayId = $status === 'Paid' && $online ? sprintf('pay_demo_%05d', $this->seq) : null;

        $payment = Payment::create([
            'payment_amount' => $amount + $service,
            'depart_total' => $depTotal,
            'return_total' => $retTotal,
            'discount_total' => $discount,
            'service_total' => $service,
            'payment_date' => $status === 'Paid' ? $created->copy()->timezone('Asia/Manila')->toDateString() : null,
            'payment_method' => $online ? ucfirst($method) : 'Otc',
            'payment_status' => $status,
            'paymongo_id' => $gatewayId,
            'created_at' => $created,
            'updated_at' => $created,
        ]);

        if ($gatewayId && Schema::hasTable('payment_events')) {
            DB::table('payment_events')->insert([
                'gateway_payment_id' => $gatewayId,
                'payment_id' => $payment->id,
                'type' => 'booking',
                'amount' => $payment->payment_amount,
                'created_at' => $created,
                'updated_at' => $created,
            ]);
        }

        $lead = $party[0];
        $contact = ContactPerson::create([
            'name' => "{$lead['first_name']} {$lead['last_name']}",
            'phone' => $this->any(['0917', '0918', '0927', '0995']) . '000' . sprintf('%04d', $this->seq % 10000),
            'email' => Str::slug("{$lead['first_name']} {$lead['last_name']}", '.') . ".{$this->seq}" . self::DOMAIN,
            'address' => $this->any(self::PLACES),
            'created_at' => $created,
            'updated_at' => $created,
        ]);

        $boarding = Passenger::tracksBoarding();

        foreach ($legs as $leg) {
            $booking = Booking::create([
                'schedule_id' => $leg->id,
                'contact_person_id' => $contact->id,
                'payment_id' => $payment->id,
                'trip_type' => $back ? 'Round Trip' : 'One Way',
                'status' => $status,
                'reference_number' => Booking::newReference(),
                'created_at' => $created,
                'updated_at' => $created,
            ]);

            // Many paid parties already picked their seats; the rest are counted by seatsLeft as unseated
            $seats = [];

            if ($status === 'Paid' && mt_rand(1, 100) <= 75 && count($this->free[$leg->id][$class] ?? []) >= $n) {
                $seats = array_splice($this->free[$leg->id][$class], 0, $n);
                Seat::whereKey($seats)->update(['seat_status' => 'booked']);
            }

            $departed = ! $leg->departsAt()->isFuture();

            foreach ($party as $k => $person) {
                $booking->passengers()->create($person + [
                    'accommodation' => $class,
                    'seat_id' => $seats[$k] ?? null,
                    'created_at' => $created,
                    'updated_at' => $created,
                ] + ($boarding && $status === 'Paid' && $departed && mt_rand(1, 100) <= 85
                    ? ['boarded_at' => $leg->departsAt()->subMinutes(mt_rand(10, 50))->setTimezone(config('app.timezone'))]
                    : []));
            }

            if ($cargo->isNotEmpty()) {
                $booking->cargo()->createMany($cargo->toArray());
            }

            if ($holds) {
                $this->left[$leg->id][$class] -= $n;
                $this->added[$leg->id] = ($this->added[$leg->id] ?? 0) + $n;
            }
        }

        return true;
    }

    /** $n travellers, mostly one family; the first one is the contact person. */
    private function party(int $n): array
    {
        $family = $this->any(self::SURNAMES);
        $party = [];

        for ($k = 0; $k < $n; $k++) {
            $male = mt_rand(0, 1) === 1;
            $discount = $this->pick(['Regular' => 76, 'Student' => 11, 'Senior' => 9, 'PWD' => 4]);
            $age = match ($discount) {
                'Senior' => mt_rand(60, 82),
                'Student' => $k === 0 ? mt_rand(18, 22) : mt_rand(12, 22),
                default => $k === 0 ? mt_rand(23, 58) : mt_rand(3, 55),
            };

            $party[] = [
                'first_name' => $this->any($male ? self::MEN : self::WOMEN),
                'middle_name' => $this->any(self::SURNAMES),
                'last_name' => $k === 0 || mt_rand(1, 100) <= 70 ? $family : $this->any(self::SURNAMES),
                'gender' => $male ? 'Male' : 'Female',
                'birthdate' => Carbon::today('Asia/Manila')->subYears($age)->subDays(mt_rand(0, 364))->toDateString(),
                'discount_type' => $discount,
            ];
        }

        return $party;
    }

    private function plate(): string
    {
        $letters = 'ABCDEFGHJKLMNPRSTUVWXYZ';

        return $letters[mt_rand(0, 22)] . $letters[mt_rand(0, 22)] . $letters[mt_rand(0, 22)] . ' ' . mt_rand(1000, 9999);
    }

    private function any(array $list)
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    /** A key of [key => weight], drawn by weight. */
    private function pick(array $weights)
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $key => $weight) {
            if (($roll -= $weight) <= 0) {
                return $key;
            }
        }
    }
}
