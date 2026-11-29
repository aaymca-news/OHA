<?php

namespace App\Console\Commands;

use App\Support\AccessReview;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Each morning: the yearly access reviews of National General Secretaries and Board
 * Chairpersons, their reminders, and pausing the sign-in of those not confirmed within
 * 30 days (App\Support\AccessReview).
 */
#[Signature('oha:access-review')]
#[Description('Remind about the yearly access reviews, and pause the sign-in of those not confirmed in time')]
class ReviewAccess extends Command
{
    public function handle(): int
    {
        $due = AccessReview::due()->count();
        $paused = AccessReview::run();
        $this->info("{$due} ".($due === 1 ? 'review is' : 'reviews are')." due or overdue; {$paused} paused today.");

        return self::SUCCESS;
    }
}
