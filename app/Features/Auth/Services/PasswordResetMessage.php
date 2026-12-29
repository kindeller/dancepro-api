<?php

namespace App\Features\Auth\Services;

use App\Features\Tracking\Services\EmailBranding;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class PasswordResetMessage
{
    public function __construct(private readonly EmailBranding $branding) {}

    public function for(object $user, string $token): MailMessage
    {
        $url = ResetPassword::$createUrlCallback
            ? call_user_func(ResetPassword::$createUrlCallback, $user, $token)
            : url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));
        $data = [
            'name' => $user->emailGreetingName(),
            'resetUrl' => $url,
            'expiresInMinutes' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
            'branding' => $this->branding->for(null),
        ];

        return (new MailMessage)->subject('Reset your password')
            ->view(['html' => 'emails.tracking.concert-message', 'text' => 'emails.auth.reset-password-text'], $data + [
                'messageHtml' => view('emails.auth.reset-password-content', $data)->render(),
                'accountUrl' => null,
                'openTrackingUrl' => null,
            ]);
    }
}
