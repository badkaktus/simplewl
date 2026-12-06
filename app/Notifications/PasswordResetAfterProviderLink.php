<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Lang;

/**
 * Tells the owner that the password was reset when a provider login was linked to the account.
 */
class PasswordResetAfterProviderLink extends ResetPassword
{
    public function __construct(#[\SensitiveParameter] string $token, public readonly string $provider)
    {
        parent::__construct($token);
    }

    #[\Override]
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject(Lang::get('Your password has been reset'))
            ->line(Lang::get('You signed in with :provider to an account whose email had not been confirmed yet.', ['provider' => $this->provider]))
            ->line(Lang::get('Someone else could have registered it with your email, so we have reset its password. You can keep signing in with :provider or set a new password.', ['provider' => $this->provider]))
            ->action(Lang::get('Set a new password'), $url)
            ->line(Lang::get('This password reset link will expire in :count minutes.', ['count' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire')]));
    }
}
