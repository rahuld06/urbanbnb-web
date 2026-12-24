<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\FirebaseAuthController;
use App\Http\Controllers\Api\Customer\BookingController as CustomerBookingController;
use App\Http\Controllers\Api\Customer\DisputeController;
use App\Http\Controllers\Api\Customer\PaymentController;
use App\Http\Controllers\Api\Host\BankAccountController;
use App\Http\Controllers\Api\Customer\ListingSearchController;
use App\Http\Controllers\Api\Host\BookingRequestController;
use App\Http\Controllers\Api\Host\CheckInController;
use App\Http\Controllers\Api\Host\EarningsController;
use App\Http\Controllers\Api\Host\HostProfileController;
use App\Http\Controllers\Api\Host\ListingController as HostListingController;
use App\Http\Controllers\Api\Host\VerificationController;
use App\Http\Controllers\Api\Partner\PartnerController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\Webhooks\RazorpayWebhookController;
use App\Http\Controllers\Api\App\AccountController;
use App\Http\Controllers\Api\App\DeviceController;
use App\Http\Controllers\Api\App\HostGuestReviewController;
use App\Http\Controllers\Api\App\GuestController;
use App\Http\Controllers\Api\App\HostToolsController;
use App\Http\Controllers\Api\App\MessageController;
use App\Http\Controllers\Api\App\MetaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| UrbanBNB API  (prefix: /api, versioned under /v1)
|--------------------------------------------------------------------------
| Scope isolation:
|   • Tokens carry Sanctum abilities: customers get ['customer'], hosts get
|     ['customer','host'], admins get none (they use Filament on /admin).
|   • `abilities:host` rejects customer tokens at the route layer.
|   • `host.approved` adds the profile-status gate on top.
|   • Policies (BookingPolicy/ListingPolicy) enforce row ownership inside each group.
*/

// ── Gateway webhooks (signature-verified, no auth, no /v1) ────────────────────
Route::post('razorpay/webhook', [RazorpayWebhookController::class, 'payments'])->name('razorpay.webhook');
Route::post('razorpay/x-webhook', [RazorpayWebhookController::class, 'payouts'])->name('razorpayx.webhook');

Route::prefix('v1')->name('api.')->group(function () {

    // ── Public ───────────────────────────────────────────────────────────────
    Route::middleware('throttle:auth')->prefix('auth')->name('auth.')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->name('register');
        Route::post('login', [AuthController::class, 'login'])->name('login');
        // Google and phone sign-in: the app proves identity with Firebase,
        // we verify that proof and issue our own token.
        Route::post('firebase', FirebaseAuthController::class)->name('firebase');
    });

    Route::middleware('throttle:public')->group(function () {
        Route::get('listings', [ListingSearchController::class, 'index'])->name('listings.index');
        // Declared before {listing} so "map" is not read as a listing id.
        Route::get('listings/map', [ListingSearchController::class, 'map'])->name('listings.map');
        Route::get('listings/{listing}', [ListingSearchController::class, 'show'])->name('listings.show');
        Route::get('listings/{listing}/quote', [ListingSearchController::class, 'quote'])->name('listings.quote');
        Route::get('listings/{listing}/reviews', [MetaController::class, 'reviews'])->name('listings.reviews');
        Route::get('listings/{listing}/availability', [MetaController::class, 'availability'])->name('listings.availability');
        Route::get('meta', [MetaController::class, 'index'])->name('meta');
        Route::get('pages/{page}', [MetaController::class, 'page'])->name('pages.show');
        // Support inboxes and referral rewards, for both apps.
        Route::get('app-config', [MetaController::class, 'appConfig'])->name('app-config');
        // Checked while a host types a referral code; an app token is optional.
        Route::get('referrals/validate/{code}', [ReferralController::class, 'validateCode'])->name('referrals.validate');
    });

    // Freelancer partner sign-up. The phone's Firebase token is the proof, so no account is needed first.
    Route::post('partner/register', [PartnerController::class, 'register'])
        ->middleware('throttle:10,1')->name('partner.register');

    Route::post('auth/forgot-password', [AccountController::class, 'forgotPassword'])
        ->middleware('throttle:5,1')->name('auth.forgot-password');

    // ── Authenticated (any role with a token) ────────────────────────────────
    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        // Add a verified Gmail or mobile number (Firebase token) to this account.
        Route::post('auth/link', \App\Http\Controllers\Api\Auth\LinkContactController::class)
            ->middleware('throttle:10,1')->name('auth.link');

        // Account (both apps)
        Route::post('auth/refresh', [AccountController::class, 'refreshToken'])->middleware('throttle:10,1')->name('auth.refresh');
        Route::get('account', [AccountController::class, 'show'])->name('account.show');
        Route::patch('account', [AccountController::class, 'update'])->name('account.update');
        Route::post('account/avatar', [AccountController::class, 'avatar'])->name('account.avatar');
        Route::post('account/password', [AccountController::class, 'password'])->middleware('throttle:6,1')->name('account.password');
        // For accounts made with Google or phone sign-in, which have no password yet.
        Route::post('account/set-password', [AccountController::class, 'setPassword'])->middleware('throttle:6,1')->name('account.set-password');
        Route::post('account/notifications', [AccountController::class, 'notifications'])->name('account.notifications');
        Route::post('account/verify-email', [AccountController::class, 'sendVerification'])->middleware('throttle:4,10')->name('account.verify-email');
        Route::post('account/deactivate', [AccountController::class, 'deactivate'])->middleware('throttle:3,10')->name('account.deactivate');
        // Push registration and alert switches (both apps)
        Route::post('devices', [DeviceController::class, 'store'])->middleware('throttle:20,1')->name('devices.store');
        Route::delete('devices', [DeviceController::class, 'destroy'])->name('devices.destroy');
        Route::get('account/channels', [DeviceController::class, 'channels'])->name('account.channels');
        Route::patch('account/channels', [DeviceController::class, 'updateChannels'])->name('account.channels.update');

        Route::get('notifications', [AccountController::class, 'notificationsFeed'])->name('notifications.index');
        Route::post('notifications/read', [AccountController::class, 'markNotificationsRead'])->name('notifications.read');

        // Messages (both apps; ?as=guest|host narrows the list)
        Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
        Route::get('messages/{thread}', [MessageController::class, 'show'])->name('messages.show');
        Route::post('messages/{thread}', [MessageController::class, 'store'])->middleware('throttle:30,1')->name('messages.store');
        Route::get('bookings/{booking}/thread', [MessageController::class, 'forBooking'])->name('bookings.thread');

        // Support tickets (both apps)
        Route::get('tickets', [GuestController::class, 'tickets'])->name('tickets.index');
        Route::post('tickets', [GuestController::class, 'storeTicket'])->middleware('throttle:10,60')->name('tickets.store');
        Route::get('tickets/{ticket}', [GuestController::class, 'showTicket'])->name('tickets.show');
        Route::post('tickets/{ticket}/reply', [GuestController::class, 'replyTicket'])->middleware('throttle:30,1')->name('tickets.reply');
        Route::get('ticket-attachments/{attachment}', [GuestController::class, 'ticketAttachment'])->name('tickets.attachment');

        // ── CUSTOMER scope ───────────────────────────────────────────────────
        Route::middleware('abilities:customer')
            ->prefix('customer')->name('customer.')
            ->group(function () {
                Route::get('bookings', [CustomerBookingController::class, 'index'])->name('bookings.index');
                Route::get('bookings/{booking}', [CustomerBookingController::class, 'show'])->name('bookings.show');
                Route::post('bookings', [CustomerBookingController::class, 'store'])
                    ->middleware('throttle:checkout')->name('bookings.store');
                Route::post('bookings/{booking}/payment', [CustomerBookingController::class, 'resumePayment'])
                    ->middleware('throttle:checkout')->name('bookings.payment.resume');
                Route::post('bookings/{booking}/payment/verify', [PaymentController::class, 'verify'])
                    ->middleware('throttle:checkout')->name('bookings.payment.verify');
                Route::post('bookings/{booking}/cancel', [CustomerBookingController::class, 'cancel'])->name('bookings.cancel');
                Route::post('bookings/{booking}/check-in', [\App\Http\Controllers\Api\Customer\StayController::class, 'checkIn'])->middleware('throttle:10,1')->name('bookings.check-in');
                Route::get('bookings/{booking}/check-out-code', [\App\Http\Controllers\Api\Customer\StayController::class, 'checkOutCode'])->name('bookings.check-out-code');
                Route::get('kyc', [\App\Http\Controllers\Api\Customer\StayController::class, 'kyc'])->name('kyc.show');
                Route::post('kyc', [\App\Http\Controllers\Api\Customer\StayController::class, 'submitKyc'])->middleware('throttle:10,1')->name('kyc.store');
                Route::get('stay-checklists', [\App\Http\Controllers\Api\Customer\StayController::class, 'checklists'])->name('stay-checklists');
                Route::post('bookings/{booking}/disputes', [DisputeController::class, 'store'])->name('bookings.disputes.store');
                Route::post('bookings/{booking}/review', [GuestController::class, 'storeReview'])->middleware('throttle:10,1')->name('bookings.review');
                Route::get('bookings/{booking}/documents', [GuestController::class, 'documents'])->name('bookings.documents');

                Route::get('wishlist', [GuestController::class, 'wishlist'])->name('wishlist.index');
                Route::get('wishlist/ids', [GuestController::class, 'wishlistIds'])->name('wishlist.ids');
                Route::post('wishlist/{listing}', [GuestController::class, 'toggleWishlist'])->middleware('throttle:60,1')->name('wishlist.toggle');

                // Become a host (creates a pending host profile)
                Route::post('host-application', [HostProfileController::class, 'apply'])->name('host-application');
            });

        // The same application under the address the host app uses for sign-up.
        Route::post('host/register', [HostProfileController::class, 'apply'])
            ->middleware('abilities:customer')->name('host.register');

        // ── PARTNER scope ────────────────────────────────────────────────────
        Route::get('partner/dashboard', [PartnerController::class, 'dashboard'])
            ->middleware('abilities:partner')->name('partner.dashboard');

        // ── HOST scope ───────────────────────────────────────────────────────
        Route::middleware('abilities:host')
            ->prefix('host')->name('host.')
            ->group(function () {
                // Reachable while pending review, so hosts can see status and finish onboarding.
                Route::get('profile', [HostProfileController::class, 'show'])->name('profile.show');
                Route::patch('profile', [HostProfileController::class, 'update'])->name('profile.update');
                // Payout destination (RazorpayX default). Allowed before approval so
                // hosts can finish setup while under review.
                // KYC: allowed before approval, since approval depends on it.
                Route::get('verification', [VerificationController::class, 'index'])->name('verification.index');
                Route::post('verification', [VerificationController::class, 'store'])
                    ->middleware('throttle:auth')->name('verification.store');
                Route::delete('verification/{document}', [VerificationController::class, 'destroy'])->name('verification.destroy');
                Route::get('legal-details', [\App\Http\Controllers\Api\Host\LegalDetailsController::class, 'show'])->name('legal-details.show');
                Route::put('legal-details', [\App\Http\Controllers\Api\Host\LegalDetailsController::class, 'update'])
                    ->middleware('throttle:auth')->name('legal-details.update');

                Route::get('dashboard', [HostToolsController::class, 'dashboard'])->name('dashboard');
                Route::get('referrals', [ReferralController::class, 'mine'])->name('referrals');
                Route::get('guest-reviews/pending', [HostGuestReviewController::class, 'pending'])->name('guest-reviews.pending');
                Route::post('bookings/{booking}/guest-review', [HostGuestReviewController::class, 'store'])
                    ->middleware('throttle:20,1')->name('bookings.guest-review');
                Route::post('bookings/{booking}/deposit-claim', [HostGuestReviewController::class, 'claimDeposit'])
                    ->middleware('throttle:10,1')->name('bookings.deposit-claim');
                Route::get('payouts/bank-account', [BankAccountController::class, 'show'])->name('payouts.bank-account.show');
                Route::post('payouts/bank-account', [BankAccountController::class, 'store'])
                    ->middleware('throttle:auth')->name('payouts.bank-account.store');

                // Everything below requires an APPROVED host profile.
                Route::middleware('host.approved')->group(function () {
                    Route::get('listings', [HostListingController::class, 'index'])->name('listings.index');
                    Route::post('listings', [HostListingController::class, 'store'])->name('listings.store');
                    Route::get('listings/{listing}', [HostListingController::class, 'show'])->name('listings.show');
                    Route::patch('listings/{listing}', [HostListingController::class, 'update'])->name('listings.update');
                    Route::delete('listings/{listing}', [HostListingController::class, 'destroy'])->name('listings.destroy');
                    Route::post('listings/{listing}/photos', [HostListingController::class, 'uploadPhoto'])->name('listings.photos.store');

                    // Submitting for moderation also requires a verified payout destination.
                    Route::post('listings/{listing}/submit', [HostListingController::class, 'submit'])
                        ->middleware('host.approved:payouts')->name('listings.submit');

                    Route::get('booking-requests', [BookingRequestController::class, 'index'])->name('booking-requests.index');
                    Route::post('booking-requests/{booking}/approve', [BookingRequestController::class, 'approve'])->name('booking-requests.approve');
                    Route::post('booking-requests/{booking}/decline', [BookingRequestController::class, 'decline'])->name('booking-requests.decline');

                    Route::get('bookings/{booking}/check-in-code', [CheckInController::class, 'code'])->name('bookings.check-in-code');
                    Route::post('bookings/{booking}/check-out', [CheckInController::class, 'checkOut'])->middleware('throttle:10,1')->name('bookings.check-out');
                    Route::get('stay-checklists', [\App\Http\Controllers\Api\Customer\StayController::class, 'checklists'])->name('stay-checklists');

                    Route::get('earnings/summary', [EarningsController::class, 'summary'])->name('earnings.summary');
                    Route::get('earnings/ledger', [EarningsController::class, 'ledger'])->name('earnings.ledger');

                    Route::get('bookings', [HostToolsController::class, 'bookings'])->name('bookings.index');
                    Route::get('bookings/{booking}', [HostToolsController::class, 'booking'])->name('bookings.show');
                    Route::delete('listings/{listing}/photos/{photo}', [HostToolsController::class, 'destroyPhoto'])->name('listings.photos.destroy');

                    Route::get('listings/{listing}/calendar', [HostToolsController::class, 'calendar'])->name('calendar.show');
                    Route::post('listings/{listing}/calendar/block', [HostToolsController::class, 'block'])->name('calendar.block');
                    Route::post('listings/{listing}/calendar/unblock', [HostToolsController::class, 'unblock'])->name('calendar.unblock');
                    Route::post('listings/{listing}/calendar/reserve', [HostToolsController::class, 'reserve'])->name('calendar.reserve');

                    Route::get('calendar-feeds', [HostToolsController::class, 'feeds'])->name('feeds.index');
                    Route::post('listings/{listing}/calendar-feeds', [HostToolsController::class, 'storeFeed'])->name('feeds.store');
                    Route::post('calendar-feeds/{feed}/sync', [HostToolsController::class, 'syncFeed'])->middleware('throttle:10,1')->name('feeds.sync');
                    Route::patch('calendar-feeds/{feed}', [HostToolsController::class, 'updateFeed'])->name('feeds.update');
                    Route::delete('calendar-feeds/{feed}', [HostToolsController::class, 'destroyFeed'])->name('feeds.destroy');

                    Route::get('analytics', [HostToolsController::class, 'analytics'])->name('analytics');
                    Route::get('reviews', [HostToolsController::class, 'reviews'])->name('reviews.index');
                    Route::post('reviews/{review}/reply', [HostToolsController::class, 'replyReview'])->name('reviews.reply');
                });
            });
    });
});

Route::get('/v1/nearby-location', \App\Http\Controllers\Api\NearbyLocationController::class);
Route::get('/v1/amenity-suggestions', \App\Http\Controllers\Api\AmenitySuggestionsController::class);
