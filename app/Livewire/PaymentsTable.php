<?php

namespace App\Livewire;

use App\Livewire\Concerns\BackOfficeTable;
use App\Models\Payment;
use Carbon\Carbon;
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

    const STATUSES = ['Paid', 'Pending', 'Canceled'];

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $method = '';

    #[Url]
    public string $month = '';

    public static function methodLabel(?string $method): string
    {
        return self::METHODS[ucfirst(strtolower((string) $method))] ?? (string) $method;
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'method', 'month');
        $this->resetPage();
    }

    public function render()
    {
        $query = Payment::query()
            ->when(in_array($this->status, self::STATUSES, true), fn ($q) => $q->where('payment_status', $this->status))
            ->when(isset(self::METHODS[$this->method]), fn ($q) => $q->where('payment_method', $this->method))
            ->when(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month), function ($q) {
                $start = Carbon::createFromFormat('!Y-m', $this->month);
                $q->whereBetween('created_at', [$start, $start->copy()->endOfMonth()]);
            });

        foreach ($this->words($this->search) as $word) {
            $query->where(fn ($q) => $q
                ->where('paymongo_id', 'like', "%$word%")
                ->orWhere('payment_amount', 'like', "%$word%")
                ->orWhereHas('bookings', fn ($b) => $b->where('reference_number', 'like', "%$word%")));
        }

        return view('livewire.payments-table', [
            'payments' => (clone $query)->with('bookings:id,payment_id,reference_number')->latest()->latest('id')->paginate(10),
            'total' => (clone $query)->sum('payment_amount'),
            'paidTotal' => (clone $query)->where('payment_status', 'Paid')->sum('payment_amount'),
            'months' => collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->subMonths($i)),
        ]);
    }
}
