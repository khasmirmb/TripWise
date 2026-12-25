<?php

namespace App\Http\Controllers;

use App\Models\BookingCargo;
use App\Models\CargoRate;
use App\Models\Ferries;
use App\Models\Passenger;
use App\Models\Ports;
use App\Models\Schedules;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminScheduleController extends Controller
{
    // The most sailings one form may create: four months of daily trips
    const MAX_SAILINGS = 120;

    public function addScheduleForm()
    {
        return view('admin.schedules.crud.add-schedule', $this->choices());
    }

    /** What both forms choose from. A closed port is left out, unless the sailing being edited uses it. */
    private function choices(array $inUse = []): array
    {
        $network = Ports::network();

        return [
            'network' => $network,
            'ports' => Ports::orderBy('location')->get()->filter(fn ($port) => isset($network[$port->name]) || in_array($port->name, $inUse, true)),
            'ferries' => Ferries::with('fares')->orderBy('name')->get(),
        ];
    }

    /** What the schedule form is about to do, for its live preview: the same plan and checks that saving runs. */
    public function ferryInfo(Request $request)
    {
        $data = $request->validate($this->rules() + [
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'days' => 'required_with:end_date|array|min:1',
            'days.*' => 'distinct|in:mo,tu,we,th,fr,sa,su',
            'schedule' => 'nullable|integer',
        ]);

        $this->needsRoute($data, Schedules::find($data['schedule'] ?? null));

        $dates = empty($data['end_date']) ? [$data['start_date']] : $this->dates($data);
        $plan = $this->plan(Ferries::find($data['vessel']), array_slice($dates, 0, self::MAX_SAILINGS), $data, $data['schedule'] ?? null);

        $sailing = new Schedules(['departure_port' => $data['origin'], 'departure_date' => $data['start_date'], 'departure_time' => $data['departure_time']]);
        $steps = array_map(fn ($time) => $time->format('g:i A') . ($time->isSameDay($sailing->departsAt()) ? '' : ' the day before'), $sailing->timeline());

        return response()->json([
            'terminal' => "Passengers are at the port by {$steps['arrive']}. Boarding is from {$steps['boarding']} to {$steps['closes']}.",
            'tooMany' => count($dates) > self::MAX_SAILINGS,
            'sailings' => $plan->map(fn ($trip) => [
                'date' => $trip['departs']->toDateString(),
                'departs' => $trip['departs']->format('g:i A'),
                'arrives' => $trip['arrives']->format('g:i A'),
                'overnight' => ! $trip['arrives']->isSameDay($trip['departs']),
                'problem' => $trip['past'] ? 'This time has already passed.' : $trip['clash'],
            ]),
        ]);
    }

    public function createSchedule(Request $request)
    {
        $data = $request->validate($this->rules() + [
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'days' => 'required|array|min:1',
            'days.*' => 'distinct|in:mo,tu,we,th,fr,sa,su',
            // Dates of the run left out on purpose, because the vessel is busy then
            'skip' => 'sometimes|array|max:' . self::MAX_SAILINGS,
            'skip.*' => 'date_format:Y-m-d',
        ], ['days.required' => 'Choose at least one weekday.']);

        $this->needsRoute($data);

        $run = $this->dates($data);

        // Counted before any date is left out: past the cap the run is cut short, and that must not go unnoticed
        if (count($run) > self::MAX_SAILINGS) {
            $this->refuse('end_date', 'That is more than ' . self::MAX_SAILINGS . ' sailings at once. End the run earlier and add the rest after.');
        }

        $dates = array_values(array_diff($run, $data['skip'] ?? []));

        if (! $dates) {
            $this->refuse('days', 'None of the chosen weekdays fall between those dates.');
        }

        // All or nothing: a clash on a later date must not leave the earlier dates created
        DB::transaction(function () use ($data, $dates) {
            // The vessel is the lock: two people planning the same ship take turns
            $ferry = Ferries::with('fares')->lockForUpdate()->find($data['vessel']);

            $this->needsFares($ferry);

            $plan = $this->plan($ferry, $dates, $data);

            if ($trip = $plan->first(fn ($trip) => $trip['past'])) {
                $this->refuse('start_date', 'The ' . $trip['departs']->format('g:i A') . ' sailing on ' . $trip['departs']->format('M j') . ' would already have left. Start the run later.');
            }

            if (($clashes = $plan->whereNotNull('clash'))->isNotEmpty()) {
                $this->refuse('vessel', $clashes->count() . ' of ' . $plan->count() . ' sailings clash, so none were created. ' . $clashes->first()['departs']->format('M j') . ': ' . $clashes->first()['clash']);
            }

            foreach ($plan as $trip) {
                do {
                    $number = 'S-' . mt_rand(100000, 999999);
                } while (Schedules::where('schedule_number', $number)->exists());

                $schedule = Schedules::create($this->attributes($data, $trip) + ['schedule_number' => $number]);

                AdminSeatController::fillSeats($schedule->setRelation('ferries', $ferry));
            }
        });

        return redirect()->route('admin.schedule', ['date' => $dates[0]])
            ->with('success', count($dates) . ' ' . str('sailing')->plural(count($dates)) . ' created, each with its seats.');
    }

    public function editScheduleForm($scheduleId)
    {
        $schedule = Schedules::with('ferries.fares')->findOrFail($scheduleId);

        return view('admin.schedules.crud.edit-schedule', [
            'schedule' => $schedule,
            'bookings' => $schedule->bookings()->holding()->with('passengers.seat', 'payment')->oldest('id')->get(),
        ] + $this->choices([$schedule->departure_port, $schedule->arrival_port]));
    }

    public function updateSchedule(Request $request, $scheduleId)
    {
        $data = $request->validate($this->rules() + [
            'schedule_status' => 'required|in:In Progress,Canceled,Completed',
            'confirm_bookings' => 'nullable|integer',
        ]);

        return DB::transaction(function () use ($data, $scheduleId) {
            $ferry = Ferries::with('fares')->lockForUpdate()->find($data['vessel']);
            $schedule = Schedules::lockForUpdate()->findOrFail($scheduleId);
            $this->needsRoute($data, $schedule);
            $trip = $this->plan($ferry, [$data['start_date']], $data, $schedule->id)->first();

            [$was, $status] = [$schedule->schedule_status, $data['schedule_status']];
            $cancelling = $status === 'Canceled' && $was !== 'Canceled';
            $moved = $schedule->ferry_id !== $ferry->id
                || $schedule->departure_port !== $data['origin']
                || $schedule->arrival_port !== $data['destination']
                || $schedule->departsAt()->ne($trip['departs'])
                || Carbon::parse("{$schedule->arrival_date} {$schedule->arrival_time}", 'Asia/Manila')->ne($trip['arrives']);

            if ($moved && $schedule->departsAt()->isPast()) {
                $this->refuse('start_date', 'This sailing has already left, so only its status can change.');
            }

            if ($moved && $trip['past']) {
                $this->refuse('start_date', 'That departure time has already passed.');
            }

            if ($status === 'Completed' && $was !== 'Completed' && ! $trip['past']) {
                $this->refuse('schedule_status', 'This sailing has not left yet, so it cannot be completed.');
            }

            // Putting a cancelled sailing back takes the vessel's time again
            if ($trip['clash'] && $status !== 'Canceled' && ($moved || $was === 'Canceled')) {
                $this->refuse('vessel', $trip['clash']);
            }

            $bookings = $schedule->bookings()->holding()->count();
            $passengers = Passenger::whereHas('booking', fn ($query) => $query->where('schedule_id', $schedule->id)->holding())->count();
            $affected = "$bookings " . str('booking')->plural($bookings) . " ($passengers " . str('passenger')->plural($passengers) . ')';

            // The number confirmed must be the number there is now: a booking made meanwhile asks again
            if ($bookings && ($moved || $cancelling) && (int) ($data['confirm_bookings'] ?? 0) !== $bookings) {
                $this->refuse('confirm_bookings', "$affected on this sailing would be affected. Check the list, then confirm the change.");
            }

            $newVessel = $schedule->ferry_id !== $ferry->id;

            if ($newVessel) {
                $this->fitsOn($ferry, $schedule);
            }

            $schedule->update($this->attributes($data, $trip) + ['schedule_status' => $status]);

            if ($newVessel) {
                // Taken seats move to the new vessel as they are; only free ones are rebuilt from its fares
                $taken = AdminSeatController::taken($schedule)->pluck('id');
                $schedule->seats()->whereKeyNot($taken)->delete();
                $schedule->seats()->update(['ferry_id' => $ferry->id]);
                AdminSeatController::fillSeats($schedule->setRelation('ferries', $ferry));
            }

            if ($cancelling && $bookings) {
                return redirect()->route('admin.schedule.edit', $schedule)
                    ->with('success', "Sailing {$schedule->schedule_number} is cancelled. $affected still hold their seats and payments: rebook or refund each one listed here.");
            }

            return redirect()->route('admin.schedule', ['date' => $schedule->departure_date])
                ->with('success', "Sailing {$schedule->schedule_number} " . ($cancelling ? 'is cancelled.' : 'is saved.')
                    . ($moved && $bookings ? " Tell the passengers of $affected about the change." : ''));
        });
    }

    public function deleteSchedule(Schedules $schedule)
    {
        [$key, $message] = DB::transaction(function () use ($schedule) {
            $schedule = Schedules::lockForUpdate()->findOrFail($schedule->id);

            // Even a cancelled booking is a record of this sailing (and a restricted foreign key)
            if ($bookings = $schedule->bookings()->count()) {
                return ['error', "Sailing {$schedule->schedule_number} has $bookings " . str('booking')->plural($bookings) . ' and cannot be deleted. Cancel it instead.'];
            }

            if ($taken = AdminSeatController::taken($schedule)->count()) {
                return ['error', "Sailing {$schedule->schedule_number} has $taken " . str('seat')->plural($taken) . ' marked taken. Put them back on sale before deleting it.'];
            }

            $schedule->seats()->delete();
            $schedule->delete();

            return ['success', "Sailing {$schedule->schedule_number} deleted."];
        });

        return redirect()->route('admin.schedule', ['date' => $schedule->departure_date])->with($key, $message);
    }

    private function rules(): array
    {
        return [
            'origin' => 'required|exists:ports,name',
            'destination' => 'required|different:origin|exists:ports,name',
            'start_date' => 'required|date_format:Y-m-d',
            'departure_time' => 'required|date_format:H:i',
            'arrival_time' => 'required|date_format:H:i|different:departure_time',
            'vessel' => 'required|exists:ferries,id',
        ];
    }

    /** The dates of a run, stopping one past the cap so a far-off end date costs nothing. */
    private function dates(array $data): array
    {
        $dates = [];

        for ($day = Carbon::parse($data['start_date']); $day->toDateString() <= $data['end_date'] && count($dates) <= self::MAX_SAILINGS; $day->addDay()) {
            if (in_array(strtolower(substr($day->format('D'), 0, 2)), $data['days'], true)) {
                $dates[] = $day->toDateString();
            }
        }

        return $dates;
    }

    /** One trip per date: when it leaves and lands (Manila time), if that is past, and what the vessel is already doing then. */
    private function plan(Ferries $ferry, array $dates, array $data, ?int $except = null): Collection
    {
        if (! $dates) {
            return collect();
        }

        // A day either side, for sailings that run past midnight
        $busy = Schedules::where('ferry_id', $ferry->id)
            ->where('schedule_status', '!=', 'Canceled')
            ->when($except, fn ($query) => $query->whereKeyNot($except))
            ->whereBetween('departure_date', [Carbon::parse($dates[0])->subDay()->toDateString(), Carbon::parse(end($dates))->addDay()->toDateString()])
            ->get()
            ->map(fn ($sailing) => [$sailing, $sailing->departsAt(), Carbon::parse("{$sailing->arrival_date} {$sailing->arrival_time}", 'Asia/Manila')]);

        return collect($dates)->map(function ($date) use ($data, $busy, $ferry) {
            $departs = Carbon::parse("$date {$data['departure_time']}", 'Asia/Manila');
            $arrives = Carbon::parse("$date {$data['arrival_time']}", 'Asia/Manila');

            // Landing "earlier" than leaving means the next day
            if ($arrives->lt($departs)) {
                $arrives->addDay();
            }

            $clash = $busy->first(fn ($other) => $other[1]->lt($arrives) && $other[2]->gt($departs));

            return [
                'departs' => $departs,
                'arrives' => $arrives,
                'past' => $departs->isPast(),
                'clash' => $clash ? "{$ferry->name} is sailing {$clash[0]->departure_port} to {$clash[0]->arrival_port} then, {$clash[1]->format('g:i A')} to {$clash[2]->format('g:i A')} ({$clash[0]->schedule_number})." : null,
            ];
        });
    }

    private function attributes(array $data, array $trip): array
    {
        return [
            'ferry_id' => $data['vessel'],
            'departure_port' => $data['origin'],
            'arrival_port' => $data['destination'],
            'departure_date' => $trip['departs']->toDateString(),
            'arrival_date' => $trip['arrives']->toDateString(),
            'departure_time' => $data['departure_time'],
            'arrival_time' => $data['arrival_time'],
        ];
    }

    /** Sailings follow the routes set up under Ports. One that already runs keeps its route, even when that was switched off since. */
    private function needsRoute(array $data, ?Schedules $sailing = null): void
    {
        $kept = $sailing && $sailing->departure_port === $data['origin'] && $sailing->arrival_port === $data['destination'];

        if (! $kept && ! array_key_exists($data['destination'], Ports::network()[$data['origin']] ?? [])) {
            $this->refuse('destination', "No open route goes from {$data['origin']} to {$data['destination']}. Set it up under Ports first.");
        }
    }

    private function needsFares(Ferries $ferry): void
    {
        if ($ferry->fares->sum('seats') < 1) {
            $this->refuse('vessel', "{$ferry->name} has no fares with seats yet. Add them under Ferries first.");
        }
    }

    /** Refuse a change of vessel that would leave anyone, or any vehicle, without a place. */
    private function fitsOn(Ferries $ferry, Schedules $schedule): void
    {
        $this->needsFares($ferry);

        $needed = AdminSeatController::taken($schedule)->pluck('class')
            ->concat(Passenger::whereNull('seat_id')
                ->whereHas('booking', fn ($query) => $query->where('schedule_id', $schedule->id)->holding())
                ->pluck('accommodation'))
            ->countBy();

        foreach ($needed as $class => $count) {
            $seats = (int) $ferry->fares->where('type', $class)->sum('seats');

            if ($count > $seats) {
                $this->refuse('vessel', "{$ferry->name} has $seats $class seats, but $count are taken on this sailing.");
            }
        }

        $booked = CargoRate::ready() ? BookingCargo::whereHas('booking', fn ($query) => $query->where('schedule_id', $schedule->id)->holding())->get() : [];

        if ($full = BookingCargo::doesNotFit(BookingCargo::roomFor($ferry), $booked)) {
            $this->refuse('vessel', "{$ferry->name} cannot carry the vehicles and cargo booked on this sailing. $full");
        }
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
