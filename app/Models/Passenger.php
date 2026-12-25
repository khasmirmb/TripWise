<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Passenger extends Model
{
    use HasFactory;

    protected $table = 'passengers';

    protected $fillable = ['booking_id', 'first_name', 'middle_name', 'last_name', 'birthdate', 'gender', 'accommodation', 'seat_id', 'discount_type', 'boarded_at'];

    protected $casts = ['boarded_at' => 'datetime'];

    /** Share of the fare taken off, by discount_type. */
    public static function discounts(): array
    {
        return [
            'Regular' => 0,
            'Student' => Setting::get('discount_student') / 100,
            'Senior' => Setting::get('discount_senior') / 100,
            'PWD' => Setting::get('discount_pwd') / 100,
        ];
    }

    /** The fare types as people read them, and what proves each one at the port. */
    const FARE_TYPES = [
        'Regular' => ['label' => 'Regular', 'id' => 'valid ID'],
        'Senior' => ['label' => 'Senior citizen', 'id' => 'senior ID'],
        'PWD' => ['label' => 'PWD', 'id' => 'PWD ID'],
        'Student' => ['label' => 'Student', 'id' => 'school ID'],
    ];

    /** A senior citizen has reached this age on the day of travel. */
    const SENIOR_AGE = 60;

    public static function isSenior(string $birthdate, \Carbon\Carbon $travel): bool
    {
        return \Carbon\Carbon::parse($birthdate)->addYears(self::SENIOR_AGE)->toDateString() <= $travel->toDateString();
    }

    /** Taken off one person's fare on one leg, to the centavo. Every total in the app adds these up. */
    public static function discountOn(?string $type, float $fare, ?array $rates = null): float
    {
        return round($fare * (($rates ?? self::discounts())[$type] ?? 0), 2);
    }

    /**
     * Receipt lines, one per discounted person: ['Senior citizen, Maria S., 20% off' => 61.5].
     *
     * @param  iterable  $party  [discount type, first name, last name, [fare of each leg]] for everyone
     * @param  array|null  $rates  today's, unless the booking was charged others (Payment::discountLines)
     */
    public static function discountLines(iterable $party, ?array $rates = null): array
    {
        $rates ??= self::discounts();
        $lines = [];

        foreach ($party as $i => [$type, $first, $last, $fares]) {
            $amount = round(array_sum(array_map(fn ($fare) => self::discountOn($type, $fare, $rates), $fares)), 2);

            if ($amount > 0) {
                $text = (self::FARE_TYPES[$type]['label'] ?? $type) . ', ' . self::shortName($first, $last) . ', ' . round($rates[$type] * 100, 2) . '% off';
                $lines[isset($lines[$text]) ? "$text (passenger " . ($i + 1) . ')' : $text] = $amount;
            }
        }

        return $lines;
    }

    public static function shortName(string $first, string $last): string
    {
        return trim(ucwords($first) . ' ' . mb_strtoupper(mb_substr($last, 0, 1))) . '.';
    }

    /** False until the boarding column has been migrated. */
    public static function tracksBoarding(): bool
    {
        static $ready = false;

        return $ready = $ready || \Illuminate\Support\Facades\Schema::hasColumn('passengers', 'boarded_at');
    }

    // Inverse Relationship
    public function booking()
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }
    // Inverse Relationship
    public function seat()
    {
        return $this->belongsTo(Seat::class, 'seat_id');
    }
}
