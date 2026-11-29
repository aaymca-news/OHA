<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * After a password change (from Security, or a forgotten password), the next page asks
 * "Sign out your other devices?" (decided 29 Nov 2026). They have just proven who they are,
 * so for the next 15 minutes the answer needs no password again.
 */
final class SignOutOthersOffer
{
    private const KEY = 'oha.sign_out_others_until';

    public static function make(Request $request): void
    {
        $request->session()->put(self::KEY, now()->addMinutes(15)->getTimestamp());
        $request->session()->flash('oha.offer_sign_out_others', true);
    }

    /** Whether the offer still stands; it is used up once answered. */
    public static function take(Request $request): bool
    {
        $until = (int) $request->session()->pull(self::KEY, 0);

        return $until >= now()->getTimestamp();
    }
}
