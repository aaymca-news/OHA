<?php

namespace App\Actions\Users;

use App\Exceptions\WorkflowRuleBroken;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Deactivates or reactivates an account. Accounts the audit trail refers to are
 * never deleted. A deactivated user is signed out everywhere at once. Only a Super
 * Administrator does this to an Administrator.
 */
final class SetUserActive
{
    use ManagesUsers;

    public function handle(User $admin, User $user, bool $active): User
    {
        // Deactivating also keeps the demo's own people (UserPolicy::remove); reactivating does not need to.
        $this->ensure($admin, $active ? 'administer' : 'remove', $user);

        if ($admin->id === $user->id) {
            throw new WorkflowRuleBroken('You cannot deactivate your own account.');
        }

        return DB::transaction(function () use ($admin, $user, $active): User {
            if ($user->active === $active) {
                return $user;
            }

            if ($active && $user->role->isMovementRole()) {
                $current = $user->movement->holder($user->role)->first();
                if ($current !== null) {
                    throw new WorkflowRuleBroken("{$current->name} is now {$user->movement->name}’s {$user->role->label()}, and a movement has one. Deactivate them first.");
                }
            }

            // Brought back after their last day of access: that day no longer applies.
            $clearedLastDay = $active && $user->accessHasEnded() ? $user->access_ends_on?->toDateString() : null;
            $user->forceFill(['active' => $active] + ($clearedLastDay !== null ? ['access_ends_on' => null] : []))->save();

            if (! $active) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->forceFill(['remember_token' => null])->save();
            }

            Audit::record($admin, $active ? 'user.reactivated' : 'user.deactivated', $user,
                payload: $clearedLastDay !== null ? ['last_day_cleared' => $clearedLastDay] : []);

            return $user;
        });
    }
}
