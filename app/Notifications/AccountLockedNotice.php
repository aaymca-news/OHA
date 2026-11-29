<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone, by email, that their account was locked after repeated failed sign-ins
 * (App\Support\AccountLock), so a stranger guessing their password does not go unnoticed.
 * Email only: while locked they cannot sign in to see a notice in the platform.
 */
class AccountLockedNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $attempts, public int $minutes)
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
        return (new MailMessage)
            ->subject('Your OHA platform account was locked after failed sign-ins')
            ->greeting('Dear '.(strtok(trim((string) ($notifiable->name ?? '')), ' ') ?: 'colleague').',')
            ->line("Someone tried to sign in to your account on the AAYMCA Organizational Health platform with a wrong password {$this->attempts} times, so it is locked for {$this->minutes} minutes.")
            ->line('If this was you, wait and try again, or use “Forgotten your password?” on the sign-in page.')
            ->line('If it was not you, someone may know or be guessing your email address. Your password has not been shared. Consider changing it once you are back in, and tell a Technical Administrator at AAYMCA.');
    }
}
