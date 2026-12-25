@php $wait = (int) ($exception->getHeaders()['Retry-After'] ?? 60); @endphp
@include('errors.layout', [
    'code' => 429,
    'title' => 'Too many tries at once',
    'text' => 'Wait ' . ($wait > 90 ? ceil($wait / 60) . ' minutes' : "$wait seconds") . ', then try again. Nothing you already booked is affected.',
])
