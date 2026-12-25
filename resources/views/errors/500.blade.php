@include('errors.layout', [
    'code' => 500,
    'title' => 'Something broke on our side',
    'text' => 'It is not your fault. Try again in a few minutes. If you were paying, check your booking before you pay again.',
])
