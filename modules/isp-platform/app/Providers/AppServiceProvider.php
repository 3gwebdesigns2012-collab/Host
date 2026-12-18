<?php
namespace App\Providers;

use App\Services\Platform\BrandedEmail;
use App\Services\Platform\MailSettings;
use App\Support\BillingPackageCatalog;
use App\Support\PublicPageCatalog;
use App\Support\SiteContent;
use App\Support\SiteMenu;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // SMTP server saved by the administrator (Configuration -> Mail / SMTP). Off by default: the .env values apply.
        MailSettings::apply();

        // Every application email gets one shared database-branded header and footer before transport delivery.
        Event::listen(MessageSending::class, static function (MessageSending $event): void {
            BrandedEmail::decorate($event->message);
        });

        // Public site views share admin-controlled brand/contact settings, billing packages and published CMS links.
        View::composer(['welcome', 'privacy', 'terms', 'pages.*', 'shop.*', 'partials.*'], function ($view) {
            $view->with('serviceMenu', SiteMenu::serviceMenu())
                ->with('site', SiteContent::all())
                ->with('billingPackages', BillingPackageCatalog::forWebsite())
                ->with('publicPages', PublicPageCatalog::navigation());
        });
    }
}
