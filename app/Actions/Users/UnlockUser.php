<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Support\AccountLock;
use App\Support\Audit;

/**
 * Unlocks an account locked after repeated failed sign-ins (AccountLock), before its 15
 * minutes are up: for someone who has called to say it was them. Whoever may manage the
 * account may unlock it.
 */
final class UnlockUser
{
    use ManagesUsers;

    public function handle(User $admin, User $user): User
    {
        $this->ensure($admin, 'administer', $user);

        if ($user->isLocked()) {
            AccountLock::clear($user);
            Audit::record($admin, 'user.unlocked', $user);
        }

        return $user;
    }
}
