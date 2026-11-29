<?php

namespace App\Actions\Fortify;

use App\Models\SignInCode;
use App\Support\KnownDevices;
use App\Support\SignInCodes;
use Closure;
use Illuminate\Auth\Events\Failed;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Signing in (decided 29 Nov 2026), in place of Fortify's own step: the email and password
 * are checked as before (FortifyServiceProvider: active, not locked, access not ended). On a
 * computer or phone this person has signed in on before (KnownDevices), they are in. On any
 * other, they are not signed in yet: a 6-digit code goes to their own email, and they type
 * it on the next page (SignInCodeController). On the demo site too, where only the
 * showcase's Super Administrator signs in this way (its visitors: DemoAccountController).
 */
final class SignInOrAskForCode
{
    /** How long the code page waits for the code, after the password was right. */
    public const PENDING_MINUTES = 15;

    public function __construct(private readonly StatefulGuard $guard, private readonly LoginRateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $user = call_user_func(Fortify::$authenticateUsingCallback, $request);

        if (! $user) {
            event(new Failed(config('fortify.guard'), null, [
                Fortify::username() => $request->{Fortify::username()},
                'password' => $request->password,
            ]));
            $this->limiter->increment($request);

            throw ValidationException::withMessages([Fortify::username() => [trans('auth.failed')]]);
        }

        if (KnownDevices::isKnown($user, $request)) {
            $this->guard->login($user, $request->boolean('remember'));

            return $next($request);
        }

        $request->session()->put('oha.pending_sign_in', [
            'user_id' => $user->id,
            'remember' => $request->boolean('remember'),
            'until' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
        ]);
        SignInCodes::issue($user, SignInCode::DEVICE, $request);

        return redirect()->route('sign-in.code');
    }
}
