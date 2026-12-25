<?php

namespace App\Services;

use App\Http\Controllers\AdminBookingController;
use App\Livewire\BookingsTable;
use App\Mail\BookingConfirmation;
use App\Mail\ReturnBookingConfirmation;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Schedules;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Money taken at the counter. The only place that turns an unpaid booking into a paid one for a cashier. */
class CashDesk
{
    /** payment_events.type of money taken here. Its `problem` column holds what note() writes: who, cash, change, reference. */
    const EVENT = 'counter';

    const USED = 'This reference was already used for another booking. Check it with the customer.';

    /**
     * Take the whole amount for a booking, both legs of a round trip at once. Throws a DomainException with a
     * sentence for the cashier when that cannot be done. $shown is the amount on the cashier's screen: it is only
     * compared, the amount charged is the one in the database.
     */
    public static function take(int $bookingId, string $method, float $shown, float $cash = 0, string $reference = ''): array
    {
        Gate::authorize('collect');

        $found = Booking::findOrFail($bookingId);

        $legs = collect();

        $take = function () use ($found, $method, $shown, $cash, $reference, &$legs) {
            // Locks before any plain read, in the order PaymentGateway::settle() takes them: whoever is second sees what the first did
            $payment = Payment::lockForUpdate()->findOrFail($found->payment_id);
            $legs = Booking::where('payment_id', $payment->id)->orderBy('id')->lockForUpdate()->get();
            $sailings = Schedules::whereKey($legs->pluck('schedule_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $legs->load(['passengers' => fn ($query) => $query->lockForUpdate(), 'schedule.ferries.fares', 'contactPerson']);

            if ($why = self::refusal($payment, $legs)) {
                throw new \DomainException($why);
            }

            foreach ($legs as $leg) {
                $sailing = $sailings[$leg->schedule_id];

                // Its places are only certain while the hold runs; after that somebody else may have them
                if (! $sailing->isOpen() || ! Booking::holding()->whereKey($leg->id)->exists()) {
                    if ($why = AdminBookingController::doesNotFit($leg, $sailing)) {
                        throw new \DomainException("$why No money was taken. Sell a new ticket on another sailing.");
                    }
                }
            }

            $due = round((float) $payment->payment_amount, 2);

            if (abs($due - $shown) >= 0.005) {
                throw new \DomainException('The amount changed to ' . self::money($due) . ' while this was open. Check it, then take the payment.');
            }

            $change = $method === 'Otc' ? round($cash - $due, 2) : 0.0;

            if ($change < 0) {
                throw new \DomainException(self::money(-$change) . ' short. The amount due is ' . self::money($due) . '.');
            }

            // One receipt pays for one booking. The key is unique in the table, so two cashiers at once cannot both use it
            $receiptKey = $reference === '' ? null : self::EVENT . '-' . strtolower($method . '-' . preg_replace('/[^\pL\pN]/u', '', $reference));
            $ledger = Schema::hasTable('payment_events');
            $usedBy = $receiptKey && $ledger ? DB::table('payment_events')->where('gateway_payment_id', $receiptKey)->first('payment_id') : null;

            if ($usedBy && $usedBy->payment_id != $payment->id) {
                throw new \DomainException(self::USED);
            }

            $legs->each->update(['status' => 'Paid']);
            $payment->update(['payment_status' => 'Paid', 'payment_method' => $method, 'payment_date' => now('Asia/Manila')->toDateString()]);

            $by = auth()->user();

            if ($ledger) {
                DB::table('payment_events')->insert([
                    'gateway_payment_id' => $receiptKey && ! $usedBy ? $receiptKey : self::EVENT . '-' . Str::ulid(),
                    'payment_id' => $payment->id,
                    'type' => self::EVENT,
                    'amount' => $due,
                    'problem' => self::note($by, $method === 'Otc' ? $cash : null, $change, $reference),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return [
                'booking' => $found->id,
                'legs' => $legs->pluck('reference_number', 'id')->all(),
                'method' => $method,
                'due' => $due,
                'cash' => $method === 'Otc' ? $cash : null,
                'change' => $change,
                'reference' => $reference,
                'by' => $by->firstname ?: $by->email,
                'at' => now('Asia/Manila')->format('M j, Y g:i A'),
            ];
        };

        try {
            $receipt = DB::transaction($take, 3);
        } catch (UniqueConstraintViolationException) {
            throw new \DomainException(self::USED);
        }

        // The paid tickets, as after an online payment. After commit, and never fatal: a mail outage must not undo a payment
        foreach ($legs->filter(fn ($leg) => filled($leg->contactPerson?->email))->values() as $i => $leg) {
            $mailable = $i === 0 ? BookingConfirmation::class : ReturnBookingConfirmation::class;
            rescue(fn () => Mail::to($leg->contactPerson->email)->send(new $mailable($leg)));
        }

        return $receipt;
    }

    /** Why this payment cannot be taken, before looking at the room on board; null when it can. */
    public static function refusal(Payment $payment, $legs): ?string
    {
        return match (true) {
            $payment->payment_status === 'Paid' => 'This booking is already paid. Do not take the money again.',
            in_array($payment->payment_status, [Payment::REFUND_DUE, 'Refunded'], true) => 'The money for this booking was refunded or is waiting to be. Make a new booking.',
            $payment->payment_status !== 'Pending' || $legs->contains(fn ($leg) => $leg->status !== 'Pending') => 'This booking was cancelled, or its time to pay ran out. Sell a new ticket instead.',
            (bool) $payment->paymongo_id => 'The gateway already has money for this booking. Ask a supervisor to look at it.',
            $legs->contains(fn ($leg) => BookingsTable::readOnly($leg)) => 'This trip has departed or boarding has started. Only an administrator can change it.',
            default => null,
        };
    }

    /** What this person took today (Manila), newest first; empty until payment_events is migrated. */
    public static function takenToday(User $by)
    {
        return Schema::hasTable('payment_events')
            ? DB::table('payment_events')->where('type', self::EVENT)
                ->where('created_at', '>=', now('Asia/Manila')->startOfDay()->utc())
                ->where('problem', 'like', '{"by":' . $by->id . ',%')
                ->latest('id')->get(['payment_id', 'amount', 'created_at'])
            : collect();
    }

    private static function note(User $by, ?float $cash, float $change, string $reference): string
    {
        // `by` first: takenToday() looks for it there. The column holds 255 characters
        return json_encode(array_filter(['by' => $by->id, 'name' => mb_substr(trim("{$by->firstname} {$by->lastname}"), 0, 60), 'cash' => $cash, 'change' => $cash === null ? null : $change, 'ref' => $reference], fn ($value) => $value !== null && $value !== ''), JSON_UNESCAPED_UNICODE);
    }

    public static function money(float $amount): string
    {
        return '₱ ' . number_format($amount, 2);
    }
}
