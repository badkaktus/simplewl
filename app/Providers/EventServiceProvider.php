<?php

namespace App\Providers;

use App\Listeners\SignUpListener;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use SocialiteProviders\GitHub\GitHubExtendSocialite;
use SocialiteProviders\Google\GoogleExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Telegram\TelegramExtendSocialite;

class EventServiceProvider extends ServiceProvider
{
    #[\Override]
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
            SignUpListener::class,
        ],
        SocialiteWasCalled::class => [
            GoogleExtendSocialite::class.'@handle',
            TelegramExtendSocialite::class.'@handle',
            GitHubExtendSocialite::class.'@handle',
        ],
    ];

    /**
     * Register any events for your application.
     */
    #[\Override]
    public function boot(): void
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    #[\Override]
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
