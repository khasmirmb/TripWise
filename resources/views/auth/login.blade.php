@extends('auth.layout')

@section('title', 'Staff sign in')

@section('content')
<p class="text-base-content/70">For {{ config('app.name', 'TripWise') }} staff and administrators.</p>

<form action="{{ route('login') }}" method="POST" class="space-y-5" x-data="{ sending: false }" @submit="sending = true">
    @csrf
    @include('auth.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => old('email'), 'autocomplete' => 'email', 'autofocus' => true])
    @include('auth.field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'autocomplete' => 'current-password'])

    <div class="flex flex-wrap items-center justify-between gap-3">
        <label class="group flex cursor-pointer items-center gap-3 font-medium">
            <input type="checkbox" name="remember" class="peer sr-only" {{ old('remember') ? 'checked' : '' }}>
            <span class="flex size-6 items-center justify-center rounded-md border-2 border-base-300 bg-base-100 text-transparent transition duration-150 ease-out group-hover:border-base-content/50 group-active:scale-90 peer-checked:border-base-content peer-checked:bg-base-content peer-checked:text-base-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary" aria-hidden="true">
                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
            </span>
            Remember me
        </label>
        @if (Route::has('password.request'))
        <a href="{{ route('password.request') }}" class="link">Forgot password?</a>
        @endif
    </div>

    @include('auth.submit', ['label' => 'Sign in', 'busy' => 'Signing in'])
</form>
@endsection
