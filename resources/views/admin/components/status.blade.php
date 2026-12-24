{{-- Status pill: @include('admin.components.status', ['status' => $booking->status])
     Tinted ground, ink text and a coloured dot, so it reads in both themes and without colour. --}}
@php
    $tone = match (true) {
        in_array($status, ['Paid', 'Completed']) => 'success',
        in_array($status, ['Pending', 'In Progress', 'Boarding soon']) => 'warning',
        in_array($status, ['Canceled', 'Cancelled', 'Refunded']) => 'error',
        default => 'neutral',
    };
@endphp
<span @class([
    'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-semibold text-base-content',
    'border-success/30 bg-success/10' => $tone === 'success',
    'border-warning/40 bg-warning/15' => $tone === 'warning',
    'border-error/30 bg-error/10' => $tone === 'error',
    'border-base-300 bg-base-200' => $tone === 'neutral',
])><span @class([
    'size-1.5 rounded-full',
    'bg-success' => $tone === 'success',
    'bg-warning' => $tone === 'warning',
    'bg-error' => $tone === 'error',
    'bg-base-content/40' => $tone === 'neutral',
]) aria-hidden="true"></span>{{ $status === 'Canceled' ? 'Cancelled' : $status }}</span>
