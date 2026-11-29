<?php

namespace App\Console\Commands;

use App\Models\SignInCode;
use App\Models\User;
use App\Notifications\SignInCodeViewedNotice;
use App\Support\Audit;
use App\Support\DateFormats;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/**
 * The way in when email fails (decided 29 Nov 2026): on the server, shows the codes still
 * usable for one person, for example the Super Administrator signing in on a new device
 * while the site cannot send email. Only whoever can reach the server's terminal can run it.
 * As in Users & Roles (Sign-in codes), each look is recorded in the audit trail and the
 * person is emailed that their code was viewed (if email works again).
 *
 * The person first starts signing in (or "Forgotten your password?") in their browser, so a
 * code is made; this then shows it.
 */
#[Signature('oha:sign-in-code {email : The email of the person signing in}')]
#[Description('Show the sign-in or password codes still usable for one person (when email fails)')]
class ShowSignInCode extends Command
{
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->whereNull('deleted_at')->first();
        if ($user === null) {
            $this->error("No account has the email {$email}.");

            return self::FAILURE;
        }

        $codes = SignInCode::query()->where('user_id', $user->id)->usable()->latest('id')->get();
        if ($codes->isEmpty()) {
            $this->warn("No code is waiting for {$user->name}. Ask them to sign in in their browser first (or use “Forgotten your password?”), then run this again within ".config('oha.sign_in.code_minutes').' minutes.');

            return self::FAILURE;
        }

        foreach ($codes as $code) {
            $left = max(1, (int) ceil(now()->diffInSeconds($code->expires_at, true) / 60));
            $sent = $code->created_at->copy()->setTimezone((string) config('oha.timezone'))->format(DateFormats::STAMP);
            $this->line("{$user->name} · {$code->purposeLabel()}: ".substr($code->code, 0, 3).' '.substr($code->code, 3)
                ." · made {$sent} (Nairobi) · works {$left} more ".($left === 1 ? 'minute' : 'minutes')
                .' · email '.($code->mail_status === 'failed' ? 'FAILED: '.Str::limit((string) $code->mail_error, 120) : 'sent'));

            Audit::record(null, 'auth.code_viewed', $user, payload: ['purpose' => $code->purpose, 'code' => $code->id, 'where' => 'server']);
            try {
                $user->notify(new SignInCodeViewedNotice('Someone on the server', mb_strtolower($code->purposeLabel()), now()));
            } catch (Throwable) {
                // Email may be what is failing: the look is recorded in the audit trail either way.
            }
        }

        return self::SUCCESS;
    }
}
