@extends('auth.layout')

@section('title', 'Confirm your password')

@section('content')
<p class="text-base-content/70">Please confirm your password before continuing.</p>

<form action="{{ route('password.confirm') }}" method="POST" class="space-y-5" x-data="{ sending: false }" @submit="sending = true">
    @csrf
    @include('auth.field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'autocomplete' => 'current-password', 'autofocus' => true])
    @include('auth.submit', ['label' => 'Confirm password', 'busy' => 'Checking'])
</form>

@if (Route::has('password.request'))
<a href="{{ route('password.request') }}" class="link">Forgot password?</a>
@endif
@endsection
