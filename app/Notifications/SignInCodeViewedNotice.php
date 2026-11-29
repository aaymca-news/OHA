<?php

namespace App\Notifications;

use App\Support\DateFormats;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone, by email, that a Technical Administrator or the Super Administrator looked
 * at a code sent to them (Users & Roles, Sign-in codes), to help them when it seemed not to
 * arrive. If they did not ask for help, they know straight away.
 */
class SignInCodeViewedNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $viewedBy, public string $purpose, public CarbonInterface $at)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->at->copy()->setTimezone((string) config('oha.timezone'))->format(DateFormats::STAMP);

        return (new MailMessage)
            ->subject('An administrator viewed your OHA platform code')
            ->greeting('Dear '.(strtok(trim((string) ($notifiable->name ?? '')), ' ') ?: 'colleague').',')
            ->line("{$this->viewedBy} viewed the code sent to you ({$this->purpose}) on {$when} (Nairobi time), to help you if it did not reach you.")
            ->line('If you asked AAYMCA for this help, there is nothing to do.')
            ->line('If you did not, someone may be trying to get into your account. Change your password from “Forgotten your password?” on the sign-in page, and tell AAYMCA.');
    }
}
