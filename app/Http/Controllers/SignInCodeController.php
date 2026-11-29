<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\SignInOrAskForCode;
use App\Models\SignInCode;
use App\Models\User;
use App\Support\KnownDevices;
use App\Support\SignInCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * The second step of signing in on a computer or phone not used before (decided 29 Nov
 * 2026): the password was right (SignInOrAskForCode), and a 6-digit code went to the
 * person's own email. Typed here, it signs them in and this device becomes known: they are
 * not asked again on it, and are emailed that their account was signed in to on a new device.
 */
class SignInCodeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return $this->restart($request);
        }
        $code = SignInCode::query()->where('user_id', $user->id)->where('purpose', SignInCode::DEVICE)->latest('id')->first();

        return view('auth.sign-in-code', [
            'email' => SignInCodes::maskedEmail($user),
            'failed' => $code?->mail_status === 'failed',
            'minutes' => (int) config('oha.sign_in.code_minutes'),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Type the 6-digit code from the email.']);
        $user = $this->pendingUser($request);
        if ($user === null) {
            return $this->restart($request);
        }

        $code = SignInCodes::current($user, SignInCode::DEVICE);
        if ($code === null || ! SignInCodes::check($code, (string) $request->input('code'))) {
            return back()->withErrors(['code' => SignInCodes::refusal($code)]);
        }

        $remember = (bool) ($request->session()->get('oha.pending_sign_in')['remember'] ?? false);
        $request->session()->forget('oha.pending_sign_in');
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        KnownDevices::remember($user, $request);

        return redirect()->intended(route('dashboard'));
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return $this->restart($request);
        }
        if (! SignInCodes::canResend($user, SignInCode::DEVICE)) {
            return back()->withErrors(['code' => 'A code was sent less than a minute ago. Wait a moment, then send a new one.']);
        }
        $code = SignInCodes::issue($user, SignInCode::DEVICE, $request);

        return back()->with('status', $code->mail_status === 'sent' ? 'A new code is on its way. Only the newest code works.' : null);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget('oha.pending_sign_in');

        return redirect()->route('login');
    }

    /** The person whose password was right, while the code page still waits for them. */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('oha.pending_sign_in');
        if (! is_array($pending) || ($pending['until'] ?? 0) < now()->getTimestamp()) {
            return null;
        }
        $user = User::query()->find($pending['user_id'] ?? null);

        return $user !== null && $user->active && ! $user->isLocked() && ! $user->accessHasEnded() && ! $user->isSuspended() ? $user : null;
    }

    private function restart(Request $request): RedirectResponse
    {
        $request->session()->forget('oha.pending_sign_in');

        return redirect()->route('login')->withErrors(['email' => 'Please sign in again: the code page waits '.SignInOrAskForCode::PENDING_MINUTES.' minutes at most.']);
    }
}
