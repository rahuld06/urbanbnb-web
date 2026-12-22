<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Booking;
use App\Models\Listing;
use App\Policies\BookingPolicy;
use App\Policies\ListingPolicy;
use App\Services\Payments\PaymentManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentManager::class);
    }

    public function boot(): void
    {
        // Catch lazy-loading and silently dropped attributes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Fail fast on an invalid gateway/payout pairing instead of at first checkout.
        if (! $this->app->runningUnitTests()) {
            $this->app->make(PaymentManager::class)->defaultPayoutDriver();
        }

        // Notification module: observers send what nothing else does; DeliveryLog records every message.
        \App\Models\HostProfile::observe(\App\Observers\HostProfileObserver::class);
        \App\Models\VerificationDocument::observe(\App\Observers\VerificationDocumentObserver::class);
        Listing::observe(\App\Observers\ListingObserver::class);
        Booking::observe(\App\Observers\BookingObserver::class);
        \App\Models\Invoice::observe(\App\Observers\InvoiceObserver::class);
        \Illuminate\Support\Facades\Event::subscribe(\App\Services\Notify\DeliveryLog::class);

        Gate::policy(Booking::class, BookingPolicy::class);
        Gate::policy(Listing::class, ListingPolicy::class);

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('public', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('auth', fn (Request $r) => [
            Limit::perMinute(10)->by($r->ip()),
            Limit::perMinute(5)->by(strtolower((string) $r->input('email'))),
        ]);
        RateLimiter::for('checkout', fn (Request $r) => Limit::perMinute(6)->by($r->user()?->id));
    }
}
