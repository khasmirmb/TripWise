{{-- Payments: the cashier counter and, for who may see revenue, everything received. $table: the component to show --}}
@include('admin.partials.header')

    <div class="mb-5 flex flex-wrap items-center justify-between gap-x-8 gap-y-3">
        <h1 class="font-display text-4xl font-extrabold tracking-tight">Payments</h1>
        @if (Gate::check('collect') && Gate::check('payments'))
            <nav class="bo-seg" aria-label="Payments">
                <a href="{{ route('admin.record.payment') }}" @if ($table === 'till') aria-current="page" @endif>To collect</a>
                <a href="{{ route('admin.record.payment', ['tab' => 'received']) }}" @if ($table !== 'till') aria-current="page" @endif>Received</a>
            </nav>
        @endif
    </div>

    @livewire($table)

@include('admin.partials.footer')
