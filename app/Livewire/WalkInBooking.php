<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeScope;
use App\Mail\BookingConfirmation;
use App\Models\Booking;
use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\ContactPerson;
use App\Models\Passenger;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\Component;

/**
 * The ticket counter: sells a one-way ticket to a person standing at the window.
 *
 * Everything here can be changed by the browser, so sell() reads prices, seats and deck space
 * from the database again while it holds the sailing's row lock.
 */
class WalkInBooking extends Component
{
    use BackOfficeScope;

    // How many days from today are offered
    const DAYS = 14;

    /** The port this counter sells from; remembered, because a cashier rarely changes port. */
    #[Session]
    public string $from = '';

    #[Session]
    public string $to = '';

    public string $day = '';
    public ?int $scheduleId = null;

    /** One entry per passenger, see newPassenger(). */
    public array $party = [];

    /** rate id => [quantity, details, kg] */
    public array $cargo = [];

    public array $contact = [];

    #[Locked]
    public ?int $soldId = null;

    protected function ability(): string
    {
        return 'bookings';
    }

    public function mount(): void
    {
        $this->next();
    }

    /** Clear the window for the next customer; the sailing and class stay while there are seats. */
    public function next(): void
    {
        $this->resetErrorBag();
        $class = $this->party[0]['class'] ?? '';
        $sailing = Schedules::with('ferries.fares')->findMany([$this->scheduleId]);

        if (empty(Schedules::seatsLeft($sailing)[$this->scheduleId][$class])) {
            $this->scheduleId = null;
            $class = '';
        }

        $this->reset('party', 'cargo', 'soldId');

        $this->party = [$this->newPassenger($class)];
        $this->contact = ['name' => '', 'phone' => '', 'email' => '', 'address' => ''];

        foreach ($this->rates() as $rate) {
            $this->cargo[$rate->id] = ['quantity' => 0, 'details' => '', 'kg' => ''];
        }
    }

    private function newPassenger(string $class = ''): array
    {
        return ['first' => '', 'middle' => '', 'last' => '', 'birthday' => '', 'gender' => '', 'class' => $class, 'discount' => 'Regular'];
    }

    /** Typed as month/day/year, stored as Y-m-d. */
    private function birthdate(array $passenger): string
    {
        return Carbon::createFromFormat('m/d/Y', $passenger['birthday'])->toDateString();
    }

    private function rates(): Collection
    {
        return CargoRate::ready() ? CargoRate::where('is_active', true)->orderBy('price')->get() : collect();
    }

    public function updated(string $name): void
    {
        // A sailing belongs to one route and day
        if (in_array($name, ['from', 'to', 'day'])) {
            $this->scheduleId = null;
        }

        $this->resetErrorBag($name);
    }

    /** Pick a sailing and seat the whole party in one class; single passengers can be moved after. */
    public function choose(int $scheduleId, string $class): void
    {
        $this->resetErrorBag();
        $this->scheduleId = $scheduleId;

        foreach ($this->party as $i => $passenger) {
            $this->party[$i]['class'] = $class;
        }
    }

    public function addPassenger(): void
    {
        if (count($this->party) < Setting::get('max_passengers')) {
            $this->party[] = $this->newPassenger(end($this->party)['class'] ?? '');
        }
    }

    public function removePassenger(int $index): void
    {
        if (count($this->party) > 1) {
            unset($this->party[$index]);
            $this->party = array_values($this->party);
            $this->resetErrorBag();
        }
    }

    /** What the party owes on this sailing, by the same fares, discounts and rates as the public site. */
    private function totals(?Schedules $sailing, array $cargo): array
    {
        $prices = $sailing ? $sailing->ferries->fares->pluck('price', 'type') : collect();
        $lines = CargoRate::priced($cargo);

        $fares = collect($this->party)->sum(fn ($p) => $prices[$p['class']] ?? 0);
        // Off the fare of the passenger who qualifies, never off a companion's
        $discounts = collect($this->party)->map(fn ($p) => Passenger::discountOn($p['discount'], $prices[$p['class']] ?? 0));
        $discount = round($discounts->sum(), 2);

        return [
            'discounts' => $discounts,
            'prices' => $prices,
            'fares' => $fares,
            'discount' => $discount,
            'cargo' => $lines,
            'due' => round($fares - $discount + $lines->sum('total'), 2),
        ];
    }

    /** Saves the booking unpaid. $collect: the customer pays now, on the cashier screen under Payments. */
    public function sell(bool $collect = false): void
    {
        if ($this->soldId) {
            return;
        }

        abort_if($collect && Gate::denies('collect'), 403);

        $this->validate([
            'scheduleId' => 'required',
            'party' => 'required|array|min:1|max:' . Setting::get('max_passengers'),
            'party.*.first' => 'required|string|max:255',
            'party.*.middle' => 'nullable|string|max:255',
            'party.*.last' => 'required|string|max:255',
            'party.*.birthday' => ['required', 'date_format:m/d/Y', 'after:01/01/1900', 'before_or_equal:' . now('Asia/Manila')->format('m/d/Y')],
            'party.*.gender' => 'required|in:Male,Female',
            'party.*.class' => 'required|string',
            'party.*.discount' => ['required', Rule::in(array_keys(Passenger::discounts()))],
            'cargo.*.quantity' => 'nullable|integer|min:0|max:' . CargoRate::MAX_PER_BOOKING,
            'cargo.*.details' => 'nullable|string|max:120',
            'cargo.*.kg' => CargoRate::KG_RULE,
            'contact.name' => 'nullable|string|max:255',
            'contact.phone' => 'required|regex:/^09\d{9}$/',
            'contact.email' => 'nullable|email|max:255',
            'contact.address' => 'required|string|max:255',
        ], [
            'scheduleId.required' => 'Choose a sailing first.',
            'party.*.first.required' => 'Enter the first name of passenger :position.',
            'party.*.last.required' => 'Enter the last name of passenger :position.',
            'party.*.birthday.required' => 'Enter the birthday of passenger :position.',
            'party.*.birthday.*' => 'Enter a real date as month/day/year, like 03/25/1990.',
            'party.*.gender.*' => 'Choose male or female for passenger :position.',
            'party.*.class.*' => 'Choose a class for passenger :position.',
            'cargo.*.quantity.*' => 'Up to ' . CargoRate::MAX_PER_BOOKING . ' items in one booking.',
            'cargo.*.kg.*' => 'Enter the weight in whole kilos.',
            'contact.phone.*' => 'Enter an 11-digit mobile number that starts with 09.',
            'contact.email.email' => 'That email address is not complete.',
            'contact.address.required' => 'Enter a town or city.',
        ]);

        $cargo = CargoRate::selection($this->cargo);

        $booking = DB::transaction(function () use ($cargo) {
            // The lock comes first: sales for the same sailing queue here, so two counters
            // cannot both count the last seat or deck space as free
            $sailing = Schedules::lockForUpdate()->find($this->scheduleId)?->load('ferries.fares');

            if (! $sailing?->isOpen()) {
                throw ValidationException::withMessages(['scheduleId' => 'That sailing has left or was cancelled. Choose another one.']);
            }

            foreach ($this->party as $i => $passenger) {
                if ($passenger['discount'] === 'Senior' && ! Passenger::isSenior($this->birthdate($passenger), $sailing->departsAt())) {
                    throw ValidationException::withMessages(["party.$i.discount" => 'Passenger ' . ($i + 1) . ' is under ' . Passenger::SENIOR_AGE . ' on the day of travel. Check the birthday or choose another discount.']);
                }
            }

            $totals = $this->totals($sailing, $cargo);
            $left = Schedules::seatsLeft(collect([$sailing]))[$sailing->id] ?? [];

            foreach (collect($this->party)->countBy('class') as $class => $needed) {
                $free = $left[$class] ?? 0;

                if ($needed > $free) {
                    throw ValidationException::withMessages(['scheduleId' => $free
                        ? "{$class} has only {$free} " . ($free === 1 ? 'seat' : 'seats') . " left on this sailing, and this sale needs {$needed}."
                        : "{$class} is sold out on this sailing. Choose another class or sailing."]);
                }
            }

            if ($why = BookingCargo::doesNotFit(BookingCargo::room(collect([$sailing]))[$sailing->id], $totals['cargo'])) {
                throw ValidationException::withMessages(['cargo' => $why]);
            }

            $payment = Payment::create([
                'payment_amount' => $totals['due'],
                'depart_total' => $totals['fares'],
                'return_total' => 0,
                'discount_total' => $totals['discount'],
                'service_total' => 0,
                'payment_method' => 'Otc',
                'payment_status' => 'Pending',
            ]);

            $lead = $this->party[0];
            $contact = ContactPerson::create([
                'name' => ucwords(trim($this->contact['name']) ?: trim($lead['first']) . ' ' . trim($lead['last'])),
                'phone' => $this->contact['phone'],
                // The column cannot be null; a walk-in without email takes the printed ticket
                'email' => trim($this->contact['email']),
                'address' => ucwords(trim($this->contact['address'])),
            ]);

            $booking = Booking::create([
                'contact_person_id' => $contact->id,
                'schedule_id' => $sailing->id,
                'payment_id' => $payment->id,
                'trip_type' => 'One Way',
                'status' => 'Pending',
                'reference_number' => Booking::newReference(),
            ]);

            foreach ($this->party as $passenger) {
                $booking->passengers()->create([
                    'first_name' => ucwords(trim($passenger['first'])),
                    'middle_name' => ucwords(trim((string) $passenger['middle'])),
                    'last_name' => ucwords(trim($passenger['last'])),
                    'gender' => $passenger['gender'],
                    'birthdate' => $this->birthdate($passenger),
                    'accommodation' => $passenger['class'],
                    'discount_type' => $passenger['discount'],
                ]);
            }

            $booking->cargo()->createMany($totals['cargo']->toArray());

            return $booking;
        });

        $this->soldId = $booking->id;

        // After commit, and never fatal: a mail outage must not undo a sale
        if ($email = $booking->contactPerson->email) {
            rescue(fn () => Mail::to($email)->send(new BookingConfirmation($booking)));
        }

        if ($collect) {
            $this->redirectRoute('admin.record.payment', ['collect' => $booking->reference_number]);
        }
    }

    public function render()
    {
        if ($this->soldId) {
            return view('livewire.walk-in-booking', [
                'sold' => Booking::with('passengers', 'schedule.ferries', 'payment', 'contactPerson')->findOrFail($this->soldId),
            ]);
        }

        $today = Carbon::today('Asia/Manila');
        $open = Schedules::upcoming()
            ->where('schedule_status', 'In Progress')
            ->where('departure_date', '<', $today->copy()->addDays(self::DAYS)->toDateString())
            ->get(['id', 'departure_port', 'arrival_port', 'departure_date', 'departure_time']);

        // What is on screen falls back to the soonest trip whenever the current choice has no sailing left
        $origins = $open->pluck('departure_port')->unique()->sort()->values();
        $this->from = $origins->contains($this->from) ? $this->from : (string) $open->first()?->departure_port;

        $routes = $open->where('departure_port', $this->from)->groupBy('arrival_port');
        $this->to = $routes->has($this->to) ? $this->to : (string) $routes->keys()->first();

        $days = ($routes[$this->to] ?? collect())->countBy('departure_date');
        $this->day = $days->has($this->day) ? $this->day : (string) $days->keys()->first();

        $sailings = Schedules::with('ferries.fares')
            ->findMany(($routes[$this->to] ?? collect())->where('departure_date', $this->day)->pluck('id'))
            ->sortBy('departure_time');
        $sailing = $sailings->find($this->scheduleId);

        $cargo = collect($this->cargo)->filter(fn ($line) => (int) ($line['quantity'] ?? 0) > 0)
            ->map(fn ($line) => ['quantity' => (int) $line['quantity'], 'kg' => (int) ($line['kg'] ?? 0) ?: null])->all();
        $totals = $this->totals($sailing, $cargo);
        $room = $sailing && CargoRate::ready() ? BookingCargo::room(collect([$sailing]))[$sailing->id] : null;

        return view('livewire.walk-in-booking', [
            'sold' => null,
            'origins' => $origins,
            'routes' => $routes,
            'calendar' => collect(range(0, self::DAYS - 1))->map(fn ($i) => $today->copy()->addDays($i)),
            'days' => $days,
            'sailings' => $sailings,
            'left' => Schedules::seatsLeft($sailings),
            'sailing' => $sailing,
            'rates' => $this->rates()->groupBy('category'),
            'room' => $room,
            // Said while the customer is still deciding, not after the money is on the counter
            'tooMuch' => $room ? BookingCargo::doesNotFit($room, $totals['cargo']) : null,
            'totals' => $totals,
        ]);
    }
}
