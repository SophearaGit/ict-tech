<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\GoogleLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request)
    {
        // Checked first: with a setting missing, Google would show its own "Access blocked" page.
        if (! GoogleLogin::isSetUp()) {
            Log::warning('Google sign-in is not set up. Missing settings: '.implode(', ', GoogleLogin::missingSettings()).' (set the GOOGLE_* values in .env, then run php artisan config:clear).');

            return redirect()->route('account')->with('auth_error', 'Google sign-in is not available right now. Please use your email and password.');
        }

        $redirect = $request->query('redirect');
        if (is_string($redirect) && preg_match('#^/[\w\-/]*$#', $redirect)) {
            $request->session()->put('post_google_login_redirect', $redirect);
        } else {
            $request->session()->forget('post_google_login_redirect');
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request)
    {
        $redirect = $request->session()->pull('post_google_login_redirect');

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable) {
            return redirect()->route('account')->with('auth_error', 'Google sign-in failed. Please try again.');
        }

        $email = $googleUser->getEmail();

        if (! $email) {
            return redirect()->route('account')->with('auth_error', 'Your Google account has no email we can use.');
        }

        $user = User::firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->name = $googleUser->getName() ?: ($googleUser->getNickname() ?: 'Google User');
            $user->password = Str::random(40);
            $user->is_admin = false;
        }

        // A password sign-up never proves the email is the person's own, so on such an account the password
        // may belong to someone else (who signed up with this email first). Google just proved the email, so
        // the old password is thrown away; the owner can set a new one with "Forgot password".
        $replacedPassword = $user->exists && $user->email_verified_at === null;
        if ($replacedPassword) {
            $user->password = Str::random(40);
        }

        $user->email_verified_at ??= now();
        $user->save();

        Auth::login($user);
        $request->session()->regenerate();

        $response = redirect()->route('account', $redirect ? ['redirect' => $redirect] : []);

        return $replacedPassword
            ? $response->with('auth_notice', 'Your Google account is now linked. For your security the password set before was removed; use "Forgot password" if you want to sign in with a password again.')
            : $response;
    }
}
