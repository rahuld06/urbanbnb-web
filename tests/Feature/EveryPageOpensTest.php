<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\Invoice;
use App\Models\Page;
use App\Models\PricingRule;
use App\Models\Review;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Payments\Data\AuthorizationResult;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * Opens every page and API address the site serves, as the kind of user who
 * would use it, with realistic data behind it, and reports every one that
 * crashes (500) instead of stopping at the first.
 */
final class EveryPageOpensTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private array $failures = [];

    public function test_every_page_opens(): void
    {
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'manual']);
        $this->fakeRazorpay();

        $host = $this->makeHost();
        $host->hostProfile->forceFill(['payout_method' => 'bank_account', 'bank_account_holder' => 'Test Host',
            'bank_ifsc' => 'HDFC0001234', 'bank_account_last4' => '6789', 'bank_account_number_encrypted' => '50100123456789',
            'gstin' => '17ABCDE1234F1Z5'])->save();
        $guest = $this->makeUser();
        $admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin);
        $support = $this->makeUser(['admin_role' => AdminRole::Support], UserRole::Admin);
        $listing = $this->makeListing($host, ['security_deposit_minor' => 100_000]);

        $svc = app(BookingService::class);
        $requested = $svc->createRequest($guest, $listing, CarbonImmutable::parse('2027-01-10'), CarbonImmutable::parse('2027-01-12'), 2)['booking'];
        $confirmed = $svc->createRequest($guest, $listing, CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-22'), 2)['booking'];
        $e = $confirmed->escrowTransaction;
        $svc->handleAuthorized($e, new AuthorizationResult('pay_test_1', $e->gross_amount_minor, 'upi', now()->addDays(2)));
        $confirmed = $svc->approve($confirmed->refresh(), $host)->refresh();

        $this->makeUnit($listing, 'Garden room');
        $invoice = Invoice::query()->where('booking_id', $confirmed->id)->first();
        $thread = app(\App\Services\Messaging\MessagingService::class)->threadFor($confirmed);
        $page = Page::query()->create(['slug' => 'test-page', 'title' => 'Test page', 'body' => 'Hello', 'is_published' => true]);
        $ticket = SupportTicket::query()->create(['reference' => 'TCK-1', 'user_id' => $guest->id, 'category' => 'booking_problem',
            'subject' => 'Question about my stay', 'status' => 'open', 'priority' => 'normal']);
        $ticket->messages()->create(['sender_id' => $guest->id, 'body' => 'When can I check in?']);
        $review = Review::query()->create(['booking_id' => $confirmed->id, 'listing_id' => $listing->id, 'author_id' => $guest->id,
            'host_id' => $host->id, 'rating' => 5, 'comment' => 'Lovely stay']);
        $dispute = Dispute::query()->forceCreate(['reference' => 'DSP-1', 'booking_id' => $confirmed->id,
            'escrow_transaction_id' => $e->id, 'raised_by' => $guest->id, 'source' => 'guest', 'reason_code' => 'not_as_described',
            'description' => 'Not as shown', 'status' => 'open']);
        $rule = PricingRule::query()->forceCreate(['listing_id' => $listing->id, 'name' => 'Weekend', 'rule_type' => 'weekend',
            'scope' => 'listing', 'scope_value' => (string) $listing->id, 'adjustment_type' => 'percent', 'adjustment_bps' => 1000, 'is_active' => true]);
        $doc = $host->verificationDocuments()->first() ?? null;

        // ── Public ──
        foreach (['/', "/stays/{$listing->public_id}", '/help', '/login', '/register', '/forgot-password', '/robots.txt',
            '/.well-known/assetlinks.json', '/app/guest.webmanifest', "/p/{$page->slug}",
            '/api/v1/listings', '/api/v1/listings/map?bounds=20,85,30,97', "/api/v1/listings/{$listing->public_id}",
            "/api/v1/listings/{$listing->public_id}/availability", "/api/v1/listings/{$listing->public_id}/quote?check_in=2027-02-01&check_out=2027-02-03&guests=2",
            "/api/v1/listings/{$listing->public_id}/reviews", '/api/v1/meta', "/api/v1/pages/{$page->slug}",
            '/api/v1/amenity-suggestions?q=wi', '/api/v1/nearby-location?lat=25.57&lng=91.88'] as $url) {
            $this->open('public', $url);
        }

        // ── Guest ──
        $this->actingAs($guest);
        foreach (['/account', '/trips', '/saved', '/messages', "/messages/{$thread->id}", '/support/tickets', '/support/tickets/new',
            "/support/tickets/{$ticket->id}", "/checkout/{$requested->reference}", "/checkout/{$confirmed->reference}/done",
            "/trips/{$confirmed->reference}/sheet", "/trips/{$confirmed->reference}/calendar.ics", "/trips/{$confirmed->reference}/review",
            '/become-a-host', '/email/verify'] as $url) {
            $this->open('guest', $url);
        }
        if ($invoice) {
            $this->open('guest', route('invoices.show', $invoice));
            $this->open('signed', URL::signedRoute('signed.invoice', $invoice));
        }
        $this->open('signed', URL::signedRoute('signed.trip-sheet', $confirmed));
        $this->open('signed', URL::signedRoute('signed.trip-calendar', $confirmed));

        Sanctum::actingAs($guest);
        foreach (['/api/v1/me', '/api/v1/account', '/api/v1/account/channels', '/api/v1/customer/bookings',
            "/api/v1/customer/bookings/{$confirmed->reference}", "/api/v1/customer/kyc", '/api/v1/customer/stay-checklists',
            "/api/v1/customer/bookings/{$confirmed->reference}/documents", '/api/v1/customer/wishlist', '/api/v1/customer/wishlist/ids',
            "/api/v1/bookings/{$confirmed->reference}/thread", '/api/v1/messages', "/api/v1/messages/{$thread->id}",
            '/api/v1/notifications', '/api/v1/tickets', "/api/v1/tickets/{$ticket->id}"] as $url) {
            $this->open('guest api', $url);
        }

        // ── Host ──
        $this->actingAs($host);
        foreach (['/host', '/host/analytics', '/host/calendar', '/host/calendar/all', '/host/guest-reviews', '/host/listings',
            '/host/listings/create', "/host/listings/{$listing->public_id}/calendar", "/host/listings/{$listing->public_id}/edit",
            "/host/listings/{$listing->public_id}/pricing", '/host/payout-account', '/host/pending', '/host/requests',
            '/host/reviews', '/host/verification', '/messages', "/messages/{$thread->id}"] as $url) {
            $this->open('host', $url);
        }
        Sanctum::actingAs($host);
        foreach (['/api/v1/host/analytics', '/api/v1/host/booking-requests', '/api/v1/host/bookings',
            "/api/v1/host/bookings/{$confirmed->reference}", '/api/v1/host/calendar-feeds', '/api/v1/host/dashboard',
            '/api/v1/host/earnings/ledger', '/api/v1/host/earnings/summary', '/api/v1/host/guest-reviews/pending',
            '/api/v1/host/listings', "/api/v1/host/listings/{$listing->public_id}", "/api/v1/host/listings/{$listing->public_id}/calendar",
            '/api/v1/host/payouts/bank-account', '/api/v1/host/profile', '/api/v1/host/reviews', '/api/v1/host/verification'] as $url) {
            $this->open('host api', $url);
        }

        // ── Admin (super admin and support) ──
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $adminPages = ['/admin', '/admin/audit-logs', '/admin/bookings', "/admin/bookings/{$confirmed->id}", '/admin/bulk-listing-import',
            '/admin/calendar-admin', '/admin/contact-settings', '/admin/disputes', "/admin/disputes/{$dispute->id}",
            '/admin/escrow-transactions', "/admin/escrow-transactions/{$e->id}", '/admin/fee-settings', '/admin/finance-desk',
            '/admin/guest-reviews', '/admin/host-ledger', '/admin/host-ledger?tableFilters[period][from]=2026-01-01&tableFilters[period][until]=2026-12-31', '/admin/host-profiles', "/admin/host-profiles/{$host->hostProfile->id}?tab=host-dossier-kyc-documents-tab", "/admin/host-profiles/{$host->hostProfile->id}",
            '/admin/host-review-dashboard', "/admin/host-review-dashboard?host_id={$host->id}", '/admin/invoices',
            '/admin/listing-moderation', "/admin/listing-moderation/{$listing->public_id}", "/admin/listing-moderation/{$listing->public_id}/edit",
            '/admin/messages', '/admin/pages', '/admin/pages/create', "/admin/pages/{$page->id}/edit", '/admin/payment-webhooks',
            '/admin/payouts', '/admin/pricing-rules', '/admin/pricing-rules/create', "/admin/pricing-rules/{$rule->id}/edit",
            '/admin/reviews', '/admin/security-deposits', '/admin/sent-alerts', '/admin/support-tickets',
            "/admin/support-tickets/{$ticket->id}", '/admin/users', '/admin/verification-documents'];
        foreach ([$admin, $support] as $who) {
            $this->actingAs($who);
            foreach ($adminPages as $url) {
                $this->open($who->admin_role->value, $url);
            }
        }

        // After deleting the host and the guest (their bookings and payments stay),
        // no admin page that shows those records may crash.
        app(\App\Services\Users\DeleteUser::class)->delete($host->fresh());
        app(\App\Services\Users\DeleteUser::class)->delete($guest->fresh());
        $this->actingAs($admin);
        foreach ($adminPages as $url) {
            $res = $this->get($url);
            if ($res->status() >= 500) {
                $this->failures[] = "[after delete] {$url} → {$res->status()} ".mb_substr((string) $res->exception?->getMessage(), 0, 220);
            }
        }

        fwrite(STDERR, "\n".($this->failures ? implode("\n", $this->failures) : 'ALL PAGES OPEN')."\n");
        $this->assertSame([], $this->failures);
    }

    private function open(string $as, string $url): void
    {
        $res = $this->get($url, str_starts_with($url, '/api/') ? ['Accept' => 'application/json'] : []);
        // Support staff are kept out of money screens (Filament answers 404 there).
        if ($res->status() >= 500 || ($res->status() === 404 && $as !== 'support')) {
            $ex = $res->exception;
            $where = $ex ? str_replace(base_path().DIRECTORY_SEPARATOR, '', $ex->getFile()).':'.$ex->getLine() : '';
            $this->failures[] = "[{$as}] {$url} → {$res->status()} ".($ex ? mb_substr($ex->getMessage(), 0, 220)." @ {$where}" : '');
        }
    }
}
