<?php

namespace App\Console\Commands;

use App\Actions\Users\EndExpiredAccess;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Each night just after midnight in Nairobi: National General Secretaries and Board
 * Chairpersons whose last day of access has passed are deactivated and signed out.
 */
#[Signature('oha:end-access')]
#[Description('Deactivate the National General Secretaries and Board Chairpersons whose last day of access has passed')]
class EndAccess extends Command
{
    public function handle(EndExpiredAccess $endAccess): int
    {
        $count = $endAccess->handle();
        $this->info($count === 0 ? 'No access ended today.' : "Access ended for {$count} ".($count === 1 ? 'person' : 'people').'.');

        return self::SUCCESS;
    }
}
