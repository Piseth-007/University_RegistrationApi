<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

class PasswordResetOtpNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $otp,
        public readonly int $expiresInMinutes = 10,
    ) {
        $this->onQueue('high');
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appName = (string) config('app.name', 'University Registration System');
        $name = (string) ($notifiable->name ?? 'User');
        $escapedOtp = e($this->otp);

        return (new MailMessage)
            ->subject("{$appName} — Password Reset OTP Code")
            ->greeting("Hello {$name},")
            ->line('We received a request to reset your password. Enter the 6-digit verification code below to continue:')
            ->line(new HtmlString(
                '<div style="margin:20px 0;padding:16px 24px;background-color:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;text-align:center;">'
                .'<span style="font-family:monospace;font-size:28px;font-weight:700;letter-spacing:8px;color:#781D2B;">'
                .$escapedOtp
                .'</span>'
                .'</div>'
            ))
            ->line("This verification code will expire in {$this->expiresInMinutes} minutes.")
            ->line('If you did not request a password reset, you can safely ignore this email and your password will remain unchanged.')
            ->salutation("Regards,\n{$appName}");
    }
}
