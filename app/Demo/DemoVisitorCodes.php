<?php

namespace App\Demo;

use App\Models\SignInCode;
use App\Notifications\SignInCodeNotice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * The demo site's sign-in codes for its visitors (decided 29 Nov 2026), as on the live site:
 * signing in to their demo on a device they have not used before, a 6-digit code goes to
 * their registered email first. Kept only as a hash, in the cache, for 10 minutes and 5
 * tries; a new one replaces it, at most once a minute.
 */
final class DemoVisitorCodes
{
    /** Emails a new code. False when the email could not be sent. */
    public static function issue(DemoVisitor $visitor): bool
    {
        $digits = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $minutes = (int) config('oha.sign_in.code_minutes');
        Cache::put(self::key($visitor), ['hash' => hash('sha256', $digits), 'attempts' => 0], now()->addMinutes($minutes));
        Cache::put(self::key($visitor).':sent', now()->getTimestamp(), now()->addMinutes($minutes));

        try {
            Notification::sendNow($visitor, new SignInCodeNotice($digits, SignInCode::DEVICE, $minutes));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Right: the code is used up and true. Wrong: one try fewer. */
    public static function check(DemoVisitor $visitor, string $typed): bool
    {
        $code = Cache::get(self::key($visitor));
        if (! is_array($code) || $code['attempts'] >= (int) config('oha.sign_in.code_attempts')) {
            return false;
        }
        if (hash_equals($code['hash'], hash('sha256', preg_replace('/\D/', '', $typed) ?? ''))) {
            Cache::forget(self::key($visitor));

            return true;
        }
        $code['attempts']++;
        Cache::put(self::key($visitor), $code, now()->addMinutes((int) config('oha.sign_in.code_minutes')));

        return false;
    }

    /** What the visitor is told when a code did not work. */
    public static function refusal(DemoVisitor $visitor): string
    {
        $code = Cache::get(self::key($visitor));
        $left = is_array($code) ? (int) config('oha.sign_in.code_attempts') - $code['attempts'] : 0;

        return $left > 0
            ? 'That code is not right. '.$left.' '.($left === 1 ? 'try' : 'tries').' left.'
            : 'This code no longer works: it was used, it expired, or it was typed wrong too many times. Send a new code.';
    }

    /** A new code a minute after the last. */
    public static function canResend(DemoVisitor $visitor): bool
    {
        $sent = Cache::get(self::key($visitor).':sent');

        return ! is_int($sent) || now()->getTimestamp() - $sent >= (int) config('oha.sign_in.resend_seconds');
    }

    private static function key(DemoVisitor $visitor): string
    {
        return 'demo-visitor-code:'.$visitor->id;
    }
}
