<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\AccountLockedNotice;
use Illuminate\Support\Facades\DB;

/**
 * Locking an account after repeated failed sign-ins (decided 29 Nov 2026): 5 failures
 * within 15 minutes lock it for 15 minutes (config oha.sign_in), and the person is told
 * by email, so a stranger guessing their password does not go unnoticed. While it is
 * locked, even the right password is refused. A successful sign-in starts the count
 * again; an Administrator can unlock it sooner (UnlockUser).
 */
final class AccountLock
{
    /**
     * Counts a failed sign-in (a wrong password for an active account). True when this one
     * locked the account.
     */
    public static function recordFailure(User $user): bool
    {
        $settings = config('oha.sign_in');

        $locked = DB::transaction(function () use ($user, $settings): bool {
            $row = User::query()->lockForUpdate()->findOrFail($user->id);
            $runStillOn = $row->failed_sign_ins_since !== null
                && $row->failed_sign_ins_since->gt(now()->subMinutes($settings['lock_window_minutes']));
            $count = $runStillOn ? $row->failed_sign_ins + 1 : 1;

            if ($count < $settings['lock_after']) {
                $row->forceFill(['failed_sign_ins' => $count, 'failed_sign_ins_since' => $runStillOn ? $row->failed_sign_ins_since : now()])->save();

                return false;
            }

            $row->forceFill(['failed_sign_ins' => 0, 'failed_sign_ins_since' => null, 'locked_until' => now()->addMinutes($settings['lock_minutes'])])->save();
            Audit::record(null, 'auth.account_locked', $row, payload: ['until' => $row->locked_until?->toIso8601String()]);

            return true;
        });

        $user->refresh();
        if ($locked) {
            $user->notify(new AccountLockedNotice((int) $settings['lock_after'], (int) $settings['lock_minutes']));
        }

        return $locked;
    }

    /** A successful sign-in: the failures before it no longer count. */
    public static function clear(User $user): void
    {
        if ($user->failed_sign_ins > 0 || $user->failed_sign_ins_since !== null || $user->locked_until !== null) {
            $user->forceFill(['failed_sign_ins' => 0, 'failed_sign_ins_since' => null, 'locked_until' => null])->save();
        }
    }

    /** What the sign-in page says while the account is locked. */
    public static function message(User $user): string
    {
        $minutes = max(1, (int) ceil(now()->diffInSeconds($user->locked_until, true) / 60));

        return 'This account is locked after '.config('oha.sign_in.lock_after').' failed sign-ins. Try again in '
            .$minutes.' '.($minutes === 1 ? 'minute' : 'minutes').', or ask a Technical Administrator to unlock it.';
    }
}
