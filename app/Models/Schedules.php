<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Schedules extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'ferry_id',
        'departure_port',
        'arrival_port',
        'departure_date',
        'arrival_date',
        'departure_time',
        'arrival_time',
        'schedule_number',
        'schedule_status',
    ];

    // Sailings that can still be booked (not cancelled, completed or left), soonest first. Trip times are Manila time.
    public function scopeUpcoming($query, int $minutesAhead = 0)
    {
        $now = \Carbon\Carbon::now('Asia/Manila')->addMinutes($minutesAhead);

        return $query
            ->where('schedule_status', 'In Progress')
            ->where(fn ($q) => $q
                ->where('departure_date', '>', $now->toDateString())
                ->orWhere(fn ($q) => $q
                    ->where('departure_date', $now->toDateString())
                    ->where('departure_time', '>', $now->toTimeString())))
            ->orderBy('departure_date')
            ->orderBy('departure_time');
    }

    /** The upcoming sailings customers can still book themselves (cutoff_minutes under Settings); the counter sells until departure. */
    public function scopeOpenOnline($query)
    {
        return $query->upcoming(Setting::get('cutoff_minutes'));
    }

    /** Trip times are stored as Manila wall-clock time. */
    public function departsAt(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse("{$this->departure_date} {$this->departure_time}", 'Asia/Manila');
    }

    /** Can this sailing still be booked, rebooked onto, or paid for? */
    public function isOpen(): bool
    {
        return $this->schedule_status === 'In Progress' && $this->departsAt()->isFuture();
    }

    /**
     * The steps before this sailing leaves, in order, as Manila times: checkin (it opens), arrive (be at the port),
     * boarding (it starts), closes (boarding ends) and departs. The minutes are under Settings, Arrival and boarding;
     * a port may open check-in at its own time.
     */
    public function timeline(): array
    {
        app()->scopedIf('port-checkin', fn () => Ports::ready() ? Ports::whereNotNull('checkin_minutes')->pluck('checkin_minutes', 'name') : collect());

        $boarding = Setting::get('boarding_opens_minutes');
        // Whatever a port sets, its check-in opens before boarding, and nobody has to be there before it opens
        $checkin = max($boarding, app('port-checkin')[$this->departure_port] ?? Setting::get('checkin_opens_minutes'));

        return array_map(fn ($minutes) => $this->departsAt()->subMinutes($minutes), [
            'checkin' => $checkin,
            'arrive' => min($checkin, Setting::get('arrive_minutes')),
            'boarding' => $boarding,
            'closes' => Setting::get('boarding_closes_minutes'),
            'departs' => 0,
        ]);
    }

    /** Where this sailing is in its timeline: Scheduled, Check-in open, Boarding, Boarding closed, Departed or Canceled. */
    public function stage(?\Carbon\Carbon $at = null): string
    {
        $at ??= \Carbon\Carbon::now();
        $steps = $this->timeline();

        return match (true) {
            in_array($this->schedule_status, ['Canceled', 'Cancelled']) => 'Canceled',
            $this->schedule_status === 'Completed', $at->gte($steps['departs']) => 'Departed',
            $at->gte($steps['closes']) => 'Boarding closed',
            $at->gte($steps['boarding']) => 'Boarding',
            $at->gte($steps['checkin']) => 'Check-in open',
            default => 'Scheduled',
        };
    }

    /** A step of timeline() in words: "3:00 PM", or "11:00 PM on Sat, Dec 26" when that is not the day of departure. */
    public function stepTime(string $step): string
    {
        $time = $this->timeline()[$step];

        return $time->format($time->isSameDay($this->departsAt()) ? 'g:i A' : 'g:i A \o\n D, M j');
    }

    /** Can customers still book it themselves? The same rule as scopeOpenOnline(). */
    public function isOpenOnline(): bool
    {
        return $this->isOpen() && $this->departsAt()->gt(now()->addMinutes(Setting::get('cutoff_minutes')));
    }

    /**
     * The trip picked in the public booking session, read fresh from the database: the sailing under
     * 'dep' and, for a round trip, 'ret', each with `riders`: the fare of every passenger, in the order of the
     * form, and `fare`, the first of the picked classes.
     * A party that mixes classes has them in '{leg}_classes', one per passenger; otherwise everyone is in '{leg}_sched_type'.
     * Returns the reason, for the customer, when that trip cannot be booked.
     * $lock holds the sailings until the transaction ends. Nothing may be read in it before, except with a lock:
     * an earlier read would fix what MySQL shows of other bookings before the wait for the lock.
     */
    public static function chosen(bool $lock = false): array|string
    {
        $legs = ['dep' => [session('origin'), session('destination')]];

        if (session('trip_type') === 'Round Trip') {
            $legs['ret'] = [session('destination'), session('origin')];
        }

        $sailings = static::with('ferries.fares')
            ->whereKey(array_map(fn ($key) => session("{$key}_sched_id"), array_keys($legs)))
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();

        $trip = [];

        foreach ($legs as $key => [$from, $to]) {
            if (! session("{$key}_sched_id")) {
                return $key === 'dep' ? 'Please choose a departure sailing.' : 'Please choose a return sailing.';
            }

            $sailing = $sailings->find(session("{$key}_sched_id"));
            $fare = $sailing?->ferries->fares->firstWhere('type', session("{$key}_sched_type"));

            if (! $fare || ! $sailing->isOpenOnline() || $sailing->departure_port !== $from || $sailing->arrival_port !== $to) {
                return "The {$from} to {$to} sailing you chose can no longer be booked. Please choose another one.";
            }

            $party = (int) session('passenger');
            $classes = session("{$key}_classes") ?? array_fill(0, $party, $fare->type);
            $riders = collect($classes)->map(fn ($class) => $sailing->ferries->fares->firstWhere('type', $class));

            if ($party > $riders->count()) {
                $more = $party - $riders->count();

                return "Choose a class for $more more " . ($more === 1 ? 'passenger' : 'passengers') . " on the {$from} to {$to} sailing.";
            }
            if ($riders->contains(null) || $riders->count() !== $party) {
                return "The classes you chose on the {$from} to {$to} sailing have changed. Please choose them again.";
            }

            $trip[$key] = $sailing->setRelation('fare', $fare)->setRelation('riders', $riders);
        }

        if (isset($trip['ret']) && "{$trip['ret']->departure_date} {$trip['ret']->departure_time}" <= "{$trip['dep']->arrival_date} {$trip['dep']->arrival_time}") {
            return 'The return sailing must leave after the departure sailing arrives.';
        }

        return $trip;
    }

    /**
     * Seats still for sale as [schedule id][class] => count: the seats this sailing was given, minus
     * seats already chosen, minus passengers of holding bookings who have not chosen one yet.
     * The ferry's fares only count for a sailing that has no seats of its own: its deck may have been
     * redrawn since the sailing's seats were made.
     * The only seat count in the app; load `ferries.fares` on the sailings first.
     * Pass a booking to leave its own seatless passengers out (re-checking its own hold).
     */
    public static function seatsLeft(\Illuminate\Support\Collection $sailings, Booking|array|null $except = null): array
    {
        $ids = $sailings->pluck('id');

        $given = Seat::whereIn('schedule_id', $ids)
            ->selectRaw("schedule_id, class, count(*) as total, sum(case when seat_status = 'booked' then 1 else 0 end) as taken")
            ->groupBy('schedule_id', 'class')
            ->toBase()->get();

        $unseated = Booking::holding()->whereIn('bookings.schedule_id', $ids)
            ->when($except, fn ($q) => $q->whereNotIn('bookings.id', $except instanceof Booking ? [$except->id] : $except))
            ->join('passengers', 'passengers.booking_id', '=', 'bookings.id')
            ->whereNull('passengers.seat_id')
            ->selectRaw('bookings.schedule_id, passengers.accommodation as class, count(*) as taken')
            ->groupBy('bookings.schedule_id', 'passengers.accommodation')
            ->toBase()->get();

        $taken = [];

        foreach ($given->concat($unseated) as $row) {
            $taken[$row->schedule_id][$row->class] = ($taken[$row->schedule_id][$row->class] ?? 0) + $row->taken;
        }

        $given = $given->groupBy('schedule_id')->map->pluck('total', 'class');
        $left = [];

        foreach ($sailings as $sailing) {
            foreach ($sailing->ferries->fares as $fare) {
                $total = $given->has($sailing->id) ? $given[$sailing->id][$fare->type] ?? 0 : $fare->seats;
                $left[$sailing->id][$fare->type] = max(0, $total - ($taken[$sailing->id][$fare->type] ?? 0));
            }
        }

        return $left;
    }

    /**
     * What open booking pages ask for every few seconds, per sailing: a fingerprint of the taken seats, the
     * seats left per class, and whether it can still be booked online. Seat states only, nothing about people.
     *
     * @param  array  $own  bookings of the asking visitor that do not count against them (Booking::replaceable)
     */
    public static function live(array $ids, array $own = []): array
    {
        $sailings = static::with('ferries.fares')->whereKey($ids)->get();
        $left = static::seatsLeft($sailings, $own);
        $taken = Seat::whereIn('schedule_id', $ids)->where('seat_status', '!=', 'available')
            ->orderBy('id')->toBase()->get(['id', 'schedule_id'])->groupBy('schedule_id');

        return $sailings->mapWithKeys(fn ($sailing) => [$sailing->id => [
            'seats' => static::seatMark(collect($taken[$sailing->id] ?? [])->pluck('id')),
            'left' => $left[$sailing->id] ?? [],
            'open' => $sailing->isOpenOnline(),
        ]])->all();
    }

    /** Short fingerprint of taken seat ids, given in ascending order. */
    public static function seatMark(\Illuminate\Support\Collection $ids): string
    {
        return substr(md5($ids->implode(',')), 0, 10);
    }

    /** Where a page asks for live(). Signed, so nobody can ask about other sailings or leave out other bookings. */
    public static function liveUrl(array $ids, array $own = []): string
    {
        return \Illuminate\Support\Facades\URL::signedRoute('seats.live', array_filter(['ids' => implode(',', $ids), 'own' => implode(',', $own)]), absolute: false);
    }

    public function seats()
    {
        return $this->hasMany(Seat::class, 'schedule_id', 'id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'schedule_id', 'id');
    }

    // Inverse Relationship
    public function ferries()
    {
        return $this->belongsTo(Ferries::class, 'ferry_id');
    }
}
