<?php

namespace App\Notifications;

use App\Support\DateFormats;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone, by email, that their account was signed in to on a computer or phone it had
 * not been used on before (App\Support\KnownDevices), so a sign-in that was not theirs does
 * not go unnoticed.
 */
class NewDeviceSignInNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $device, public string $ip, public CarbonInterface $at)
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
            ->subject('New sign-in to your OHA platform account')
            ->greeting('Dear '.(strtok(trim((string) ($notifiable->name ?? '')), ' ') ?: 'colleague').',')
            ->line('Your account on the AAYMCA Organizational Health platform was just signed in to on a device it had not been used on before:')
            ->line("**{$this->device}**, on {$when} (Nairobi time), from the internet address {$this->ip}.")
            ->line('If this was you, there is nothing to do.')
            ->line('If it was not you, change your password at once from “Forgotten your password?” on the sign-in page, choose to sign out your other devices, and tell a Technical Administrator at AAYMCA.');
    }
}
