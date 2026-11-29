<?php

namespace App\Http\Controllers;

use App\Demo\Sandboxes;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Signing out after 30 minutes without activity (decided 29 Nov 2026), for whoever did not
 * tick "Keep me signed in". The page counts the time (resources/js/app.js, idleSignOut):
 * while the person is active it keeps the session alive (keepAlive); two minutes before the
 * end it warns them, and at the end it signs them out (signOut) and shows the sign-in page.
 */
class IdleSessionController extends Controller
{
    /** The person is still active: the session's own clock starts again. */
    public function keepAlive(): Response
    {
        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function signOut(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // The demo site: a visitor is signed out of their demo too, not only of whoever they
        // were being; the showcase's Super Administrator stays in the showcase, signed out.
        return self::demoVisitor()
            ? response()->noContent()->withCookie(cookie()->forget(Sandboxes::COOKIE))
            : response()->noContent();
    }

    /** A demo visitor in their demo (not the showcase): the 30 minutes sign them out of it. */
    public static function demoVisitor(): bool
    {
        return Sandboxes::enabled() && Sandboxes::current() !== null && ! Sandboxes::showcase();
    }
}
