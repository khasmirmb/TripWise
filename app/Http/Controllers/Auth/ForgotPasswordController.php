<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    use SendsPasswordResetEmails;

    public function __construct()
    {
        $this->middleware('throttle:6,1,password')->only('sendResetLinkEmail');
    }

    // Accounts are stored in lower case
    protected function credentials(Request $request)
    {
        return ['email' => Str::lower($request->input('email'))];
    }

    // The same answer whether or not the account exists, so this form cannot be used to find accounts
    protected function sendResetLinkResponse(Request $request, $response)
    {
        return back()->with('status', 'If that email has an account, a link to choose a new password is on its way.');
    }

    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        return $this->sendResetLinkResponse($request, $response);
    }
}
