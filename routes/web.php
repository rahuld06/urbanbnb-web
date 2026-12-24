<?php

use App\Http\Controllers\Web\Auth\SessionController;
use App\Http\Controllers\Web\Admin\DisputeEvidenceController;
use App\Http\Controllers\Web\Admin\VerificationFileController;
use App\Http\Controllers\Web\Auth\EmailVerificationController;
use App\Http\Controllers\Web\Auth\FirebaseLoginController;
use App\Http\Controllers\Web\Auth\PasswordResetController;
use App\Http\Controllers\Web\CheckoutController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\InvoiceController;
use App\Http\Controllers\Web\MessageController;
use App\Http\Controllers\Web\SupportController;
use App\Http\Controllers\Web\TicketController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Web\Partner\PartnerController;
use App\Http\Controllers\Web\Host\HostDashboardController;
use App\Http\Controllers\Web\Host\HostLandingController;
use App\Http\Controllers\Web\Host\HostGuestReviewController;
use App\Http\Controllers\Web\Host\HostListingController;
use App\Http\Controllers\Web\Host\HostPricingController;
use App\Http\Controllers\Web\Host\HostReferralController;
use App\Http\Controllers\Web\Host\HostUnitController;
use App\Http\Controllers\Web\Host\HostRequestController;
use App\Http\Controllers\Web\Host\PayoutAccountController;
use App\Http\Controllers\Web\Host\VerificationController;
use App\Http\Controllers\Web\ListingController;
use App\Http\Controllers\Web\CalendarController;
use App\Http\Controllers\Web\Host\CalendarFeedController;
use App\Http\Controllers\Web\Host\HostAnalyticsController;
use App\Http\Controllers\Web\Host\HostCalendarController;
use App\Http\Controllers\Web\Host\HostReviewController;
use App\Http\Controllers\Web\PageController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\ReviewController;
use App\Http\Controllers\Web\TripDocumentController;
use App\Http\Controllers\Web\WishlistController;
use App\Http\Controllers\Web\RobotsController;
use App\Http\Controllers\Web\SetupController;
use App\Http\Controllers\Web\TripController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| UrbanBNB website (Blade)
|--------------------------------------------------------------------------
| Session-based (web guard) counterpart to the token API. Both call the same
| BookingService / EscrowService, so the escrow rules are identical.
| The admin panel lives separately at /admin (Filament).
*/

// Dispute evidence is private; only signed-in admins may fetch a file.
Route::get('/admin-files/disputes/{dispute}/{file}', [DisputeEvidenceController::class, 'show'])
    ->middleware(['auth', 'active'])
    ->name('admin.dispute-evidence');

Route::get('/admin-files/verification/{document}', [VerificationFileController::class, 'show'])
    ->middleware(['auth', 'active'])
    ->name('admin.verification-file');

// Links in admin emails: review one host or one ID. Admin sign-in required; opening a link changes nothing.
Route::middleware(['panel:admin', \Filament\Http\Middleware\Authenticate::class])
    ->prefix('admin-quick')->name('admin.quick.')
    ->controller(\App\Http\Controllers\Web\Admin\QuickActionController::class)->group(function () {
        Route::get('/kyc/{document}', 'kyc')->whereNumber('document')->name('kyc');
        Route::post('/kyc/{document}', 'decideKyc')->whereNumber('document')->name('kyc.decide');
        Route::get('/hosts/{profile}', 'host')->whereNumber('profile')->name('host');
        Route::post('/hosts/{profile}', 'decideHost')->whereNumber('profile')->name('host.decide');
    });

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/stays/{listing}', [ListingController::class, 'show'])->name('stays.show');
Route::get('/help', [SupportController::class, 'show'])->name('support');
Route::view('/grievance-officer', 'grievance')->name('grievance');

// Public page for people thinking about hosting. The host app opens /host?source=app,
// so the controller sends that (and signed-in hosts) straight on to the dashboard.
Route::get('/host', [HostLandingController::class, 'show'])->name('host.landing');
// Freelancer partners: sign-up (starts with an SMS code) and their dashboard.
Route::get('/partner', [PartnerController::class, 'show'])->name('partner.show');
// Live check while a host types a referral code. Same answer as the API's.
Route::get('/referrals/validate/{code}', [ReferralController::class, 'validateCode'])
    ->middleware('throttle:public')->name('referrals.validate');
Route::get('/robots.txt', RobotsController::class);
Route::get('/sitemap.xml', \App\Http\Controllers\Web\SitemapController::class)->name('sitemap');

// Android apps (guest + host): manifests and the asset links that remove the address bar.
Route::get('/app/{app}.webmanifest', [\App\Http\Controllers\Web\AppManifestController::class, 'manifest'])
    ->whereIn('app', ['guest', 'host'])->name('app.manifest');
Route::get('/.well-known/assetlinks.json', [\App\Http\Controllers\Web\AppManifestController::class, 'assetLinks']);

// Trip documents for the mobile apps: short-lived signed links, no session needed.
Route::middleware('signed')->prefix('signed')->name('signed.')->group(function () {
    Route::get('/trips/{booking}/sheet', [\App\Http\Controllers\Web\SignedDocumentController::class, 'tripSheet'])->name('trip-sheet');
    Route::get('/trips/{booking}/calendar.ics', [\App\Http\Controllers\Web\SignedDocumentController::class, 'tripCalendar'])->name('trip-calendar');
    Route::get('/documents/{invoice}', [\App\Http\Controllers\Web\SignedDocumentController::class, 'invoice'])->name('invoice')
        ->where('invoice', '.+');   // invoice numbers contain slashes: INV/2026-27/000001
    // Chat photos and videos: only the two people in the conversation get these links.
    Route::get('/messages/media/{message}', [\App\Http\Controllers\Web\SignedDocumentController::class, 'messageMedia'])->name('message-media');
    Route::get('/inspections/{inspection}/photos/{index}', [\App\Http\Controllers\Web\SignedDocumentController::class, 'inspectionPhoto'])
        ->whereNumber('index')->name('inspection-photo');
});

/*
| Setup console for servers without shell access. Guarded by SETUP_TOKEN in
| .env: without it, or with anything shorter than 32 characters, these routes
| 404. Remove the token once the site is running.
*/
Route::get('/__setup/{token}/{task?}', SetupController::class)
    ->where('token', '[A-Za-z0-9]{32,80}')
    ->where('task', '[a-z\-]{1,20}')
    ->middleware('throttle:20,10');

// A listing's calendar, for other platforms to subscribe to. The token in the
// URL is the authentication: these fetchers cannot sign in.
Route::get('/calendar/{token}.ics', CalendarController::class)
    ->where('token', '[A-Za-z0-9]{20,48}')
    ->name('calendar.export');
Route::get('/p/{page}', [PageController::class, 'show'])->name('pages.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'showLogin'])->name('login');
    Route::post('/login', [SessionController::class, 'login'])->middleware('throttle:6,1');
    Route::get('/register', [SessionController::class, 'showRegister'])->name('register');
    Route::post('/register', [SessionController::class, 'register'])->middleware('throttle:6,1');

    // Google and phone sign-in. The browser talks to Firebase; we verify the
    // resulting token here before any session exists.
    Route::post('/auth/social', [FirebaseLoginController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('auth.social');

    // Forgotten passwords. Throttled hard: this endpoint sends email.
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:5,1')->name('password.update');
});

Route::post('/logout', [SessionController::class, 'logout'])->name('logout');

Route::middleware(['auth', 'active'])->group(function () {
    // ── Guest side ───────────────────────────────────────────────────────
    Route::post('/stays/{listing}/book', [CheckoutController::class, 'store'])->name('bookings.store');
    Route::get('/checkout/{booking}', [CheckoutController::class, 'show'])->name('checkout.show');
    Route::post('/checkout/{booking}/verify', [CheckoutController::class, 'verify'])->name('checkout.verify');
    Route::get('/checkout/{booking}/done', [CheckoutController::class, 'done'])->name('checkout.done');

    Route::get('/documents/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show')
        ->where('invoice', '.+');   // invoice numbers contain slashes

    // Support tickets
    Route::get('/support/tickets', [TicketController::class, 'index'])->name('tickets');
    Route::get('/support/tickets/new', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('/support/tickets', [TicketController::class, 'store'])
        ->middleware('throttle:10,60')->name('tickets.store');
    Route::get('/support/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('/support/tickets/{ticket}/reply', [TicketController::class, 'reply'])
        ->middleware('throttle:30,1')->name('tickets.reply');
    Route::get('/support/attachments/{attachment}', [TicketController::class, 'attachment'])
        ->name('tickets.attachment');

    // Email confirmation
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('signed')->name('verification.verify');
    Route::post('/email/verify/send', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:4,10')->name('verification.send');

    // Account
    Route::get('/account', [ProfileController::class, 'show'])->name('profile');
    Route::patch('/account', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/account/password', [ProfileController::class, 'password'])
        ->middleware('throttle:6,1')->name('profile.password');
    Route::post('/account/notifications', [ProfileController::class, 'notifications'])->name('profile.notifications');
    Route::post('/account/channels', [ProfileController::class, 'channels'])->name('profile.channels');
    Route::post('/account/deactivate', [ProfileController::class, 'deactivate'])
        ->middleware('throttle:3,10')->name('profile.deactivate');

    // Messages, scoped to a booking
    Route::get('/messages', [MessageController::class, 'index'])->name('messages');
    Route::get('/messages/{thread}', [MessageController::class, 'show'])->name('messages.show');
    Route::post('/messages/{thread}', [MessageController::class, 'store'])
        ->middleware('throttle:30,1')->name('messages.store');
    Route::get('/trips/{booking}/message', [MessageController::class, 'start'])->name('messages.start');

    // Saved places
    Route::get('/saved', [WishlistController::class, 'index'])->name('wishlist');
    Route::post('/saved/{listing}', [WishlistController::class, 'toggle'])
        ->middleware('throttle:60,1')->name('wishlist.toggle');
    Route::get('/trips', [TripController::class, 'index'])->name('trips');
    Route::get('/trips/{booking}/sheet', [TripDocumentController::class, 'show'])->name('trips.sheet');
    Route::get('/trips/{booking}/calendar.ics', [TripDocumentController::class, 'calendar'])->name('trips.calendar');
    Route::get('/trips/{booking}/review', [ReviewController::class, 'create'])->name('reviews.create');
    Route::post('/trips/{booking}/review', [ReviewController::class, 'store'])
        ->middleware('throttle:10,1')->name('reviews.store');
    Route::post('/trips/{booking}/cancel', [TripController::class, 'cancel'])->name('trips.cancel');
    Route::get('/trips/{booking}/check-in', [TripController::class, 'checkInForm'])->name('trips.check-in');
    Route::post('/trips/{booking}/check-in', [TripController::class, 'checkIn'])->middleware('throttle:10,1')->name('trips.check-in.store');
    Route::get('/account/kyc', [\App\Http\Controllers\Web\KycController::class, 'show'])->name('kyc');
    // Every update the person was sent, as a record on the site; opening the page marks them read.
    Route::get('/notifications', function (\Illuminate\Http\Request $request) {
        $page = $request->user()->notifications()->latest()->paginate(30);
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return view('account.notifications', ['notifications' => $page]);
    })->name('notifications');
    Route::post('/account/kyc', [\App\Http\Controllers\Web\KycController::class, 'store'])->middleware('throttle:10,1')->name('kyc.store');
    // Six-step host onboarding (profile, property, listing, KYC, payouts, agreement).
    Route::get('/become-a-host', [\App\Http\Controllers\Web\Host\HostOnboardingController::class, 'show'])->name('host.apply.form');
    Route::post('/become-a-host', [\App\Http\Controllers\Web\Host\HostOnboardingController::class, 'store'])
        ->middleware('throttle:6,10')->name('host.apply');
    Route::get('/become-a-host/thank-you', [\App\Http\Controllers\Web\Host\HostOnboardingController::class, 'thanks'])
        ->name('host.onboarding.thanks');

    // ── Freelancer partners ──────────────────────────────────────────────
    Route::post('/partner/register', [PartnerController::class, 'store'])->middleware('throttle:10,1')->name('partner.register');
    Route::get('/partner/dashboard', [PartnerController::class, 'dashboard'])->name('partner.dashboard');

    // ── Host side ────────────────────────────────────────────────────────
    Route::prefix('host')->name('host.')->group(function () {
        // Reachable while pending, so hosts can finish payout setup.
        Route::get('/pending', [HostDashboardController::class, 'pending'])->name('pending');
        // Documents can be sent before approval: that is the point.
        Route::get('/verification', [VerificationController::class, 'show'])->name('verification');
        Route::post('/verification', [VerificationController::class, 'store'])->name('verification.store');
        Route::delete('/verification/{document}', [VerificationController::class, 'destroy'])->name('verification.destroy');

        Route::get('/referrals', [HostReferralController::class, 'index'])->name('referrals');
        Route::get('/analytics', [HostAnalyticsController::class, 'index'])->name('analytics');
        Route::get('/reviews', [HostReviewController::class, 'index'])->name('reviews');
        Route::get('/guest-reviews', [HostGuestReviewController::class, 'index'])->name('guest-reviews');
        Route::post('/bookings/{booking}/guest-review', [HostGuestReviewController::class, 'store'])
            ->middleware('throttle:20,1')->name('guest-reviews.store');
        Route::post('/reviews/{review}/reply', [HostReviewController::class, 'reply'])->name('reviews.reply');

        // The host's own calendar: blocking and opening dates
        Route::get('/listings/{listing}/calendar', [HostCalendarController::class, 'show'])->name('listings.calendar');
        Route::post('/listings/{listing}/calendar/block', [HostCalendarController::class, 'block'])->name('calendar.block');
        Route::post('/listings/{listing}/calendar/unblock', [HostCalendarController::class, 'unblock'])->name('calendar.unblock');
        Route::post('/listings/{listing}/calendar/toggle', [HostCalendarController::class, 'toggle'])->name('calendar.toggle');
        Route::post('/listings/{listing}/calendar/reserve', [HostCalendarController::class, 'reserve'])->name('calendar.reserve');
        Route::get('/calendar/all', [HostCalendarController::class, 'all'])->name('calendar.all');

        // Calendar sync with other platforms
        Route::get('/calendar', [CalendarFeedController::class, 'index'])->name('calendar');
        Route::post('/calendar/{listing}', [CalendarFeedController::class, 'store'])->name('calendar.store');
        Route::post('/calendar/feed/{feed}/sync', [CalendarFeedController::class, 'sync'])->name('calendar.sync');
        Route::post('/calendar/feed/{feed}/interval', [CalendarFeedController::class, 'interval'])->name('calendar.interval');
        Route::delete('/calendar/feed/{feed}', [CalendarFeedController::class, 'destroy'])->name('calendar.destroy');

        Route::get('/payout-account', [PayoutAccountController::class, 'edit'])->name('payout-account');
        Route::get('/legal-details', [\App\Http\Controllers\Web\Host\LegalDetailsController::class, 'edit'])->name('legal-details');
        Route::post('/link-contact', \App\Http\Controllers\Api\Auth\LinkContactController::class)
            ->middleware('throttle:10,1')->name('link-contact');
        Route::post('/legal-details', [\App\Http\Controllers\Web\Host\LegalDetailsController::class, 'update'])
            ->middleware('throttle:20,1')->name('legal-details.update');
        Route::post('/payout-account', [PayoutAccountController::class, 'update'])->name('payout-account.update');

        Route::middleware('host.web')->group(function () {
            // /host itself is the public landing page; the desk moved here.
            Route::get('/dashboard', [HostDashboardController::class, 'index'])->name('dashboard');
            Route::get('/requests', [HostRequestController::class, 'index'])->name('requests');
            Route::post('/requests/{booking}/approve', [HostRequestController::class, 'approve'])->name('requests.approve');
            Route::post('/requests/{booking}/decline', [HostRequestController::class, 'decline'])->name('requests.decline');
            Route::get('/bookings/{booking}/check-out', [HostRequestController::class, 'checkOutForm'])->name('bookings.check-out');
            Route::post('/bookings/{booking}/check-out', [HostRequestController::class, 'checkOut'])->middleware('throttle:10,1')->name('bookings.check-out.store');
            Route::post('/bookings/{booking}/deposit-claim', [HostRequestController::class, 'claimDeposit'])->name('bookings.deposit-claim');

            Route::get('/listings', [HostListingController::class, 'index'])->name('listings');
            Route::get('/listings/create', [HostListingController::class, 'create'])->name('listings.create');
            Route::post('/listings', [HostListingController::class, 'store'])->name('listings.store');
            Route::get('/listings/{listing}/edit', [HostListingController::class, 'edit'])->name('listings.edit');
            Route::put('/listings/{listing}', [HostListingController::class, 'update'])->name('listings.update');
            Route::put('/listings/{listing}/guidebook', [HostListingController::class, 'updateGuidebook'])->name('listings.guidebook');
            Route::post('/listings/{listing}/photos', [HostListingController::class, 'uploadPhoto'])->name('listings.photos');
            Route::delete('/listings/{listing}/photos/{photo}', [HostListingController::class, 'destroyPhoto'])->name('listings.photos.destroy');
            Route::post('/listings/{listing}/submit', [HostListingController::class, 'submit'])->name('listings.submit');

            // Rooms inside a property
            Route::post('/listings/{listing}/units', [HostUnitController::class, 'store'])->name('listings.units.store');
            Route::put('/listings/{listing}/units/{unit}', [HostUnitController::class, 'update'])->name('listings.units.update');
            Route::delete('/listings/{listing}/units/{unit}', [HostUnitController::class, 'destroy'])->name('listings.units.destroy');

            // The host's own pricing rules
            Route::get('/listings/{listing}/pricing', [HostPricingController::class, 'index'])->name('pricing');
            Route::post('/listings/{listing}/pricing', [HostPricingController::class, 'store'])->name('pricing.store');
            Route::post('/listings/{listing}/pricing/{rule}/toggle', [HostPricingController::class, 'toggle'])->name('pricing.toggle');
            Route::delete('/listings/{listing}/pricing/{rule}', [HostPricingController::class, 'destroy'])->name('pricing.destroy');
        });
    });
});

/*
| Editable content pages (privacy, terms, escrow explainers…). Registered last
| so it can never shadow a real route; unknown slugs still 404.
*/
Route::get('/{page}', [PageController::class, 'show'])
    ->where('page', '[a-z0-9\-]+')
    ->name('page');
