<?php

namespace App\Notifications;

use App\Support\DateFormats;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a National General Secretary or Board Chairperson, by email, about their yearly
 * access review (App\Support\AccessReview): a week before their sign-in would be paused
 * ("warning"), and when it is ("suspended"). Email only: once paused, they cannot sign in to
 * see a notice in the platform.
 */
class AccessReviewNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $stage, public CarbonInterface $pauseOn)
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
        $mail = (new MailMessage)->greeting('Dear '.(strtok(trim((string) ($notifiable->name ?? '')), ' ') ?: 'colleague').',');

        return $this->stage === 'suspended'
            ? $mail->subject('Your access to the OHA platform is paused')
                ->line('Once a year, AAYMCA confirms that each National General Secretary and Board Chairperson is still in the role. Yours was not confirmed in time, so your sign-in to the AAYMCA Organizational Health platform is paused.')
                ->line('Nothing of yours has been removed. If you are still in the role, ask your contact at AAYMCA to confirm you, and you can sign in again straight away.')
            : $mail->subject('Please ask AAYMCA to confirm your access to the OHA platform')
                ->line('Once a year, AAYMCA confirms that each National General Secretary and Board Chairperson is still in the role. Yours has not been confirmed yet.')
                ->line('If you are still in the role, please ask your contact at AAYMCA to confirm you before '.$this->pauseOn->format(DateFormats::DAY).'. Otherwise your sign-in will be paused on that day, until they do.');
    }
}
