<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AccessReview;
use App\Support\DateFormats;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Whoever is signed in is still allowed in, on every page, not only at sign-in (decided
 * 29 Nov 2026): an account deactivated or deleted, or a National General Secretary's or
 * Board Chairperson's whose last day of access has passed, is signed out at its next click,
 * even on a computer where "Keep me signed in" was ticked.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ($user->active && ! $user->isDeleted() && ! $user->accessHasEnded() && ! $user->isSuspended())) {
            return $next($request);
        }

        $message = match (true) {
            $user->accessHasEnded() => 'Your access to the platform ended on '.$user->access_ends_on?->format(DateFormats::DAY).'. If this is a mistake, ask a Technical Administrator at AAYMCA.',
            $user->active && $user->isSuspended() => AccessReview::SUSPENDED_MESSAGE,
            default => 'Your account is no longer active, so you have been signed out. If this is a mistake, ask a Technical Administrator at AAYMCA.',
        };

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson()
            ? response()->json(['message' => $message], 401)
            : redirect()->route('login')->withErrors(['email' => $message]);
    }
}
