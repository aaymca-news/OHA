<?php

namespace App\Notifications;

use App\Models\SignInCode;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * The 6-digit code, to the person's own email (App\Support\SignInCodes): to sign in on a
 * new computer or phone, or to choose a new password. Sent at once, never queued: the
 * person is waiting for it, and whether it went is recorded.
 */
class SignInCodeNotice extends Notification
{
    /** Marks the email as a sign-in code, which the demo site lets through (DemoMail). */
    public const HEADER = 'X-OHA-Sign-In-Code';

    public function __construct(public string $digits, public string $purpose, public int $minutes) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $forPassword = $this->purpose === SignInCode::PASSWORD;
        $spaced = substr($this->digits, 0, 3).' '.substr($this->digits, 3);

        return (new MailMessage)
            ->withSymfonyMessage(fn (Email $message) => $message->getHeaders()->addTextHeader(self::HEADER, '1'))
            ->subject(($forPassword ? 'Your code to choose a new password: ' : 'Your sign-in code: ').$spaced)
            ->greeting('Dear '.(strtok(trim((string) ($notifiable->name ?? '')), ' ') ?: 'colleague').',')
            ->line($forPassword
                ? 'Use this code to choose a new password for the AAYMCA Organizational Health platform:'
                : 'Use this code to finish signing in to the AAYMCA Organizational Health platform on a device you have not used before:')
            ->line('**'.$spaced.'**')
            ->line("It works once, for {$this->minutes} minutes.")
            ->line($forPassword
                ? 'If you did not ask to change your password, ignore this email: your password stays as it is.'
                : 'If you are not signing in right now, someone may know your password. Change it from “Forgotten your password?” on the sign-in page, and tell a Technical Administrator at AAYMCA.');
    }
}
