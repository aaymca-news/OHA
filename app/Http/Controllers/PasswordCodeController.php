<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\PasswordValidationRules;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\SignInCode;
use App\Models\User;
use App\Support\KnownDevices;
use App\Support\SignInCodes;
use App\Support\SignOutOthersOffer;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * A forgotten password, reset with a code instead of a link (decided 29 Nov 2026): the person
 * types their email, a 6-digit code goes to it, and on the next page they type the code and
 * their new password. That proves the email is theirs, so they are signed in, this device
 * becomes known, and they are asked whether to sign out their other devices. Whether an
 * account exists is never said. Not on the demo site, which has its own.
 */
class PasswordCodeController extends Controller
{
    use PasswordValidationRules;

    private const KEY = 'oha.password_reset';

    public function request(): View
    {
        abort_if((bool) config('oha.demo'), 404);

        return view('auth.forgot-password');
    }

    public function send(Request $request): RedirectResponse
    {
        abort_if((bool) config('oha.demo'), 404);
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'email', 'max:255']])['email']));

        $user = $this->eligible($email);
        if ($user !== null && SignInCodes::canResend($user, SignInCode::PASSWORD)) {
            SignInCodes::issue($user, SignInCode::PASSWORD, $request);
        }
        $request->session()->put(self::KEY, ['email' => $email, 'until' => now()->addMinutes(15)->getTimestamp()]);

        return redirect()->route('password.reset')
            ->with('status', 'If there is an account for '.$email.', a 6-digit code has been sent to it. It works for '.config('oha.sign_in.code_minutes').' minutes.');
    }

    public function form(Request $request): View|RedirectResponse
    {
        abort_if((bool) config('oha.demo'), 404);
        $email = $this->pendingEmail($request);
        if ($email === null) {
            return redirect()->route('password.request');
        }

        return view('auth.reset-password', ['email' => $email]);
    }

    public function reset(Request $request, ResetUserPassword $resetPassword): RedirectResponse
    {
        abort_if((bool) config('oha.demo'), 404);
        $email = $this->pendingEmail($request);
        if ($email === null) {
            return redirect()->route('password.request')->withErrors(['email' => 'Please ask for a new code: the page waits 15 minutes at most.']);
        }

        // The new password first: a code is never used up by a password that is then refused.
        Validator::make($request->all(), [
            'code' => ['required', 'string', 'max:20'],
            'password' => $this->passwordRules(),
        ], ['code.required' => 'Type the 6-digit code from the email.'])->validate();

        $user = $this->eligible($email);
        $code = $user !== null ? SignInCodes::current($user, SignInCode::PASSWORD) : null;
        if ($user === null || $code === null || ! SignInCodes::check($code, (string) $request->input('code'))) {
            return back()->withErrors(['code' => SignInCodes::refusal($code)]);
        }

        $resetPassword->reset($user, $request->only('password', 'password_confirmation'));
        // The code reached their own inbox: an invitation not yet followed counts as accepted.
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
        event(new PasswordReset($user));

        $request->session()->forget(self::KEY);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        KnownDevices::remember($user, $request);
        SignOutOthersOffer::make($request);

        return redirect()->route('dashboard')->with('status', 'Your new password is set, and you are signed in.');
    }

    /** Someone who may choose a new password: an active account whose access has not ended. */
    private function eligible(string $email): ?User
    {
        $user = User::query()->where('email', $email)->whereNull('deleted_at')->first();

        return $user !== null && $user->active && ! $user->accessHasEnded() && ! $user->isSuspended() ? $user : null;
    }

    private function pendingEmail(Request $request): ?string
    {
        $pending = $request->session()->get(self::KEY);

        return is_array($pending) && ($pending['until'] ?? 0) >= now()->getTimestamp() ? (string) $pending['email'] : null;
    }
}
