<?php

namespace App\Services;

use App\Livewire\BookingsTable;
use App\Mail\DiscountDecided;
use App\Models\Booking;
use App\Models\DiscountCheck;
use App\Models\Passenger;
use App\Models\Payment;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Staff decisions about one passenger's discount, and what they do to the money. The caller checks the `bookings` ability.
 * Each method returns a sentence for the clerk, or throws a DomainException with the reason nothing was changed.
 */
class DiscountDesk
{
    public static function approve(DiscountCheck $check, string $reason = 'ID checked by staff.'): string
    {
        return self::change($check->passenger, function (Payment $payment, Collection $legs, Passenger $person) use ($check, $reason) {
            return self::grant($payment, $legs, $person, self::waiting($check), $reason);
        });
    }

    public static function refuse(DiscountCheck $check, string $reason): string
    {
        return DB::transaction(function () use ($check, $reason) {
            $check = self::waiting($check);
            self::decide($check, DiscountCheck::REFUSED, $reason);
            DB::afterCommit(fn () => $check->dropPicture());
            self::tell($check);

            return "Refused. {$check->first_name} {$check->last_name} keeps the regular fare.";
        }, 3);
    }

    /** The desk gives a discount itself, also without an uploaded ID. */
    public static function apply(Passenger $passenger, string $type, string $reason): string
    {
        return self::change($passenger, function (Payment $payment, Collection $legs, Passenger $person) use ($type, $reason) {
            if ($person->discount_type !== 'Regular') {
                throw new \DomainException('This passenger already has a discount. Remove it first.');
            }
            if (empty(Passenger::discounts()[$type])) {
                throw new \DomainException('That discount is not on offer. It is switched on under Settings.');
            }

            // A claim that waits is answered by this, even when the clerk picks another fare than the customer did
            $check = DiscountCheck::where('state', DiscountCheck::WAITING)->whereIn('passenger_id', DiscountCheck::everywhere($legs, $person)->pluck('id'))->lockForUpdate()->first()
                ?? new DiscountCheck(['passenger_id' => $person->id, 'first_name' => $person->first_name, 'last_name' => $person->last_name]);

            if ($check->type !== $type) {
                $check->fill(['type' => $type, 'amount' => DiscountCheck::worth($payment, $legs, $person, $type)]);
            }

            return self::grant($payment, $legs, $person, $check, $reason);
        });
    }

    /** Back to the regular fare. */
    public static function remove(Passenger $passenger, string $reason): string
    {
        return self::change($passenger, function (Payment $payment, Collection $legs, Passenger $person) use ($reason) {
            $type = $person->discount_type;

            if ($type === 'Regular') {
                throw new \DomainException('This passenger has no discount.');
            }

            $rows = DiscountCheck::everywhere($legs, $person);
            $given = DiscountCheck::whereIn('passenger_id', $rows->pluck('id'))->whereIn('state', [DiscountCheck::MATCHED, DiscountCheck::APPROVED])->latest('id')->first();
            $alone = $legs[0]->passengers->where('discount_type', '!=', 'Regular')->count() === 1;
            $amount = min((float) $payment->discount_total, $alone ? (float) $payment->discount_total : ($given?->amount ?: DiscountCheck::worth($payment, $legs, $person, $type)));
            $money = self::money($amount);
            $say = '';

            if ($payment->payment_status === 'Paid') {
                $refund = $given ? Payment::where('paymongo_id', self::reference($given))->lockForUpdate()->first() : null;

                if ($refund?->payment_status === Payment::REFUND_DUE) {
                    // Not sent back yet, so nobody has to pay again. Payment itself refuses to hide a refund, hence the query
                    Payment::whereKey($refund->id)->update(['payment_status' => 'Canceled']);
                    $say = "The refund of $money is cancelled.";
                } elseif (Gate::allows('collect')) {
                    $say = "Take $money from the customer now.";
                    self::taken($payment, $amount);
                } else {
                    throw new \DomainException("The customer has to pay $money for this. Ask someone who takes payments at the counter.");
                }
            }

            Passenger::whereKey($rows->pluck('id'))->update(['discount_type' => 'Regular']);
            $payment->update(['payment_amount' => $payment->payment_amount + $amount, 'discount_total' => $payment->discount_total - $amount]);

            $check = new DiscountCheck(['passenger_id' => $person->id, 'first_name' => $person->first_name, 'last_name' => $person->last_name, 'type' => $type, 'amount' => $amount]);
            self::decide($check, DiscountCheck::REFUSED, $reason);
            $given?->update(['state' => DiscountCheck::REFUSED]); // or the same browser could use it for another booking
            $given && DB::afterCommit(fn () => $given->dropPicture());
            self::tell($check);

            return trim("Discount removed. The booking now costs " . self::money($payment->payment_amount) . ". $say");
        });
    }

    /** Cash taken for a removed discount, written the way CashDesk::takenToday() reads it. */
    private static function taken(Payment $payment, float $amount): void
    {
        $by = auth()->user();

        DB::table('payment_events')->insert([
            'gateway_payment_id' => CashDesk::EVENT . '-' . Str::ulid(), 'payment_id' => $payment->id, 'type' => CashDesk::EVENT, 'amount' => $amount,
            'problem' => json_encode(['by' => $by->id, 'name' => mb_substr(trim("$by->firstname $by->lastname"), 0, 60), 'cash' => $amount, 'change' => 0, 'ref' => 'Discount removed'], JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Runs a change with the payment, its bookings and passengers locked, in the order PaymentGateway::settle() takes them. */
    private static function change(?Passenger $passenger, Closure $do): string
    {
        $paymentId = $passenger?->booking?->payment_id;

        if (! $paymentId) {
            throw new \DomainException('This booking no longer exists.');
        }

        return DB::transaction(function () use ($paymentId, $passenger, $do) {
            $payment = Payment::lockForUpdate()->findOrFail($paymentId);
            $legs = Booking::where('payment_id', $paymentId)->orderBy('id')->lockForUpdate()->get();
            $legs->load(['passengers' => fn ($query) => $query->orderBy('id')->lockForUpdate(), 'schedule.ferries.fares']);
            $person = $legs->flatMap->passengers->firstWhere('id', $passenger->id);

            if (! $person || $legs->contains('status', 'Canceled') || ! in_array($payment->payment_status, ['Pending', 'Paid'], true)) {
                throw new \DomainException('This booking was cancelled or refunded, so its fares can no longer change.');
            }
            // The gateway holds a checkout for the old amount: changing it now would turn their payment into a refund
            if ($payment->payment_status === 'Pending' && $payment->payment_method !== 'Otc') {
                throw new \DomainException('The customer is still paying online. Do this once the payment is in.');
            }
            if ($legs->contains(fn ($leg) => BookingsTable::readOnly($leg))) {
                throw new \DomainException('This trip has departed or boarding has started. Only an administrator can change the fare now.');
            }

            return $do($payment, $legs, $person);
        }, 3);
    }

    /** The claim, locked, if nobody has answered it yet: of two people at once only the first decides. */
    private static function waiting(DiscountCheck $check): DiscountCheck
    {
        $check = DiscountCheck::lockForUpdate()->findOrFail($check->id);

        if ($check->state !== DiscountCheck::WAITING) {
            throw new \DomainException('Already ' . ($check->state === DiscountCheck::APPROVED ? 'approved' : 'refused') . ($check->decided_name ? " by {$check->decided_name}" : '') . '. Nothing was changed.');
        }

        return $check;
    }

    private static function grant(Payment $payment, Collection $legs, Passenger $person, DiscountCheck $check, string $reason): string
    {
        if ($person->discount_type !== 'Regular') {
            throw new \DomainException('This passenger already has a discount.');
        }
        if ($check->type === 'Senior' && ! Passenger::isSenior($person->birthdate, $legs[0]->schedule->departsAt())) {
            throw new \DomainException('This passenger is younger than ' . Passenger::SENIOR_AGE . ' on the day of travel. Correct the date of birth or choose another fare.');
        }

        self::decide($check, DiscountCheck::APPROVED, $reason);

        Passenger::whereKey(DiscountCheck::everywhere($legs, $person)->pluck('id'))->update(['discount_type' => $check->type]);
        $payment->update(['payment_amount' => $payment->payment_amount - $check->amount, 'discount_total' => $payment->discount_total + $check->amount]);
        $name = "{$person->first_name} {$person->last_name}";
        $say = "Approved for $name. The booking now costs " . self::money($payment->payment_amount) . '.';

        // The booking keeps what it costs now; the rest of the money received becomes a refund of its own, so together
        // they stay what the customer paid, also when the booking is cancelled and refunded later.
        if ($payment->payment_status === 'Paid' && $check->amount > 0) {
            $refund = Payment::create([
                'payment_amount' => $check->amount,
                'depart_total' => 0, 'return_total' => 0, 'discount_total' => 0, 'service_total' => 0,
                'payment_date' => $payment->payment_date,
                'payment_method' => $payment->payment_method,
                'payment_status' => Payment::REFUND_DUE,
                'paymongo_id' => self::reference($check),
            ]);

            // Where the payments page finds the reason and the booking of a refund
            DB::table('payment_events')->insert([
                'gateway_payment_id' => $refund->paymongo_id, 'payment_id' => $payment->id, 'type' => 'discount', 'amount' => $check->amount,
                'problem' => Passenger::FARE_TYPES[$check->type]['label'] . ' discount approved after the booking was paid.',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $say .= ' ' . self::money($check->amount) . ' is now listed as a refund to make.';
        }

        self::tell($check, $payment->payment_status === 'Paid');

        return $say;
    }

    private static function reference(DiscountCheck $check): string
    {
        return "discount-{$check->id}";
    }

    private static function decide(DiscountCheck $check, string $state, string $reason): void
    {
        $by = auth()->user();
        $check->fill([
            'state' => $state,
            'reason' => mb_substr($reason, 0, 255),
            'decided_by' => $by->id,
            'decided_name' => trim("{$by->firstname} {$by->lastname}") ?: $by->email,
            'decided_at' => now(),
        ])->save();
    }

    /** After commit, and never fatal: a mail outage must not undo a decision. */
    private static function tell(DiscountCheck $check, bool $refund = false): void
    {
        DB::afterCommit(fn () => rescue(fn () => Mail::to($check->passenger->booking->contactPerson->email)->send(new DiscountDecided($check, $refund))));
    }

    private static function money(float $amount): string
    {
        return '₱ ' . number_format($amount, 2);
    }
}
