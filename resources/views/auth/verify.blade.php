@extends('auth.layout')

@section('title', 'Verify your email address')

@section('content')
@if (session('resent'))
<div role="alert" class="rounded-xl border-2 border-success px-4 py-3 font-medium text-success">A fresh verification link has been sent to your email address.</div>
@endif

<p class="text-base-content/70">Before continuing, please check your email for a verification link.</p>

{{-- Email verification routes are off by default (Auth::routes): only offer the resend when they exist --}}
@if (Route::has('verification.resend'))
<form action="{{ route('verification.resend') }}" method="POST" x-data="{ sending: false }" @submit="sending = true">
    @csrf
    @include('auth.submit', ['label' => 'Send another link', 'busy' => 'Sending'])
</form>
@endif
@endsection
