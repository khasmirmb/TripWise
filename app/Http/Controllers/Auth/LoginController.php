<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');

        // The trait allows 5 failures a minute per email; this also stops one visitor from trying many emails
        $this->middleware('throttle:20,1,login')->only('login');
    }

    // Accounts are stored in lower case
    protected function credentials(Request $request)
    {
        return ['email' => Str::lower($request->input('email')), 'password' => $request->input('password')];
    }

    // Hook into the trait's login() instead of replacing it: the trait is what
    // throttles failed attempts and regenerates the session id after login.
    protected function authenticated(Request $request, $user)
    {
        return redirect()->route('admin.home')->with('message', 'Welcome back!');
    }
}
