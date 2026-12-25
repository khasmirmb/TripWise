<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ResetPasswordController extends Controller
{
    use ResetsPasswords;

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    public function __construct()
    {
        $this->middleware('throttle:6,1,password-reset')->only('reset');
    }

    // Accounts are stored in lower case
    protected function credentials(Request $request)
    {
        return ['email' => Str::lower($request->input('email'))] + $request->only('password', 'password_confirmation', 'token');
    }

    // One answer for a wrong email and a wrong link, so this form cannot be used to find accounts
    protected function sendResetFailedResponse(Request $request, $response)
    {
        return back()->withInput($request->only('email'))
            ->withErrors(['email' => 'This link does not work for that email, or it has expired. Ask for a new one.']);
    }
}
