<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\Navigation;
use Illuminate\Support\Facades\DB;

/**
 * Ends the access of every National General Secretary and Board Chairperson whose last day
 * (SetAccessEnd) has passed: deactivated and signed out on every device, as an
 * Administrator deactivating them would, recorded in the audit trail as done by the
 * platform. Run each night just after midnight in Nairobi (oha:end-access); until then
 * EnsureAccountActive already keeps them out.
 */
final class EndExpiredAccess
{
    /** @return int how many accounts it ended */
    public function handle(): int
    {
        $today = now(config('oha.timezone'))->toDateString();
        $ended = User::query()->whereIn('role', [Role::Board, Role::Ngs])->where('active', true)
            ->whereNotNull('access_ends_on')->whereDate('access_ends_on', '<', $today)->get();

        foreach ($ended as $user) {
            DB::transaction(function () use ($user): void {
                $user->forceFill(['active' => false, 'remember_token' => null])->save();
                DB::table('sessions')->where('user_id', $user->id)->delete();
                Audit::record(null, 'user.access_ended', $user, payload: ['last_day' => $user->access_ends_on?->toDateString()]);
            });
        }

        if ($ended->isNotEmpty()) {
            Navigation::forget();
        }

        return $ended->count();
    }
}
