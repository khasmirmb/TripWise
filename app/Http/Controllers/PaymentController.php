<?php

namespace App\Http\Controllers;

use App\Mail\BookingConfirmation;
use App\Mail\ReturnBookingConfirmation;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Fares;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Services\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    /**
     * Validate the passenger form and show the payment page.
     */
    public function payment(Request $request)
    {
        $passengerCount = session('passenger');

        if (! session('dep_sched_id') || ! $passengerCount) {
            return redirect()->route('booking.search.show'); // booking session expired
        }

        // Coming back from a cancelled checkout is a GET: show the summary again.
        if ($request->isMethod('get') && session('passengers') && session('contactPerson')) {
            return $this->summary();
        }

        $rules = [
            'contact-person' => 'required|string|max:255',
            'phone' => 'required|regex:/^09\d{9}$/',
            'email' => 'required|email',
            'confirm-email' => 'required|email|same:email',
            'address' => 'required|string|max:255',
        ];
        $attributes = [];

        for ($x = 1; $x <= $passengerCount; $x++) {
            $rules["firstname{$x}"] = 'required|string|max:255';
            $rules["middlename{$x}"] = 'nullable|string|max:255';
            $rules["lastname{$x}"] = 'required|string|max:255';
            $rules["gender{$x}"] = ['required', Rule::in(['Male', 'Female'])];
            $rules["birthday{$x}"] = 'required|date|before_or_equal:today';

            if ($request->has("discountToggle{$x}")) {
                $rules["dis_type{$x}"] = 'required|string';
                $rules["id_front{$x}"] = 'required|image';
                $rules["id_back{$x}"] = 'required|image';
            }

            // Messages then read "The first name for passenger 2 field is required."
            foreach (['firstname' => 'first name', 'middlename' => 'middle name', 'lastname' => 'last name', 'gender' => 'gender', 'birthday' => 'date of birth', 'dis_type' => 'discount type', 'id_front' => 'front of ID', 'id_back' => 'back of ID'] as $field => $label) {
                $attributes["{$field}{$x}"] = "{$label} for passenger {$x}";
            }
        }

        $request->validate($rules, [], $attributes);

        // Discounts are switched off, so everyone is 'Regular'. The Tesseract ID check that
        // used to classify Student / Senior / PWD is in git history (commit d89aaa5).
        $passengers = [];

        for ($x = 1; $x <= $passengerCount; $x++) {
            $passengers[] = [
                'firstname' => ucfirst($request->input("firstname{$x}")),
                'middlename' => ucfirst((string) $request->input("middlename{$x}")),
                'lastname' => ucfirst($request->input("lastname{$x}")),
                'gender' => $request->input("gender{$x}"),
                'birthday' => $request->input("birthday{$x}"),
                'classification' => 'Regular',
            ];
        }

        session([
            'passengers' => $passengers,
            'contactPerson' => [
                'name' => ucfirst($request->input('contact-person')),
                'phone' => $request->input('phone'),
                'email' => $request->input('email'),
                'address' => $request->input('address'),
            ],
        ]);

        return $this->summary();
    }

    private function summary()
    {
        $keys = [
            'trip_type', 'origin', 'destination', 'depart_date', 'return_date', 'passenger',
            'dep_sched_id', 'dep_sched_type', 'dep_sched_price',
            'ret_sched_id', 'ret_sched_type', 'ret_sched_price',
            'contactPerson', 'passengers',
        ];

        return view('booking.payment', session()->only($keys) + array_fill_keys($keys, null) + $this->totals() + [
            'fees' => config('services.payment.fees'),
        ]);
    }

    /**
     * Fares are looked up from the database here, never taken from the request or a
     * previously rendered page, so the amount charged cannot be tampered with.
     */
    private function totals(): array
    {
        $price = function ($scheduleId, $type) {
            if (! $scheduleId) {
                return 0.0; // one-way trips have no return leg
            }

            $price = Fares::where('ferry_id', Schedules::whereKey($scheduleId)->value('ferry_id'))
                ->where('type', $type)
                ->value('price');

            abort_if($price === null, 422, 'Fare not found for the selected trip.');

            return (float) $price;
        };

        $depart = $price(session('dep_sched_id'), session('dep_sched_type'));
        $return = $price(session('ret_sched_id'), session('ret_sched_type'));
        $passengers = session('passengers', []);
        $rates = ['Student' => 0.10, 'PWD' => 0.20, 'Senior' => 0.20];
        $cargo = CargoRate::priced(session('cargo'));

        return [
            'cargo' => $cargo,
            // Charged per leg: a round trip carries the vehicles and cargo both ways
            'cargo_total' => $cargo->sum('total') * (session('ret_sched_id') ? 2 : 1),
            'count_passenger' => count($passengers),
            'dep_total' => $depart * count($passengers),
            'ret_total' => $return * count($passengers),
            'totalDiscount' => collect($passengers)->sum(fn ($p) => ($rates[$p['classification']] ?? 0) * ($depart + $return)),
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
            'payment_method' => ['required', Rule::in(['counter', ...PaymentGateway::METHODS])],
        ]);

        $method = $request->input('payment_method');
        $contact = session('contactPerson');
        $passengers = session('passengers');

        if (! $contact || ! $passengers || ! session('dep_sched_id')) {
            return redirect()->route('booking.search.show'); // booking session expired
        }

        $totals = $this->totals();
        $amount = $totals['dep_total'] + $totals['ret_total'] + $totals['cargo_total'] - $totals['totalDiscount'];
        $service = PaymentGateway::serviceCharge($amount, $method); // 0 for over the counter

        // Everything is saved as Pending BEFORE the customer leaves for the gateway, so the
        // webhook can mark it Paid even if they never come back to the site.
        [$payment, $bookings] = DB::transaction(function () use ($method, $contact, $passengers, $totals, $amount, $service) {
            // Retrying after a cancelled checkout: replace the unpaid attempt instead of stacking duplicates.
            $stale = Payment::where('payment_status', 'Pending')->where('payment_method', '!=', 'Otc')->find(session('payment_id'));

            if ($stale) {
                PaymentGateway::cancel(session('checkout_id'));
                $contactIds = $stale->bookings->pluck('contact_person_id');
                Passenger::whereIn('booking_id', $stale->bookings->pluck('id'))->delete();
                $stale->bookings()->delete();
                ContactPerson::whereIn('id', $contactIds)->delete();
                $stale->delete();
            }

            $payment = Payment::create([
                'payment_amount' => $amount + $service,
                'depart_total' => $totals['dep_total'],
                'return_total' => $totals['ret_total'],
                'discount_total' => $totals['totalDiscount'],
                'service_total' => $service,
                'payment_method' => $method === 'counter' ? 'Otc' : ucfirst($method),
                'payment_status' => 'Pending',
            ]);
            $contactPerson = ContactPerson::create($contact);
            $bookings = [];
            $vehicles = $totals['cargo']->where('category', 'vehicle')->sum('quantity');

            foreach ([['dep_sched_id', 'dep_sched_type'], ['ret_sched_id', 'ret_sched_type']] as [$scheduleKey, $typeKey]) {
                if (! session($scheduleKey)) {
                    continue; // one-way trips have no return leg
                }

                if ($vehicles) {
                    // Locking the sailing makes concurrent bookings queue here, so two
                    // customers cannot both take the last space on the vehicle deck.
                    $sailing = Schedules::with('ferries')->lockForUpdate()->findOrFail(session($scheduleKey));
                    $free = $sailing->ferries->vehicle_capacity - BookingCargo::vehiclesOn($sailing->id);

                    if ($vehicles > $free) {
                        throw ValidationException::withMessages(['cargo' => "The vehicle deck on the {$sailing->departure_port} to {$sailing->arrival_port} sailing has room for " . max(0, $free) . ' more. Remove a vehicle or choose another sailing.']);
                    }
                }

                $booking = Booking::create([
                    'contact_person_id' => $contactPerson->id,
                    'schedule_id' => session($scheduleKey),
                    'payment_id' => $payment->id,
                    'trip_type' => session('trip_type'),
                    'status' => 'Pending',
                    'reference_number' => Booking::newReference(),
                ]);

                foreach ($passengers as $passenger) {
                    $booking->passengers()->create([
                        'first_name' => $passenger['firstname'],
                        'middle_name' => $passenger['middlename'],
                        'last_name' => $passenger['lastname'],
                        'gender' => $passenger['gender'],
                        'birthdate' => $passenger['birthday'],
                        'accommodation' => session($typeKey),
                        'discount_type' => $passenger['classification'],
                    ]);
                }

                $booking->cargo()->createMany($totals['cargo']->toArray());

                $bookings[] = $booking;
            }

            return [$payment, $bookings];
        });

        session([
            'payment_id' => $payment->id,
            'contact_person_id' => $bookings[0]->contact_person_id,
            'depart_book_id' => $bookings[0]->id,
            'return_book_id' => $bookings[1]->id ?? null,
            'total_amount' => $amount + $service,
            'service_charge' => $service,
        ]);

        if ($method === 'counter') {
            // Pay-at-the-port bookings get their (pending) confirmation now;
            // online ones are mailed when the payment settles.
            foreach ($bookings as $i => $booking) {
                rescue(fn () => Mail::to($contact['email'])->send($i === 0 ? new BookingConfirmation($booking) : new ReturnBookingConfirmation($booking)));
            }

            return redirect()->route('booking.otc');
        }

        $checkout = PaymentGateway::checkout(
            $amount + $service,
            $method,
            ['type' => 'booking', 'payment_id' => $payment->id],
            route('booking.success'),
            route('booking.payment.show'),
        );

        session(['checkout_id' => $checkout->id]);

        return redirect()->away($checkout->checkout_url);
    }
}
