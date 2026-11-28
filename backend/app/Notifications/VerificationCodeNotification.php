<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerificationCodeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $code, public string $purpose) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reset = $this->purpose === 'password_reset';

        return (new MailMessage)
            ->subject($reset ? 'Your password reset code' : 'Verify your email address')
            ->greeting('Hello')
            ->line($reset ? 'Use this code to reset your account password.' : 'Use this code to verify your account email address.')
            ->line($this->code)
            ->line('This code expires in 10 minutes. If you did not request it, you can ignore this email.');
    }

    public function toArray(object $notifiable): array
    {
        return [];
    }
}
