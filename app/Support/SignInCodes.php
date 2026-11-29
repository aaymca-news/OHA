<?php

namespace App\Support;

use App\Models\SignInCode;
use App\Models\User;
use App\Notifications\SignInCodeNotice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * The 6-digit codes emailed to someone's own address (decided 29 Nov 2026): to sign in on a
 * computer or phone they have not used before, and to choose a new password. A new code
 * replaces the one before; each works once, for 10 minutes and 5 tries. The email is sent
 * at once, not queued, so whether it went is known: if it failed, the person is told, and
 * Technical Administrators see it beside the code (Users & Roles, Sign-in codes).
 */
final class SignInCodes
{
    /** Emails a new code for $purpose (SignInCode::DEVICE or ::PASSWORD), ending any before it. */
    public static function issue(User $user, string $purpose, Request $request): SignInCode
    {
        SignInCode::query()->where('user_id', $user->id)->where('purpose', $purpose)->usable()->update(['expires_at' => now()]);

        $digits = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $code = SignInCode::query()->create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'code' => $digits,
            'expires_at' => now()->addMinutes((int) config('oha.sign_in.code_minutes')),
            'mail_status' => 'sent',
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
        ]);

        try {
            Notification::sendNow($user, new SignInCodeNotice($digits, $purpose, (int) config('oha.sign_in.code_minutes')));
        } catch (Throwable $e) {
            report($e);
            $code->forceFill(['mail_status' => 'failed', 'mail_error' => Str::limit($e->getMessage(), 300)])->save();
        }
        Audit::record(null, $purpose === SignInCode::PASSWORD ? 'auth.password_code_sent' : 'auth.sign_in_code_sent', $user,
            payload: ['mail' => $code->mail_status]);

        return $code;
    }

    /** The code this person may use now for $purpose, if any. */
    public static function current(User $user, string $purpose): ?SignInCode
    {
        return SignInCode::query()->where('user_id', $user->id)->where('purpose', $purpose)->usable()->latest('id')->first();
    }

    /**
     * Checks what was typed. Right: the code is used up and true. Wrong: one try fewer.
     */
    public static function check(SignInCode $code, string $typed): bool
    {
        if (! $code->isUsable()) {
            return false;
        }
        if (hash_equals($code->code, preg_replace('/\D/', '', $typed) ?? '')) {
            $code->forceFill(['used_at' => now()])->save();

            return true;
        }
        $code->increment('attempts');

        return false;
    }

    /** What the person is told when a code did not work. */
    public static function refusal(?SignInCode $code): string
    {
        if ($code === null || ! $code->refresh()->isUsable()) {
            return 'This code no longer works: it was used, it expired, or it was typed wrong too many times. Send a new code.';
        }
        $left = (int) config('oha.sign_in.code_attempts') - $code->attempts;

        return 'That code is not right. '.$left.' '.($left === 1 ? 'try' : 'tries').' left.';
    }

    /** When a new code can be sent (a minute after the last). */
    public static function canResend(User $user, string $purpose): bool
    {
        $last = SignInCode::query()->where('user_id', $user->id)->where('purpose', $purpose)->latest('id')->value('created_at');

        return $last === null || now()->diffInSeconds($last, true) >= (int) config('oha.sign_in.resend_seconds');
    }

    /** "m•••@ymca.org": enough for the person to know which inbox to open. */
    public static function maskedEmail(User $user): string
    {
        [$name, $domain] = array_pad(explode('@', $user->email, 2), 2, '');

        return mb_substr($name, 0, 1).'•••@'.$domain;
    }
}
