<?php

namespace App\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Every limit on things an attacker could repeat by script: guessing a password or a 6-digit reset code,
 * flooding someone's inbox, creating accounts, or filling the contact inbox. Each limiter is used by name
 * in routes/web.php (`throttle:name`). A refused request gets a plain message in the same shape the
 * page already shows (`{ok: false, error}` for the shop pages, a form error for the admin login).
 *
 * A limit is counted per email AND address together (so one person's typos never lock out someone else),
 * plus a wider limit per address and per email alone (so spreading guesses over many addresses, or many
 * emails from one address, does not get around it).
 */
class RateLimits
{
    private const WAIT = 'Too many attempts. Please wait a minute and try again.';

    public static function register(): void
    {
        RateLimiter::for('customer-login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.self::email($request).'|'.$request->ip())->response(self::json(self::WAIT)),
            Limit::perMinute(30)->by('login-ip:'.$request->ip())->response(self::json(self::WAIT)),
            Limit::perHour(60)->by('login-email:'.self::email($request))->response(self::json(self::WAIT)),
        ]);

        RateLimiter::for('customer-register', fn (Request $request) => [
            Limit::perHour(10)->by('register-ip:'.$request->ip())->response(self::json('Too many accounts were created from this connection. Please try again later.')),
        ]);

        // The email is sent only when an account exists, so a limit on the address alone would still let one
        // person's inbox be flooded from many addresses: hence the limit per email as well.
        RateLimiter::for('password-forgot', fn (Request $request) => [
            Limit::perHour(3)->by('forgot-email:'.self::email($request))->response(self::json('A code was already sent a few times. Please check your email, or try again in an hour.')),
            Limit::perHour(10)->by('forgot-ip:'.$request->ip())->response(self::json('Too many requests from this connection. Please try again later.')),
        ]);

        // Wrong codes are also counted per email inside PasswordResetController, which burns the code.
        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinutes(15, 10)->by('reset-ip:'.$request->ip())->response(self::json(self::WAIT)),
        ]);

        RateLimiter::for('admin-login', function (Request $request) {
            $refuse = fn (Request $request, array $headers) => back()
                ->withErrors(['email' => 'Too many sign-in attempts. Please wait a minute and try again.'])
                ->onlyInput('email');

            return [
                Limit::perMinute(5)->by('admin:'.self::email($request).'|'.$request->ip())->response($refuse),
                Limit::perMinute(20)->by('admin-ip:'.$request->ip())->response($refuse),
                Limit::perHour(30)->by('admin-email:'.self::email($request))->response($refuse),
            ];
        });

        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perHour(5)->by('contact-ip:'.$request->ip())->response(self::json('You have sent several messages already. Please try again later.')),
        ]);
    }

    private static function email(Request $request): string
    {
        return Str::lower(trim((string) $request->input('email')));
    }

    /** A refusal in the `{ok: false, error}` shape the shop pages read. */
    private static function json(string $message): \Closure
    {
        return fn (Request $request, array $headers) => response()->json(['ok' => false, 'error' => $message], 429, $headers);
    }
}
