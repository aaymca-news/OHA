<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\AccessReviewNotice;
use App\Notifications\WorkflowNotice;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The yearly access review (decided 29 Nov 2026). Once a year, AAYMCA confirms that each
 * National General Secretary and Board Chairperson is still in the role. It catches the
 * person who has left without anyone telling AAYMCA, where nobody would answer, so an
 * unanswered review pauses their sign-in (suspends it) after a 30-day grace period, with
 * warnings first. One click ("Still in role") restores it. Nothing of theirs is removed.
 *
 *   day 0    due: the Technical Administrators and the Super Administrator are told
 *   day 14   reminded
 *   day 23   the person is told, by email, to ask their AAYMCA contact to confirm them
 *   day 28   last reminder
 *   day 30   sign-in paused; the administrators and the person are told
 * A missed day loses nothing: each step is sent once, the latest one reached.
 */
final class AccessReview
{
    public const GRACE_DAYS = 30;

    /** What a paused person is told when they try to sign in. */
    public const SUSPENDED_MESSAGE = 'Your access is paused until AAYMCA completes its yearly review. If you are still in the role, ask your contact at AAYMCA to confirm you.';

    /** Day => [key, for whom] */
    private const STEPS = [
        30 => ['suspend', 'both'],
        28 => ['reminder-28', 'admins'],
        23 => ['person', 'person'],
        14 => ['reminder-14', 'admins'],
        0 => ['due', 'admins'],
    ];

    /**
     * National General Secretaries and Board Chairpersons whose review is due today or
     * earlier, not yet confirmed, as [user, due on, days since].
     *
     * @return Collection<int, array{user: User, due: CarbonInterface, days: int}>
     */
    public static function due(): Collection
    {
        $today = now((string) config('oha.timezone'))->startOfDay();
        $rows = [];
        $people = User::query()->with('movement')->whereIn('role', [Role::Ngs, Role::Board])
            ->where('active', true)->whereNull('deleted_at')->orderBy('name')->get();
        foreach ($people as $user) {
            $due = $user->accessReviewDueOn();
            if ($due !== null && $due->lte($today)) {
                $rows[] = ['user' => $user, 'due' => $due, 'days' => (int) $due->diffInDays($today)];
            }
        }

        return collect($rows);
    }

    /** The day's run (oha:access-review). @return int how many were paused today */
    public static function run(): int
    {
        $paused = 0;
        foreach (self::due() as ['user' => $user, 'due' => $due, 'days' => $days]) {
            $step = collect(self::STEPS)->first(fn (array $s, int $day) => $days >= $day);
            if ($step === null) {
                continue;
            }
            [$key, $who] = $step;
            $base = 'access-review:'.$user->id.':'.$due->toDateString().':';
            if (! SentReminders::mark($base.$key)) {
                continue;
            }
            // The earlier steps count as done: one missed day never sends three at once.
            foreach (self::STEPS as $day => [$earlier]) {
                if ($day < $days) {
                    SentReminders::mark($base.$earlier);
                }
            }

            if ($key === 'suspend') {
                self::suspend($user);
                $paused++;
            }
            if ($who === 'admins' || $who === 'both') {
                self::tellAdministrators($user, $key, $due);
            }
            if ($who === 'person' || $who === 'both') {
                $user->notify(new AccessReviewNotice($key === 'suspend' ? 'suspended' : 'warning', $due->copy()->addDays(self::GRACE_DAYS)));
            }
        }

        return $paused;
    }

    /** "Still in role": confirmed for another year, and sign-in restored if it was paused. */
    public static function confirm(User $admin, User $user): void
    {
        $wasSuspended = $user->isSuspended();
        $user->forceFill(['access_reviewed_at' => now(), 'access_suspended_at' => null])->save();
        Audit::record($admin, 'user.access_reviewed', $user, payload: ['restored' => $wasSuspended]);
    }

    private static function suspend(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->forceFill(['access_suspended_at' => now(), 'remember_token' => null])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            Audit::record(null, 'user.access_suspended', $user, payload: ['reason' => 'Yearly access review not answered']);
        });
    }

    private static function tellAdministrators(User $user, string $key, CarbonInterface $due): void
    {
        $who = $user->name.', '.$user->role->label().($user->movement ? ' of '.$user->movement->name : '');
        $pauseOn = $due->copy()->addDays(self::GRACE_DAYS)->format(DateFormats::DAY);
        [$subject, $body, $tone] = match ($key) {
            'suspend' => ["Access paused: {$who}", "{$who} was not confirmed in this year's access review, so their sign-in is now paused. If they are still in the role, open their page and choose “Still in role” to restore it. If they have left, deactivate the account.", 'critical'],
            'due' => ["Yearly access review due: {$who}", "Please confirm that {$who} is still in the role: open their page and choose “Still in role”, or deactivate the account if they have left. If nobody confirms them, their sign-in is paused on {$pauseOn}.", 'warning'],
            default => ["Reminder: yearly access review for {$who}", "{$who} has not been confirmed yet. If nobody confirms them, their sign-in is paused on {$pauseOn}.", 'warning'],
        };

        Notify::send(User::query()->administrators()->get(), new WorkflowNotice($subject, $body, route('admin.users.edit', $user, false), $tone));
    }
}
