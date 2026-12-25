{{-- Visitors get the public 404 with its ways forward; those lead nowhere for staff, who get the way back to the dashboard --}}
@guest
@include('partials.404')
@else
@include('errors.layout', [
    'code' => 404,
    'title' => 'Nothing is moored here',
    'text' => 'The address may be mistyped, or the record was removed since you last saw it.',
])
@endguest
