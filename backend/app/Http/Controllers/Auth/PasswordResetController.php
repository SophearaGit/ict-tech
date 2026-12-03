<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetCodeMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    private const CODE_EXPIRY_MINUTES = 15;
    private const MAX_WRONG_CODES = 5;

    public function sendCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
        ]);

        if ($validator->fails()) {
            return response()->json(['ok' => false, 'error' => $validator->errors()->first()], 422);
        }

        $email = $validator->validated()['email'];

        // The answer is the same whether or not the email has an account, so this form cannot be used to find
        // out who has one. A code is only made and mailed when there is an account.
        if (! User::where('email', $email)->exists()) {
            return response()->json(['ok' => true]);
        }

        $code = (string) random_int(100000, 999999);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            ['token' => Hash::make($code), 'created_at' => now()]
        );
        RateLimiter::clear('reset-code:'.Str::lower($email)); // a new code starts with a fresh count

        Mail::to($email)->send(new PasswordResetCodeMail($code));

        return response()->json(['ok' => true]);
    }

    public function reset(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'code' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
        ], [
            'password.min' => 'Password must be at least 8 characters.',
            'password.max' => 'Password must be 72 characters or fewer.',
        ]);

        if ($validator->fails()) {
            return response()->json(['ok' => false, 'error' => $validator->errors()->first()], 422);
        }

        $data = $validator->validated();

        // Wrong codes are counted per email, whatever address they come from: after MAX_WRONG_CODES the code is
        // thrown away, so a 6-digit code cannot be guessed by a script (or by many scripts together).
        $attemptsKey = 'reset-code:'.Str::lower($data['email']);

        if (RateLimiter::tooManyAttempts($attemptsKey, self::MAX_WRONG_CODES)) {
            DB::table('password_reset_tokens')->where('email', $data['email'])->delete();
            RateLimiter::clear($attemptsKey);

            return response()->json(['ok' => false, 'error' => 'Too many wrong codes. Please request a new code.'], 422);
        }

        $record = DB::table('password_reset_tokens')->where('email', $data['email'])->first();

        if (! $record || ! Hash::check($data['code'], $record->token)) {
            RateLimiter::hit($attemptsKey, self::CODE_EXPIRY_MINUTES * 60);

            return response()->json(['ok' => false, 'error' => 'Invalid or expired code.'], 422);
        }

        if (Carbon::parse($record->created_at)->addMinutes(self::CODE_EXPIRY_MINUTES)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $data['email'])->delete();

            return response()->json(['ok' => false, 'error' => 'That code has expired. Please request a new one.'], 422);
        }

        $user = User::where('email', $data['email'])->first();

        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'No account found with that email.'], 404);
        }

        $user->password = $data['password'];
        $user->save();

        DB::table('password_reset_tokens')->where('email', $data['email'])->delete();
        RateLimiter::clear($attemptsKey);

        return response()->json(['ok' => true]);
    }
}
