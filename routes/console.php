<?php

use App\Models\SignInCode;
use App\Support\Google\GoogleDrive;
use Illuminate\Support\Facades\Schedule;

// Run by cron every minute on cPanel: `php artisan schedule:run`.
// No daily email about roles still to be appointed (stopped 16 Nov 2026): the
// Administrators see them in the banner on every page (App\Support\SystemHealth).

// Stage 2, ODP follow-up: the weekly digest to each General Secretary and assessor
// (tasks due and overdue, waiting for confirmation, follow-up meetings), on Monday
// mornings; and the next assessment's reminders (90 and 30 days before, then overdue).
Schedule::command('oha:follow-up-digest')->weeklyOn(1, '07:00')->timezone('Africa/Nairobi')->withoutOverlapping();
Schedule::command('oha:remind-reassessment')->dailyAt('07:30')->timezone('Africa/Nairobi')->withoutOverlapping();

// National General Secretaries and Board Chairpersons whose last day of access has passed
// are deactivated and signed out, just after midnight in Nairobi (decided 29 Nov 2026).
Schedule::command('oha:end-access')->dailyAt('00:05')->timezone('Africa/Nairobi')->withoutOverlapping();

// The nightly backup on the server, kept 7 days (decided 29 Nov 2026), where OHA_BACKUPS=true.
Schedule::command('oha:backup')->dailyAt('02:00')->timezone('Africa/Nairobi')->withoutOverlapping()
    ->when(fn () => (bool) config('oha.backups.enabled'));

// The yearly access review of National General Secretaries and Board Chairpersons: reminders,
// and pausing the sign-in of those not confirmed within 30 days (decided 29 Nov 2026).
Schedule::command('oha:access-review')->dailyAt('06:15')->timezone('Africa/Nairobi')->withoutOverlapping();

// Emailed codes are gone a week after they ended (App\Models\SignInCode::prunable).
Schedule::command('model:prune', ['--model' => [SignInCode::class]])->dailyAt('02:30')->timezone('Africa/Nairobi')->withoutOverlapping();

// The demo site only: the visitors' private copies unused for two weeks are deleted.
Schedule::command('oha:demo-prune')->dailyAt('03:00')->timezone('Africa/Nairobi')->withoutOverlapping()
    ->when(fn () => (bool) config('oha.demo'));

// An ODP's tasks are read into Timelines as the ODP is saved; this catches up any that
// were missed (a failed read is retried; an ODP already read is skipped). Pages never read ODPs.
Schedule::command('oha:read-odp-tasks')->everyFifteenMinutes()->withoutOverlapping();

// Take the changes made to the ODPs in Google Drive, once the platform has access to it.
Schedule::command('oha:sync-drive')->everyFiveMinutes()->withoutOverlapping()
    ->when(fn () => app(GoogleDrive::class)->configured());
