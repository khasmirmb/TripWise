@extends('auth.layout')

@section('title', 'Reset your password')

@section('content')
<p class="text-base-content/70">Enter the email of your staff account and we will send you a link to choose a new password.</p>

<form action="{{ route('password.email') }}" method="POST" class="space-y-5" x-data="{ sending: false }" @submit="sending = true">
    @csrf
    @include('auth.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => old('email'), 'autocomplete' => 'email', 'autofocus' => true])
    @include('auth.submit', ['label' => 'Send reset link', 'busy' => 'Sending'])
</form>

<a href="{{ route('login') }}" class="link">Back to sign in</a>
@endsection
