<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $table = 'payments';

    protected $fillable = ['payment_amount', 'depart_total', 'return_total', 'discount_total', 'service_total', 'payment_date', 'payment_method', 'payment_status', 'paymongo_id'];

    /** Money we hold for a trip we could not give (see PaymentGateway::settle). */
    const REFUND_DUE = 'Refund due';

    protected static function booted(): void
    {
        // The booking form copies the booking's status onto its payment; that must not hide money we still owe back.
        static::updating(function (Payment $payment) {
            if ($payment->getOriginal('payment_status') === self::REFUND_DUE && in_array($payment->payment_status, ['Pending', 'Canceled'], true)) {
                $payment->payment_status = self::REFUND_DUE;
            }
        });
    }

    /**
     * What each discounted passenger saved, as Passenger::discountLines() writes it.
     * The rates of the day are not stored, so they are worked out from what was charged; when that cannot be
     * done for certain (rates changed since, or an edited booking) one line gives the total and the names.
     */
    public function discountLines(): array
    {
        $total = (float) $this->discount_total;

        if ($total <= 0) {
            return [];
        }

        $legs = $this->bookings()->with('passengers', 'schedule.ferries.fares')->orderBy('id')->get();
        $people = $legs->first()?->passengers->sortBy('id')->values() ?? collect();
        $discounted = $people->where('discount_type', '!=', 'Regular');

        // Everyone's own fare on every leg
        $fares = fn ($person) => $legs->map(fn ($leg, $i) => ($rider = DiscountCheck::everywhere(collect([$leg]), $person)->first())
            ? $this->fareOf($rider, $leg, $i) : 0)->all();
        $party = $people->map(fn ($person) => [$person->discount_type, $person->first_name, $person->last_name, $fares($person)]);

        $rates = [Passenger::discounts()];
        $full = $discounted->sum(fn ($person) => array_sum($fares($person)));

        if ($full > 0 && $discounted->unique('discount_type')->count() === 1) {
            $rates[] = [$discounted->first()->discount_type => round($total / $full, 4)];
        }

        foreach ($rates as $rate) {
            $lines = Passenger::discountLines($party, $rate);

            if (abs(array_sum($lines) - $total) < 0.01) {
                return $lines;
            }
        }

        return [rtrim('Discount, ' . $discounted->map(fn ($person) => Passenger::shortName($person->first_name, $person->last_name))->implode(' and '), ', ') => $total];
    }

    /**
     * What one passenger's place on leg $i (0 the departure, 1 the return) cost before any discount.
     * With one class it follows from what was charged; a party that mixes classes needs the price of the class today.
     */
    public function fareOf(Passenger $rider, Booking $leg, int $i): float
    {
        return $leg->passengers->unique('accommodation')->count() === 1
            ? (float) ($i ? $this->return_total : $this->depart_total) / $leg->passengers->count()
            : (float) $leg->schedule->ferries->fares->firstWhere('type', $rider->accommodation)?->price;
    }

    // Relationship Has Many
    public function bookings()
    {
        return $this->hasMany(Booking::class, 'payment_id', 'id');
    }
}
