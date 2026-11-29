<?php

namespace App\Support;

use App\Models\KnownDevice;
use App\Models\User;
use App\Notifications\NewDeviceSignInNotice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * The computers and phones each person has signed in on with an emailed code (decided
 * 29 Nov 2026). A browser carries a random token in a cookie, kept for 400 days (the most
 * browsers allow); only its hash is stored. On a known one, the password is enough; on any
 * other, an emailed code is asked for first, and once it is given the person is emailed
 * that their account was signed in to on a new device.
 */
final class KnownDevices
{
    public const COOKIE = 'oha_device';

    private const COOKIE_MINUTES = 60 * 24 * 400;

    public static function isKnown(User $user, Request $request): bool
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || $token === '') {
            return false;
        }

        return KnownDevice::query()->where('user_id', $user->id)->where('token_hash', hash('sha256', $token))
            ->update(['last_used_at' => now()]) > 0;
    }

    /**
     * Remembers this browser for this person, once they have proven their email (a code, or
     * the invitation link). A device new to them is announced by email, unless $announce is
     * false (the very first, from the invitation).
     */
    public static function remember(User $user, Request $request, bool $announce = true): void
    {
        $token = self::token($request);

        $device = KnownDevice::query()->firstOrNew(['user_id' => $user->id, 'token_hash' => hash('sha256', $token)]);
        $new = ! $device->exists;
        $device->fill(['label' => self::label($request->userAgent()), 'last_used_at' => now()] + ($new ? ['ip' => $request->ip()] : []))->save();

        if ($new) {
            Audit::record($user, 'auth.device_added', $user, payload: ['device' => $device->label]);
            if ($announce) {
                $user->notify(new NewDeviceSignInNotice($device->label, (string) $request->ip(), now()));
            }
        }
    }

    /**
     * This browser's device token, made if it has none; the cookie is set again each time,
     * so it keeps its full 400 days. The demo's visitors use the same (DemoVisitor).
     */
    public static function token(Request $request): string
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || strlen($token) < 40) {
            $token = Str::random(64);
        }
        Cookie::queue(self::COOKIE, $token, self::COOKIE_MINUTES);

        return $token;
    }

    /** Every device but this one is forgotten: each will need an emailed code again. */
    public static function forgetOthers(User $user, Request $request): int
    {
        $token = $request->cookie(self::COOKIE);

        return KnownDevice::query()->where('user_id', $user->id)
            ->when(is_string($token) && $token !== '', fn ($q) => $q->where('token_hash', '!=', hash('sha256', (string) $token)))
            ->delete();
    }

    /** "Chrome on Windows", read roughly from the browser's own description of itself. */
    public static function label(?string $userAgent): string
    {
        $agent = (string) $userAgent;
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'A browser',
        };
        $system = match (true) {
            str_contains($agent, 'iPhone') => 'an iPhone',
            str_contains($agent, 'iPad') => 'an iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'a Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'an unknown system',
        };

        return "{$browser} on {$system}";
    }
}
