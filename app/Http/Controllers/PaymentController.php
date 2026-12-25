<?php

namespace App\Http\Controllers;

use App\Mail\BookingConfirmation;
use App\Mail\ReturnBookingConfirmation;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\DiscountCheck;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Setting;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    private const EXPIRED = 'Your booking session has expired. Please search for your trip again.';

    /**
     * Validate the passenger form and show the payment page.
     */
    public function payment(Request $request)
    {
        $passengerCount = session('passenger');

        if (! $passengerCount) {
            return redirect()->route('booking.search.show')->with('error', self::EXPIRED);
        }

        // Coming back from a cancelled checkout is a GET: show the summary again.
        if ($request->isMethod('get')) {
            return $this->detailsComplete() ? $this->summary() : redirect()->route('booking.passenger.show');
        }

        $today = Carbon::today('Asia/Manila')->toDateString();
        $rules = [
            'contact-person' => 'required|string|max:255',
            'phone' => 'required|regex:/^09\d{9}$/',
            'email' => 'required|email|max:255',
            'confirm-email' => 'required|email|same:email',
            'address' => 'required|string|max:255',
        ];
        $attributes = [];
        // The form says only which fare type a passenger claims, one each: totals() sets the price, the port checks the ID
        $fareTypes = ['Regular', ...array_keys(array_filter(Passenger::discounts()))];

        for ($x = 1; $x <= $passengerCount; $x++) {
            $rules["fare_type{$x}"] = ['nullable', 'string', Rule::in($fareTypes)];
            $rules["firstname{$x}"] = 'required|string|max:255';
            $rules["middlename{$x}"] = 'nullable|string|max:255';
            $rules["lastname{$x}"] = 'required|string|max:255';
            $rules["gender{$x}"] = ['required', Rule::in(['Male', 'Female'])];
            $rules["birthday{$x}"] = "required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:$today";

            // Messages then read "The first name for passenger 2 field is required."
            foreach (['firstname' => 'first name', 'middlename' => 'middle name', 'lastname' => 'last name', 'gender' => 'gender', 'birthday' => 'date of birth', 'fare_type' => 'fare type'] as $field => $label) {
                $attributes["{$field}{$x}"] = "{$label} for passenger {$x}";
            }
        }

        // A leg with mixed classes also asks who sits where. The counts were chosen with the sailing and stay as they are.
        $mixed = array_filter(is_array($trip = Schedules::chosen()) ? array_map(fn ($sailing) => $sailing->riders->pluck('type'), $trip) : [], fn ($classes) => $classes->unique()->count() > 1);

        foreach ($mixed as $key => $classes) {
            foreach ($classes as $i => $class) {
                $rules["class_{$key}" . ($i + 1)] = ['nullable', 'string', Rule::in($classes)];
                $attributes["class_{$key}" . ($i + 1)] = 'class for passenger ' . ($i + 1);
            }
        }

        $request->validate($rules, [], $attributes);

        $seated = [];

        foreach ($mixed as $key => $classes) {
            $asked = $classes->map(fn ($class, $i) => $request->input("class_{$key}" . ($i + 1)) ?? $class);

            if ($asked->countBy()->all() != $classes->countBy()->all()) {
                throw ValidationException::withMessages(["class_{$key}1" => 'You chose ' . $classes->countBy()->map(fn ($count, $class) => "$count $class")->join(', ', ' and ') . '. Give each passenger one of those places, or change the sailing step.']);
            }

            $seated["{$key}_classes"] = $asked->all();
        }

        // Infants pay too: each one has a seat
        $passengers = [];

        for ($x = 1; $x <= $passengerCount; $x++) {
            $passengers[] = [
                'firstname' => ucfirst($request->input("firstname{$x}")),
                'middlename' => ucfirst((string) $request->input("middlename{$x}")),
                'lastname' => ucfirst($request->input("lastname{$x}")),
                'gender' => $request->input("gender{$x}"),
                'birthday' => $request->input("birthday{$x}"),
                'classification' => $request->input("fare_type{$x}") ?? 'Regular',
            ];
        }

        if ($errors = DiscountCheck::problems($passengers)) {
            throw ValidationException::withMessages($errors);
        }

        session($seated + [
            'passengers' => $passengers, // 'classification' is the fare claimed; totals() decides who gets it
            'contactPerson' => [
                'name' => ucfirst($request->input('contact-person')),
                'phone' => $request->input('phone'),
                'email' => $request->input('email'),
                'address' => $request->input('address'),
            ],
        ]);

        return $this->summary();
    }

    /** A contact person, and details for exactly the party that was searched for. */
    private function detailsComplete(): bool
    {
        return session('contactPerson') && count(session('passengers') ?? []) === (int) session('passenger');
    }

    private function summary()
    {
        $trip = Schedules::chosen();

        if (is_string($trip)) {
            return redirect()->route('booking.schedule.show')->with('error', $trip);
        }

        $this->checkSeniors($trip);

        $keys = [
            'trip_type', 'origin', 'destination', 'passenger',
            'dep_sched_id', 'dep_sched_type', 'ret_sched_id', 'ret_sched_type',
            'contactPerson', 'passengers',
        ];

        $totals = $this->totals($trip);

        return view('booking.payment', $totals + session()->only($keys) + array_fill_keys($keys, null) + [
            'depart_date' => $trip['dep']->departsAt()->format('j F Y'),
            'return_date' => isset($trip['ret']) ? $trip['ret']->departsAt()->format('j F Y') : null,
            'dep_sched_price' => $trip['dep']->fare->price,
            'ret_sched_price' => $trip['ret']->fare->price ?? null,
            'riders' => array_map(fn ($sailing) => $sailing->riders, array_values($trip)),
            'fees' => config('services.payment.fees'),
        ]);
    }

    /** Back to the form when a senior fare is claimed under the age. Read again for every sailing, which can be changed after the form. */
    private function checkSeniors(array $trip): void
    {
        $travel = $trip['dep']->departsAt();
        $errors = [];

        foreach (session('passengers') as $i => $passenger) {
            if ($passenger['classification'] === 'Senior' && ! Passenger::isSenior($passenger['birthday'], $travel)) {
                $errors['fare_type' . ($i + 1)] = 'Senior citizens are ' . Passenger::SENIOR_AGE . ' or older on ' . $travel->format('M j, Y') . '.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors)->redirectTo(route('booking.passenger.show'));
        }
    }

    /**
     * Fares come from the sailings Schedules::chosen just read, never from the request or a
     * previously rendered page, so the amount charged cannot be tampered with.
     */
    private function totals(array $trip): array
    {
        $passengers = DiscountCheck::priced(session('passengers', []));
        // Each passenger's own fare on every leg
        $fares = array_map(fn ($i) => array_map(fn ($sailing) => (float) $sailing->riders[$i]->price, array_values($trip)), array_keys($passengers));
        $discounts = Passenger::discountLines(array_map(fn ($p, $own) => [$p['classification'], $p['firstname'], $p['lastname'], $own], $passengers, $fares));
        $cargo = CargoRate::priced(session('cargo'));

        return [
            'cargo' => $cargo,
            // Charged per leg: a round trip carries the vehicles and cargo both ways
            'cargo_total' => $cargo->sum('total') * count($trip),
            'count_passenger' => count($passengers),
            'dep_total' => array_sum(array_column($fares, 0)),
            'ret_total' => array_sum(array_column($fares, 1)), // one-way trips have no return leg
            'passengers' => $passengers, // as they are charged
            'discounts' => $discounts,
            'waiting' => DiscountCheck::waitingLines($passengers, $fares), // may come back, not taken off
            'totalDiscount' => round(array_sum($discounts), 2),
        ];
    }

    /**
     * Take one vehicle or cargo line off the trip from the payment page.
     */
    public function removeCargo(Request $request)
    {
        session()->forget('cargo.' . (int) $request->input('rate'));

        return redirect()->route('booking.payment.show');
    }

    /**
     * Save the booking, then either finish (over the counter) or hand off to the gateway.
     */
    public function paymentProcess(Request $request)
    {
        $request->validate([
            'payment_method' => ['required', Rule::in([...(PaymentGateway::counterOn() ? ['counter'] : []), ...PaymentGateway::methods()])],
        ], ['payment_method.in' => 'That way to pay is not available right now. Please choose another one.']);

        // A second submit of the same trip waits here for the first, then finds what it saved. The cache is
        // used because two overlapping requests each hold a copy of the session from before the first one.
        $attempt = 'booked:' . (session('attempt') ?? session()->getId());

        [$payment, $checkout] = Cache::lock("$attempt:lock", 60)->block(20, function () use ($request, $attempt) {
            $last = Cache::get($attempt);
            $save = fn () => DB::transaction(fn () => $this->book($request->input('payment_method'), $last), 3);
            $saved = $request->input('payment_method') === 'counter' ? $this->rememberUnpaid($save) : $save();

            if ($saved[0]->wasRecentlyCreated) {
                // The checkout of the attempt it replaced must not be payable any more
                PaymentGateway::cancel($last['checkout_id'] ?? session('checkout_id'));
                Cache::put($attempt, ['payment_id' => $saved[0]->id, 'checkout_id' => $saved[1]?->id], now()->addDay());
            }

            return $saved;
        });

        $bookings = $payment->bookings()->with('contactPerson')->orderBy('id')->get();

        session([
            'payment_id' => $payment->id,
            'contact_person_id' => $bookings[0]->contact_person_id,
            'depart_book_id' => $bookings[0]->id,
            'return_book_id' => $bookings[1]->id ?? null,
            'total_amount' => $payment->payment_amount,
            'service_charge' => $payment->service_total,
            'checkout_id' => $checkout?->id,
        ]);

        if ($checkout) {
            return redirect()->away($checkout->checkout_url);
        }

        if ($payment->payment_status === 'Paid') {
            return redirect()->route('booking.online'); // submitted again after paying
        }

        // Pay-at-the-port bookings get their (pending) confirmation now;
        // online ones are mailed when the payment settles.
        if ($payment->wasRecentlyCreated) {
            foreach ($bookings as $i => $booking) {
                rescue(fn () => Mail::to($booking->contactPerson->email)->send($i === 0 ? new BookingConfirmation($booking) : new ReturnBookingConfirmation($booking)));
            }
        }

        return redirect()->route('booking.otc');
    }

    /** Cache key of the pay-at-the-port bookings (payment ids) made from this visitor's address. */
    private function unpaidKey(): string
    {
        return 'unpaid:' . request()->ip();
    }

    /** Saves a pay-at-the-port booking, one at a time per address, and adds it to that address's list. */
    private function rememberUnpaid(\Closure $save): array
    {
        $key = $this->unpaidKey();

        return Cache::lock("$key:lock", 60)->block(20, function () use ($key, $save) {
            $saved = $save();

            if ($saved[0]->wasRecentlyCreated) {
                Cache::put($key, [...Cache::get($key, []), $saved[0]->id], now()->addMinutes(Booking::counterHoldMinutes()));
            }

            return $saved;
        });
    }

    /**
     * Pay-at-the-port bookings keep their places for hours without a payment, so one address may only have
     * two full parties of them open: enough for the largest round trip, too few to fill a ferry with.
     * Paid, cancelled and lapsed bookings no longer count.
     */
    private function checkUnpaid(int $places): void
    {
        $open = Passenger::whereHas('booking', fn ($query) => $query
            ->whereIn('payment_id', Cache::get($this->unpaidKey(), []))
            ->where('status', 'Pending')
            ->holding())->count();
        $most = 2 * Setting::get('max_passengers');

        if ($open + $places > $most) {
            throw ValidationException::withMessages(['payment_method' => "$open places booked from this connection are still to be paid at the port, and $most is the most at one time. "
                . (PaymentGateway::methods() ? 'Pay for this trip online, or pay for an earlier booking first.' : 'Pay for an earlier booking first.')]);
        }
    }

    /**
     * Check the trip against the database as it is now and save it as Pending, all or nothing.
     * It is saved BEFORE the customer leaves for the gateway, so the webhook can mark it Paid
     * even if they never come back to the site.
     *
     * @param  array|null  $last  what an earlier submit of this same trip saved
     * @return array{Payment, ?object} the payment, and the gateway checkout when there is one to pay
     */
    private function book(string $method, ?array $last): array
    {
        // Every lock before any plain read, and in the order PaymentGateway::settle takes them
        $previous = Payment::lockForUpdate()->find($last['payment_id'] ?? session('payment_id'));
        $previous?->bookings()->lockForUpdate()->get();
        $trip = Schedules::chosen(lock: true);

        // Retrying after a cancelled checkout replaces the unpaid attempt instead of stacking duplicates
        $replace = $previous?->payment_status === 'Pending' && $previous->payment_method !== 'Otc';

        if ($last && ! $replace && in_array($previous?->payment_status, ['Pending', 'Paid'], true) && $previous->bookings->isNotEmpty()) {
            return [$previous, null]; // this trip is booked already
        }

        if (! session('passenger')) {
            $this->leave('booking.search.show', self::EXPIRED);
        }
        if (! $this->detailsComplete()) {
            $this->leave('booking.passenger.show', 'Please fill in the details of every passenger first.');
        }
        if (is_string($trip)) {
            $this->leave('booking.schedule.show', $trip);
        }

        $this->checkSeniors($trip);

        if ($replace) {
            // Deleted before the seats are counted, so that it does not count against itself
            $contactIds = $previous->bookings->pluck('contact_person_id');
            Passenger::whereIn('booking_id', $previous->bookings->pluck('id'))->delete();
            $previous->bookings()->delete();
            ContactPerson::whereIn('id', $contactIds)->delete();
            $previous->delete();
        }

        $totals = $this->totals($trip);
        $passengers = $totals['passengers'];

        if ($method === 'counter') {
            $this->checkUnpaid(count($passengers) * count($trip));
        }
        $this->checkRoom($trip, count($passengers), $totals['cargo']);

        $amount = $totals['dep_total'] + $totals['ret_total'] + $totals['cargo_total'] - $totals['totalDiscount'];
        $service = PaymentGateway::serviceCharge($amount, $method); // 0 for over the counter

        $payment = Payment::create([
            'payment_amount' => $amount + $service,
            'depart_total' => $totals['dep_total'],
            'return_total' => $totals['ret_total'],
            'discount_total' => $totals['totalDiscount'],
            'service_total' => $service,
            'payment_method' => $method === 'counter' ? 'Otc' : ucfirst($method),
            'payment_status' => 'Pending',
        ]);
        $contactPerson = ContactPerson::create(session('contactPerson'));

        foreach ($trip as $sailing) {
            $booking = Booking::create([
                'contact_person_id' => $contactPerson->id,
                'schedule_id' => $sailing->id,
                'payment_id' => $payment->id,
                'trip_type' => session('trip_type'),
                'status' => 'Pending',
                'reference_number' => Booking::newReference(),
            ]);

            foreach ($passengers as $i => $passenger) {
                $booking->passengers()->create([
                    'first_name' => $passenger['firstname'],
                    'middle_name' => $passenger['middlename'],
                    'last_name' => $passenger['lastname'],
                    'gender' => $passenger['gender'],
                    'birthdate' => $passenger['birthday'],
                    'accommodation' => $sailing->riders[$i]->type,
                    'discount_type' => $passenger['classification'],
                ]);
            }

            $booking->cargo()->createMany($totals['cargo']->toArray());
        }

        DiscountCheck::attach($payment);

        // Inside the transaction: a gateway that cannot be reached leaves nothing saved
        $checkout = $method === 'counter' ? null : PaymentGateway::checkout(
            $amount + $service,
            $method,
            ['type' => 'booking', 'payment_id' => $payment->id],
            route('booking.success'),
            route('booking.payment.show'),
        );

        return [$payment, $checkout];
    }

    /** Stops the booking unless every (locked) sailing of the trip has the seats and deck space it needs. */
    private function checkRoom(array $trip, int $party, Collection $cargo): void
    {
        $gone = array_diff_key(session('cargo') ?? [], $cargo->keyBy('cargo_rate_id')->all());

        if ($gone && CargoRate::ready()) {
            session(['cargo' => array_diff_key(session('cargo'), $gone)]);

            throw ValidationException::withMessages(['cargo' => 'A vehicle or cargo option you picked is no longer offered, so it was taken off your trip. Check the new total before you pay.']);
        }

        $left = Schedules::seatsLeft(collect($trip));
        $room = BookingCargo::room(collect($trip));

        foreach ($trip as $sailing) {
            $name = "{$sailing->departure_port} to {$sailing->arrival_port} sailing";

            foreach ($sailing->riders->countBy('type') as $class => $count) {
                $seats = $left[$sailing->id][$class];

                if ($seats < $count) {
                    $who = $count === $party ? "your party of $party" : "the $count of you in that class";
                    $this->leave('booking.schedule.show', "The $name has " . ($seats ? "only $seats" : 'no') . " $class " . ($seats === 1 ? 'seat' : 'seats') . " left, not enough for $who. Nothing was booked. Please choose another class or sailing.");
                }
            }

            if ($full = BookingCargo::doesNotFit($room[$sailing->id], $cargo)) {
                throw ValidationException::withMessages(['cargo' => "Your vehicles or cargo do not fit on the $name. $full Take something off your trip or choose another sailing."]);
            }
        }
    }

    /** Go back to an earlier step with a message, undoing the transaction it is called in. */
    private function leave(string $route, string $message): never
    {
        throw new HttpResponseException(redirect()->route($route)->with('error', $message));
    }
}
