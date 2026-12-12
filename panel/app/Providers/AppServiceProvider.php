<?php

namespace App\Providers;

use App\Audit\AccessEventSubscriber;
use App\Mail\MailSettings;
use App\Sso\EndProviderSession;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sign-ins, failed attempts and every change to the ways of getting in: the audit log.
        Event::subscribe(AccessEventSubscriber::class);

        // People who came through a provider set up for it are signed out there too.
        Event::listen(Logout::class, EndProviderSession::class);

        // How email is sent, as set in Settings → Email, over what panel/.env says.
        MailSettings::apply();
    }
}
