<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    protected $table = 'bookings';

    protected $fillable = ['schedule_id', 'contact_person_id', 'payment_id', 'trip_type', 'status', 'reference_number', 'notified_at'];

    protected $casts = ['notified_at' => 'datetime'];

    public static function newReference(): string
    {
        do {
            $reference = \Illuminate\Support\Str::random(4) . '-' . \Illuminate\Support\Str::random(11);
        } while (static::where('reference_number', $reference)->exists());

        return $reference;
    }

    /** How long a new unpaid booking keeps its seats and deck space at the gateway. */
    public static function holdMinutes(): int
    {
        return Setting::get('hold_online_minutes');
    }

    /** The same for a booking to be paid at the port. */
    public static function counterHoldMinutes(): int
    {
        return Setting::get('hold_counter_hours') * 60;
    }

    /** A length of time as people say it: "30 minutes", "1 hour", "36 hours", "2 days". */
    public static function inWords(int $minutes): string
    {
        [$count, $unit] = match (true) {
            $minutes >= 2880 && $minutes % 1440 === 0 => [$minutes / 1440, 'day'],
            $minutes >= 60 && $minutes % 60 === 0 => [$minutes / 60, 'hour'],
            default => [$minutes, 'minute'],
        };

        return "$count " . \Illuminate\Support\Str::plural($unit, $count);
    }

    /**
     * Unpaid bookings still inside their hold. Changing the hold under Settings is for bookings made from then
     * on: older ones keep the time their confirmation email promised.
     * shortcut: after two changes in a row older bookings get the longest of their holds, store the end on each
     * booking if that ever matters
     */
    private static function insideHold($query, string $setting, int $minutes)
    {
        $change = Setting::lastChange($setting);

        return $query
            ->where(fn ($q) => $q
                ->where('bookings.created_at', '>', now()->subMinutes($minutes))
                ->when($change, fn ($q) => $q->where('bookings.created_at', '>=', $change['at'])))
            ->when($change, fn ($q) => $q->orWhere(fn ($q) => $q
                ->where('bookings.created_at', '<', $change['at'])
                ->where('bookings.created_at', '>', now()->subMinutes($change['minutes']))));
    }

    /** Bookings that take up room on a sailing: paid ones, and unpaid ones whose hold has not run out. */
    public function scopeHolding($query)
    {
        return $query->where(fn ($q) => $q
            ->where('bookings.status', 'Paid')
            ->orWhere(fn ($q) => $q
                ->where('bookings.status', 'Pending')
                ->where(fn ($q) => $q
                    ->where(fn ($q) => $q
                        ->where(fn ($q) => self::insideHold($q, 'hold_online_minutes', self::holdMinutes()))
                        ->whereDoesntHave('payment', fn ($q) => $q->where('payment_method', 'Otc')))
                    ->orWhere(fn ($q) => $q
                        ->where(fn ($q) => self::insideHold($q, 'hold_counter_hours', self::counterHoldMinutes()))
                        ->whereHas('payment', fn ($q) => $q->where('payment_method', 'Otc'))))));
    }

    /**
     * Ids of this visitor's own unpaid online attempt. It is replaced when they press Pay again
     * (see PaymentController), so its places are still theirs to choose.
     */
    public static function replaceable(): array
    {
        return static::whereKey(array_filter([session('depart_book_id'), session('return_book_id')]))
            ->where('status', 'Pending')
            ->whereHas('payment', fn ($query) => $query->where('payment_method', '!=', 'Otc'))
            ->pluck('id')->all();
    }

    /** When an unpaid booking gives its places back: the end of its hold, or the departure if that comes first. */
    public function heldUntil(): \Carbon\Carbon
    {
        $counter = $this->payment?->payment_method === 'Otc';
        $change = Setting::lastChange($counter ? 'hold_counter_hours' : 'hold_online_minutes');
        $minutes = match (true) {
            $change && $this->created_at->lt($change['at']) => $change['minutes'],
            $counter => self::counterHoldMinutes(),
            default => self::holdMinutes(),
        };

        return $this->created_at->copy()->addMinutes($minutes)->min($this->schedule->departsAt())->timezone('Asia/Manila');
    }

    private static function plainReference(?string $reference): string
    {
        return strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string) $reference));
    }

    /** Is this the booking's reference? Capitals, spaces and dashes do not matter: people retype it from paper. */
    public function matchesReference(?string $typed): bool
    {
        return hash_equals(self::plainReference($this->reference_number), self::plainReference($typed));
    }

    /** Find a booking by a reference as a person typed it. */
    public static function findByReference(string $typed): ?self
    {
        $plain = self::plainReference($typed);

        // LIKE ignores case on MySQL and SQLite alike, and $plain cannot hold a wildcard
        return static::where('reference_number', trim($typed))
            ->orWhere('reference_number', 'like', substr($plain, 0, 4) . '-' . substr($plain, 4))
            ->first();
    }

    /**
     * Why this booking cannot be rebooked onto a sailing, as a sentence for the customer; null when it can.
     * Without a sailing it only answers whether the booking can be rebooked at all.
     * To act on the answer, call it in a transaction with this booking and the sailing locked.
     *
     * @param  array|null  $seatsLeft  Schedules::seatsLeft() of the sailings, when checking a whole list
     * @param  array|null  $room  BookingCargo::room() of the sailings, likewise
     */
    public function rebookBlockedBecause(?Schedules $to = null, ?array $seatsLeft = null, ?array $room = null): ?string
    {
        $from = $this->schedule;

        if ($this->status !== 'Paid') {
            return 'Only paid bookings can be rebooked.';
        }
        if (! $from->departsAt()->isFuture()) {
            return 'This booking can no longer be rebooked because its sailing has already departed.';
        }
        // Loaded rows, not a query: a list asks this for every sailing on it
        if ($this->passengers->whereNotNull('boarded_at')->isNotEmpty()) {
            return 'This booking can no longer be rebooked because a passenger has already boarded.';
        }
        if ($this->cargoLines()->whereNotNull('loaded_at')->isNotEmpty()) {
            return 'This booking can no longer be rebooked because its vehicle or cargo is already loaded on the ferry.';
        }
        if (! $to) {
            return null;
        }

        if ($to->id === $from->id) {
            return 'This booking is already on that sailing. Please choose another sailing.';
        }
        if (! $to->isOpen()) {
            return 'That sailing is no longer open for booking. Please choose another sailing.';
        }
        // Same vessel, so the same fares: only the rebooking fee is due (see guidelines/rebooking)
        if ($to->departure_port !== $from->departure_port || $to->arrival_port !== $from->arrival_port || $to->ferry_id != $from->ferry_id) {
            return 'A booking can only move to a sailing of the same vessel on the same route.';
        }

        // The other half of a round trip: the departure booking is created first, the return second
        foreach ($this->legs->loadMissing('schedule')->where('id', '!=', $this->id)->where('status', 'Paid') as $leg) {
            [$out, $back] = $this->id < $leg->id ? [$to, $leg->schedule] : [$leg->schedule, $to];

            // The same order Schedules::chosen() asks of a new round trip
            if ("{$back->departure_date} {$back->departure_time}" <= "{$out->arrival_date} {$out->arrival_time}") {
                return $this->id < $leg->id
                    ? 'That sailing arrives after your return trip leaves. Choose an earlier one, or move your return trip first.'
                    : 'That sailing leaves before your departure trip arrives. Choose a later one, or move your departure trip first.';
            }
        }

        $to->loadMissing('ferries.fares');
        $left = ($seatsLeft ?? Schedules::seatsLeft(collect([$to])))[$to->id] ?? [];

        foreach ($this->passengers->countBy('accommodation') as $class => $count) {
            if (! isset($left[$class])) {
                return "That sailing does not offer $class. Please choose another sailing.";
            }
            if ($left[$class] < $count) {
                return "That sailing does not have enough $class seats left. Please choose another sailing.";
            }
        }

        if ($this->cargoLines()->isNotEmpty() && $full = BookingCargo::doesNotFit(($room ?? BookingCargo::room(collect([$to])))[$to->id], $this->cargoLines())) {
            return "Your vehicles or cargo do not fit on that sailing. $full Please choose another sailing.";
        }

        return null;
    }

    // Relationship has many
    public function passengers()
    {
        return $this->hasMany(Passenger::class, 'booking_id', 'id');
    }

    /** Both halves of a round trip, paid as one; only itself for a one-way trip. */
    public function legs()
    {
        return $this->hasMany(Booking::class, 'payment_id', 'payment_id');
    }

    public function cargo()
    {
        return $this->hasMany(BookingCargo::class);
    }

    /** Vehicles and cargo on this booking; empty until the cargo migration has been run. */
    public function cargoLines()
    {
        return CargoRate::ready() ? $this->cargo : collect();
    }

    // Inverse relationships
    public function schedule()
    {
        return $this->belongsTo(Schedules::class, 'schedule_id');
    }

    public function contactPerson()
    {
        return $this->belongsTo(ContactPerson::class, 'contact_person_id');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
