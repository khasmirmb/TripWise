<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * One passenger's claim to a senior, PWD or student fare, with the picture of the ID.
 * While a claim waits the passenger is saved with the Regular fare; App\Services\DiscountDesk changes that.
 */
class DiscountCheck extends Model
{
    /** The scan did not find the name and the customer has not asked for staff yet. */
    const UNREAD = 'unread';
    const MATCHED = 'matched';
    const WAITING = 'waiting';
    const APPROVED = 'approved';
    const REFUSED = 'refused';

    /** On the `local` disk (storage/app), which no address on the site leads to. */
    const FOLDER = 'private-ids';

    protected $guarded = [];

    protected $casts = ['kind_seen' => 'boolean', 'amount' => 'float', 'decided_at' => 'datetime'];

    /** False until the table has been migrated. */
    public static function ready(): bool
    {
        static $ready = false;

        return $ready = $ready || Schema::hasTable('discount_checks');
    }

    public function passenger()
    {
        return $this->belongsTo(Passenger::class);
    }

    // ----- The booking form -----

    /** Names this browser's uploads. In the session before anything is uploaded, so two uploads at once share it. */
    public static function visitor(): string
    {
        return session('id_checks') ?? tap(Str::random(40), fn ($key) => session(['id_checks' => $key]));
    }

    /** This browser's newest check for each passenger number of the form. One that belongs to a booking is used up, unless that online payment was never made. */
    public static function mine(): Collection
    {
        if (! self::ready() || ! session('id_checks')) {
            return collect();
        }

        $used = Passenger::select('passengers.id')
            ->join('bookings', 'bookings.id', '=', 'passengers.booking_id')
            ->join('payments', 'payments.id', '=', 'bookings.payment_id')
            ->where('bookings.status', '!=', 'Canceled')
            ->where(fn ($q) => $q->where('payments.payment_status', '!=', 'Pending')->orWhere('payments.payment_method', 'Otc'));

        return self::where('visitor', session('id_checks'))
            ->where(fn ($q) => $q->whereNull('passenger_id')->orWhereNotIn('passenger_id', $used))
            ->orderBy('id')->get()->keyBy('place');
    }

    /** Made for this fare and this name? A name changed after the scan needs a new one. */
    public function fits(string $type, string $first, string $last): bool
    {
        $plain = fn ($name) => preg_replace('/[^a-z]/', '', strtolower(Str::ascii($name)));

        return $this->type === $type && $plain($this->first_name) === $plain($first) && $plain($this->last_name) === $plain($last);
    }

    private static function of(array $passenger, ?self $check): ?self
    {
        return $check?->fits($passenger['classification'], $passenger['firstname'], $passenger['lastname']) ? $check : null;
    }

    /** What still stops the passenger form, by field: every discounted fare needs an ID that was read or sent to staff. */
    public static function problems(array $passengers): array
    {
        $checks = self::mine();
        $problems = $seen = [];

        foreach (self::ready() ? $passengers : [] as $i => $passenger) {
            if ($passenger['classification'] === 'Regular') {
                continue;
            }

            $problem = match (self::of($passenger, $checks[$i + 1] ?? null)?->state) {
                self::MATCHED, self::WAITING => null,
                self::UNREAD => 'Take another photo, or ask our staff to check it.',
                default => 'Add a photo of the ID, or choose Regular.',
            };

            $who = strtolower(Str::ascii(implode('|', [$passenger['firstname'], $passenger['lastname'], $passenger['birthday'] ?? ''])));

            if (isset($seen[$who])) {
                $problem = "This is the same person as passenger {$seen[$who]}. One ID gives one discount.";
            }

            $seen[$who] ??= $i + 1;

            if ($problem) {
                $problems['fare_type' . ($i + 1)] = $problem;
            }
        }

        return $problems;
    }

    /** The party as it is charged: Regular for whoever has no matched ID, with 'claim' when staff will look at it. */
    public static function priced(array $passengers): array
    {
        if (! self::ready()) {
            return $passengers;
        }

        $checks = self::mine();

        foreach ($passengers as $i => $passenger) {
            $state = $passenger['classification'] === 'Regular' ? null : self::of($passenger, $checks[$i + 1] ?? null)?->state;

            if ($state !== self::MATCHED) {
                $passengers[$i]['classification'] = 'Regular';
            }
            if ($state === self::WAITING) {
                $passengers[$i]['claim'] = $passenger['classification'];
            }
        }

        return $passengers;
    }

    /** What each waiting passenger may get back: ['Senior citizen, Maria S.' => 61.5]. Expects priced() passengers, and for each of them the fare of every leg. */
    public static function waitingLines(array $passengers, array $fares): array
    {
        $lines = [];

        foreach ($passengers as $i => $passenger) {
            if ($claim = $passenger['claim'] ?? null) {
                $text = Passenger::FARE_TYPES[$claim]['label'] . ', ' . Passenger::shortName($passenger['firstname'], $passenger['lastname']);
                $lines[isset($lines[$text]) ? "$text (passenger " . ($i + 1) . ')' : $text] = round(array_sum(array_map(fn ($fare) => Passenger::discountOn($claim, $fare), $fares[$i])), 2);
            }
        }

        return $lines;
    }

    /** Tie this browser's checks to the passengers just saved, and keep the amount they were promised. */
    public static function attach(Payment $payment): void
    {
        $checks = self::mine();

        if ($checks->isEmpty()) {
            return;
        }

        $legs = $payment->bookings()->with('passengers', 'schedule.ferries.fares')->orderBy('id')->get();
        $people = $legs[0]->passengers->sortBy('id')->values();

        foreach (session('passengers', []) as $i => $passenger) {
            $check = self::of($passenger, $checks[$i + 1] ?? null);

            if ($check && isset($people[$i]) && in_array($check->state, [self::MATCHED, self::WAITING], true)) {
                $check->update(['passenger_id' => $people[$i]->id, 'amount' => self::worth($payment, $legs, $people[$i], $check->type)]);
            }
        }
    }

    // ----- A saved booking -----

    /** The same person on every leg of the trip. */
    public static function everywhere(Collection $legs, Passenger $person): Collection
    {
        $same = fn ($other) => [$other->first_name, $other->last_name, $other->birthdate] === [$person->first_name, $person->last_name, $person->birthdate];

        return $legs->map(fn ($leg) => $leg->passengers->firstWhere('id', $person->id) ?? $leg->passengers->first($same))->filter()->values();
    }

    /** What this fare type takes off for one person, on every leg of the trip, from what the fares cost when booked. */
    public static function worth(Payment $payment, Collection $legs, Passenger $person, string $type): float
    {
        $worth = 0;

        foreach ($legs->values() as $i => $leg) {
            if ($rider = self::everywhere(collect([$leg]), $person)->first()) {
                $worth += Passenger::discountOn($type, $payment->fareOf($rider, $leg, $i));
            }
        }

        return round($worth, 2);
    }

    /** The newest check of each of these passengers, by passenger id, whichever leg of the trip they are on. */
    public static function forPassengers(iterable $passengers): Collection
    {
        $passengers = collect($passengers);

        if (! self::ready() || $passengers->isEmpty()) {
            return collect();
        }

        $trips = Booking::whereIn('payment_id', Booking::select('payment_id')->whereIn('id', $passengers->pluck('booking_id')->unique()))->pluck('payment_id', 'id');
        $people = Passenger::whereIn('booking_id', $trips->keys())->get()->keyBy('id');
        $who = fn ($person) => implode('|', [$trips[$person->booking_id], $person->first_name, $person->last_name, $person->birthdate]);
        $checks = self::whereIn('passenger_id', $people->keys())->orderBy('id')->get()->keyBy(fn ($check) => $who($people[$check->passenger_id]));

        return $people->only($passengers->pluck('id')->all())->keyBy('id')->map(fn ($person) => $checks[$who($person)] ?? null)->filter();
    }

    /** Claims staff can decide now, the next departure first and trips that have left last. A customer who is still paying online comes later. */
    public function scopeQueue($query)
    {
        $now = now('Asia/Manila');

        return $query->select('discount_checks.*')
            ->join('passengers', 'passengers.id', '=', 'discount_checks.passenger_id')
            ->join('bookings', 'bookings.id', '=', 'passengers.booking_id')
            ->join('schedules', 'schedules.id', '=', 'bookings.schedule_id')
            ->join('payments', 'payments.id', '=', 'bookings.payment_id')
            ->where('discount_checks.state', self::WAITING)
            ->whereIn('bookings.status', ['Pending', 'Paid'])
            ->where(fn ($q) => $q->where('payments.payment_status', 'Paid')
                ->orWhere(fn ($q) => $q->where('payments.payment_status', 'Pending')->where('payments.payment_method', 'Otc')))
            ->orderByRaw('case when schedules.departure_date < ? or (schedules.departure_date = ? and schedules.departure_time <= ?) then 1 else 0 end', [$now->toDateString(), $now->toDateString(), $now->toTimeString()])
            ->orderBy('schedules.departure_date')->orderBy('schedules.departure_time')->orderBy('discount_checks.id');
    }

    /** For the sidebar badge. */
    public static function waitingCount(): int
    {
        return self::ready() ? self::queue()->count() : 0;
    }

    // ----- The pictures -----

    /** Deletes the picture. A file that cannot be deleted now keeps its path, so the next purge tries again. */
    public function dropPicture(): bool
    {
        if (! $this->path) {
            return true;
        }

        $disk = Storage::disk('local');
        $gone = rescue(fn () => ! $disk->exists($this->path) || $disk->delete($this->path), false);

        return $gone && $this->update(['path' => null]);
    }

    /** Pictures go the day after the trip, when the booking is cancelled or the claim refused, and after a day without a booking. */
    public static function purge(): int
    {
        if (! self::ready()) {
            return 0;
        }

        $dropped = 0;
        $live = Booking::select('payment_id')->where('status', '!=', 'Canceled')
            ->whereIn('schedule_id', Schedules::select('id')->where('arrival_date', '>=', now('Asia/Manila')->toDateString()));

        self::whereNotNull('path')->whereNotNull('passenger_id')
            ->where(fn ($q) => $q->where('state', self::REFUSED)
                ->orWhereNotIn('passenger_id', Passenger::select('id')->whereIn('booking_id', Booking::select('id')->whereIn('payment_id', $live))))
            ->eachById(function ($check) use (&$dropped) {
                $dropped += (int) $check->dropPicture();
            });

        self::whereNull('passenger_id')->where('updated_at', '<', now()->subDay())
            ->eachById(function ($check) use (&$dropped) {
                if ($check->dropPicture()) {
                    $check->delete();
                    $dropped++;
                }
            });

        return $dropped;
    }

    /** Tests only: passenger $place of the current session has an ID in this state. */
    public static function fake(int $place, string $type, string $first, string $last, string $state = self::MATCHED): self
    {
        abort_unless(app()->runningUnitTests(), 404);

        return self::create(['visitor' => self::visitor(), 'place' => $place, 'type' => $type, 'first_name' => $first, 'last_name' => $last, 'state' => $state]);
    }
}
