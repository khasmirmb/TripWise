@extends('auth.layout')

@section('title', 'Choose a new password')

@section('content')
<form action="{{ route('password.update') }}" method="POST" class="space-y-5" x-data="{ sending: false }" @submit="sending = true">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">

    @include('auth.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $email ?? old('email'), 'autocomplete' => 'email', 'autofocus' => true])
    @include('auth.field', ['name' => 'password', 'label' => 'New password', 'type' => 'password', 'autocomplete' => 'new-password'])
    @include('auth.field', ['name' => 'password_confirmation', 'label' => 'Confirm new password', 'type' => 'password', 'autocomplete' => 'new-password'])
    @include('auth.submit', ['label' => 'Reset password', 'busy' => 'Saving'])
</form>
@endsection
