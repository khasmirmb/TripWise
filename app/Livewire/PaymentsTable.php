<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Url;
use Livewire\Component;

class PaymentsTable extends Component
{
    use BackOfficeTable;

    // payments.payment_method as stored => label shown
    const METHODS = [
        'Gcash' => 'GCash',
        'Paymaya' => 'Maya',
        'Grab_pay' => 'GrabPay',
        'Card' => 'Card',
        'Otc' => 'Over the counter',
    ];

    // payments.payment_status as stored => label shown
    const STATUSES = [
        'Paid' => 'Paid',
        'Pending' => 'Pending',
        Payment::REFUND_DUE => 'Refund due',
        'Refunded' => 'Refunded',
        'Canceled' => 'Cancelled',
    ];

    /** What a ledger line shows of its bookings. */
    private const BOOKINGS = ['bookings:id,payment_id,reference_number,schedule_id,contact_person_id', 'bookings.contactPerson:id,name', 'bookings.schedule:id,departure_port,arrival_port'];

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $method = '';

    /** Only read from a link such as the dashboard's: mount() turns it into the two days below. */
    #[Url]
    public string $month = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    protected function ability(): string
    {
        return 'payments';
    }

    public function mount(): void
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month)) {
            $start = Carbon::createFromFormat('!Y-m', $this->month);
            $this->showDays($start->toDateString(), $start->copy()->endOfMonth()->toDateString(), $this->status);
            // The address keeps the month until other days are picked, so a reload shows the same list
            $this->month = $start->format('Y-m');
        }
    }

    public function updatedFrom(): void
    {
        $this->month = '';
    }

    public function updatedTo(): void
    {
        $this->month = '';
    }

    public static function methodLabel(?string $method): string
    {
        return self::METHODS[ucfirst(strtolower((string) $method))] ?? (string) $method;
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'method', 'month', 'from', 'to');
        $this->resetPage();
    }

    public function showDays(string $from, string $to, string $status = ''): void
    {
        [$this->from, $this->to, $this->status, $this->month] = [$from, $to, $status, ''];
        $this->resetPage();
    }

    /** The money for a refund has been sent back. Not for everyone who sees payments: whoever cancels a sale must not also sign off its refund. */
    public function markRefunded(int $id): void
    {
        abort_unless(Gate::allows('refunds'), 403);

        // One statement that names the old status: two clicks, or two officers at once, record it only once
        $done = Payment::whereKey($id)->where('payment_status', Payment::REFUND_DUE)->update(['payment_status' => 'Refunded']);

        session()->now($done ? 'success' : 'error', $done ? 'The refund is recorded.' : 'This refund was already recorded, or there is nothing to refund on this payment.');
    }

    /** The filtered ledger as a spreadsheet. Livewire checks ability() before this runs. */
    public function export()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // Excel reads the file as UTF-8 only with this mark
            fputcsv($out, ['Date', 'Booking', 'Contact', 'Route', 'Method', 'Status', 'Fares', 'Vehicles and cargo', 'Discount', 'Service charge', 'Total', 'Gateway reference', 'Refund reason'], escape: '');

            // shortcut: Livewire sends a download as one response held in memory, move to a route if exports reach tens of thousands of rows
            $this->ledger()->chunk(500, function ($payments) use ($out) {
                foreach ($this->withRefunds($payments) as $payment) {
                    fputcsv($out, array_map([self::class, 'cell'], [
                        self::day($payment)->toDateString(),
                        $payment->bookings->pluck('reference_number')->join(', '),
                        $payment->bookings->first()?->contactPerson?->name,
                        self::route($payment),
                        self::methodLabel($payment->payment_method),
                        self::STATUSES[$payment->payment_status] ?? $payment->payment_status,
                        ...array_map(fn ($amount) => number_format($amount, 2, '.', ''), [
                            $payment->depart_total + $payment->return_total,
                            self::cargo($payment),
                            $payment->discount_total,
                            $payment->service_total,
                            $payment->payment_amount,
                        ]),
                        $payment->paymongo_id,
                        $payment->reason,
                    ]), escape: '');
                }
            });

            fclose($out);
        }, 'payments-' . now('Asia/Manila')->toDateString() . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A spreadsheet runs a cell that starts with = + - or @ as a formula: a leading quote keeps it text. */
    private static function cell(?string $value): string
    {
        return ! is_numeric($value) && preg_match('/^\s*[=+\-@]/', (string) $value) ? "'" . $value : (string) $value;
    }

    /** The day a payment counts on: when it was paid, or while unpaid the Manila day it was made. */
    public static function day(Payment $payment): Carbon
    {
        return $payment->payment_date ? Carbon::parse($payment->payment_date) : $payment->created_at->copy()->timezone('Asia/Manila');
    }

    /**
     * Vehicles and cargo have no column of their own: they are what the total holds beyond fares, discount and
     * service charge. A row without fares is money that came in by itself, to be refunded.
     */
    public static function cargo(Payment $payment): float
    {
        return $payment->depart_total + $payment->return_total <= 0 ? 0 : max(0, round($payment->payment_amount - $payment->depart_total - $payment->return_total + $payment->discount_total - $payment->service_total, 2));
    }

    public static function route(Payment $payment): string
    {
        $schedule = $payment->bookings->first()?->schedule;

        return $schedule ? "{$schedule->departure_port} to {$schedule->arrival_port}" . ($payment->bookings->count() > 1 ? ' and back' : '') : '';
    }

    /** Payments counted between two Manila days, both included; an empty day leaves that side open. See day(). */
    private function between($query, string $from, string $to)
    {
        $side = fn ($operator, $day) => $query->where(fn ($q) => $q
            ->where('payment_date', $operator, $day->toDateString())
            ->orWhere(fn ($q) => $q->whereNull('payment_date')->where('created_at', $operator, $day->copy()->utc())));

        if ($from !== '') {
            $side('>=', Carbon::parse($from, 'Asia/Manila'));
        }
        if ($to !== '') {
            $side('<', Carbon::parse($to, 'Asia/Manila')->addDay());
        }

        return $query;
    }

    /**
     * Gives every refund on these payments its `reason` and what the gateway `received`, and one without a booking of
     * its own the bookings the money was meant for.
     */
    private function withRefunds($payments)
    {
        $refunds = $payments->whereIn('payment_status', [Payment::REFUND_DUE, 'Refunded']);

        if ($refunds->isEmpty()) {
            return $payments;
        }

        $known = Schema::hasTable('payment_events');
        $events = $known ? DB::table('payment_events')->whereIn('gateway_payment_id', $refunds->pluck('paymongo_id')->filter())->get()->keyBy('gateway_payment_id') : collect();
        $meant = Payment::with(self::BOOKINGS)->findMany($events->pluck('payment_id'));

        foreach ($refunds as $payment) {
            $event = $events[$payment->paymongo_id] ?? null;
            $payment->received = $event?->amount;
            // The gateway always says what was wrong; without that the booking was cancelled at the desk
            $payment->reason = $event?->problem ?? ($known || ! $payment->paymongo_id ? 'Cancelled by staff.' : 'No reason was saved. Customer service can find it in Messages under the gateway reference.');

            if ($event && $payment->bookings->isEmpty()) {
                $payment->setRelation('bookings', $meant->find($event->payment_id)?->bookings ?? collect());
            }
        }

        return $payments;
    }

    private function searched()
    {
        $query = Payment::query();
        $events = Schema::hasTable('payment_events');

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('paymongo_id', 'like', "%$word%")
                ->orWhere('payment_amount', 'like', "%$word%")
                // A refund without a booking of its own is found by the booking it was meant for
                ->when($events, fn ($q) => $q->orWhereIn('paymongo_id', DB::table('payment_events')->select('gateway_payment_id')
                    ->join('bookings', 'bookings.payment_id', '=', 'payment_events.payment_id')
                    ->whereNotNull('problem')->where('reference_number', 'like', "%$word%")))
                ->orWhereHas('bookings', fn ($b) => $b
                    ->where('reference_number', 'like', "%$word%")
                    ->orWhereHas('contactPerson', fn ($c) => $c->where('name', 'like', "%$word%"))));
        }

        return $query;
    }

    private function ofMethod($query)
    {
        // The column holds "gcash" and "Gcash" alike
        return $query->when(isset(self::METHODS[$this->method]), fn ($q) => $q->whereIn('payment_method', [$this->method, strtolower($this->method)]));
    }

    /** The filters' days, with anything that is not a real date dropped and a reversed range put right. */
    private function days(): array
    {
        $days = array_map(fn ($day) => validator(['day' => $day], ['day' => 'date_format:Y-m-d'])->passes() ? $day : '', [$this->from, $this->to]);

        return $days[0] !== '' && $days[1] !== '' && $days[0] > $days[1] ? array_reverse($days) : $days;
    }

    /** Every filter applied, newest first: what the page lists and what the export holds. */
    private function ledger()
    {
        return $this->between($this->ofMethod($this->searched()), ...$this->days())
            ->when(isset(self::STATUSES[$this->status]), fn ($q) => $q->where('payment_status', $this->status))
            ->with(self::BOOKINGS)
            ->orderByRaw('coalesce(payment_date, created_at) desc')->orderByDesc('id');
    }

    public function render()
    {
        $today = now('Asia/Manila');
        $month = [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()];

        $paid = fn () => $this->searched()->where('payment_status', 'Paid');
        $in = fn ($status) => $this->between($this->ofMethod($this->searched()), ...$this->days())->where('payment_status', $status);
        $holding = fn ($q) => $q->holding();

        // Not narrowed by the chosen method, so the other methods stay there to pick
        $methods = $this->between($paid(), ...$this->days())->toBase()
            ->selectRaw('payment_method, count(*) as payments, sum(payment_amount) as amount')->groupBy('payment_method')->get()
            ->groupBy(fn ($row) => ucfirst(strtolower($row->payment_method)))
            ->map(fn ($rows) => ['payments' => (int) $rows->sum('payments'), 'amount' => (float) $rows->sum('amount')]);

        $payments = $this->paged($this->ledger());
        $this->withRefunds($payments->getCollection());

        return view('livewire.payments-table', [
            'payments' => $payments,
            // One sum per status, never across them: paid, unpaid and refunded money do not add up to anything
            'totals' => $this->ledger()->toBase()->reorder()->groupBy('payment_status')
                ->selectRaw('payment_status, count(*) as payments, sum(discount_total) as discount, sum(service_total) as service, sum(payment_amount) as amount')->get()->keyBy('payment_status'),
            'days' => $this->days(),
            'today' => $today,
            'thisMonth' => $month,
            'todayTotal' => $this->between($this->ofMethod($paid()), $today->toDateString(), $today->toDateString())->sum('payment_amount'),
            'monthTotal' => $this->between($this->ofMethod($paid()), ...$month)->sum('payment_amount'),
            'owed' => $in('Pending')->whereHas('bookings', $holding)->sum('payment_amount'),
            'lapsed' => $in('Pending')->whereDoesntHave('bookings', $holding)->sum('payment_amount'),
            'refunds' => $in(Payment::REFUND_DUE)->toBase()->selectRaw('count(*) as payments, sum(payment_amount) as amount')->first(),
            'methods' => $methods,
            'collected' => isset(self::METHODS[$this->method]) ? $methods[$this->method] ?? ['payments' => 0, 'amount' => 0.0] : ['payments' => $methods->sum('payments'), 'amount' => $methods->sum('amount')],
        ]);
    }
}
