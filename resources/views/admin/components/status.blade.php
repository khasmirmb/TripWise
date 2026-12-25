{{-- Status pill: @include('admin.components.status', ['status' => $booking->status])
     A hairline pill with a coloured dot, so it reads in both themes and without colour. --}}
@php
    $tone = match (true) {
        in_array($status, ['Paid', 'Completed', 'Boarded', 'Open']) => 'success',
        in_array($status, ['Pending', 'Unpaid', 'In Progress', 'Boarding', 'Boarding closed', 'Refund due']) => 'warning',
        in_array($status, ['Canceled', 'Cancelled', 'Failed', 'Expired']) => 'error',
        default => 'neutral',
    };
@endphp
<span @class([
    'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border bg-base-100 px-2.5 py-0.5 text-xs font-semibold text-base-content',
    'border-success/50' => $tone === 'success',
    'border-warning/60' => $tone === 'warning',
    'border-error/50' => $tone === 'error',
    'border-base-content/20' => $tone === 'neutral',
])><span @class([
    'size-2 rounded-full',
    'bg-success' => $tone === 'success',
    'bg-warning' => $tone === 'warning',
    'bg-error' => $tone === 'error',
    'bg-base-content/40' => $tone === 'neutral',
]) aria-hidden="true"></span>{{ $status === 'Canceled' ? 'Cancelled' : $status }}</span>
