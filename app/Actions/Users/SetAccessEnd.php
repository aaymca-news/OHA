<?php

namespace App\Actions\Users;

use App\Exceptions\WorkflowRuleBroken;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonInterface;

/**
 * A National General Secretary's or Board Chairperson's last day of access (decided
 * 29 Nov 2026), for example the last day before they leave: after it they are signed out
 * and deactivated by themselves (EndExpiredAccess), without waiting for anyone. Never for
 * AAYMCA staff. Cleared (null), their access has no end date.
 */
final class SetAccessEnd
{
    use ManagesUsers;

    public function handle(User $admin, User $user, ?CarbonInterface $lastDay): User
    {
        $this->ensure($admin, 'administer', $user);

        if (! $user->role->isMovementRole()) {
            throw new WorkflowRuleBroken('Only a National General Secretary’s or Board Chairperson’s access has an end date. To end an AAYMCA account, deactivate it.');
        }
        if ($lastDay !== null && $lastDay->toDateString() < now(config('oha.timezone'))->toDateString()) {
            throw new WorkflowRuleBroken('Choose today or a later day. To end their access now, deactivate the account.');
        }

        $user->forceFill(['access_ends_on' => $lastDay?->toDateString()])->save();
        Audit::record($admin, 'user.access_end_set', $user, payload: ['last_day' => $lastDay?->toDateString()]);

        return $user;
    }
}
