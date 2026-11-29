<?php

namespace App\Http\Controllers;

use App\Actions\Users\SignOutOtherSessions;
use App\Support\KnownDevices;
use App\Support\SignedInDevices;
use App\Support\SignOutOthersOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A user's own security settings: their password, and the browsers and devices
 * they are signed in on (also shown on My profile).
 */
class SecurityController extends Controller
{
    public function show(Request $request): View
    {
        return view('security.show', [
            'user' => $request->user(),
            'sessions' => SignedInDevices::of($request->user(), $request->session()->getId()),
        ]);
    }

    /** Signs out one other device (device=its key), or every other one. */
    public function signOutOtherSessions(Request $request, SignOutOtherSessions $action): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string'], 'device' => ['nullable', 'string', 'size:32']],
            ['password.required' => 'Type your password to sign out another device.']);

        $count = $action->handle($request->user(), $data['password'], $request->session()->getId(), $data['device'] ?? null);
        // Every other one: they will also need an emailed code to sign in there again.
        if (! isset($data['device'])) {
            KnownDevices::forgetOthers($request->user(), $request);
        }

        return back()->with('status', match (true) {
            isset($data['device']) => 'That device is signed out. It can sign in again with your password.',
            $count === 1 => 'Signed out of 1 other device.',
            default => "Signed out of {$count} other devices.",
        });
    }

    /**
     * "Sign out your other devices?", answered yes just after a password change (decided
     * 29 Nov 2026): every other browser and phone is signed out and forgotten, so each needs
     * the new password and an emailed code. No password asked: they have just proven it.
     */
    public function signOutOthersAfterChange(Request $request, SignOutOtherSessions $action): RedirectResponse
    {
        if (! SignOutOthersOffer::take($request)) {
            return back()->withErrors(['action' => 'This question has expired. Sign out other devices from Security, with your password.']);
        }

        $action->afterPasswordChange($request->user(), $request->session()->getId());
        KnownDevices::forgetOthers($request->user(), $request);

        return back()->with('status', 'Your other devices are signed out. To sign in there again, the new password and an emailed code are needed.');
    }
}
