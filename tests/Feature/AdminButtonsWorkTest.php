<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\HostStatus;
use App\Enums\ListingStatus;
use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Filament\Pages\HostReviewDashboard;
use App\Filament\Resources\HostProfileResource\Pages\ListHostProfiles;
use App\Filament\Resources\ListingModerationResource\Pages\ListPendingListings;
use App\Filament\Resources\SupportTicketResource\Pages\ListTickets;
use App\Filament\Resources\VerificationDocumentResource\Pages\ListVerificationDocuments;
use App\Models\SupportTicket;
use App\Services\Verification\VerificationService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** The admin buttons that decide hosts, documents, stays and tickets really change things. */
final class AdminButtonsWorkTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_documents_then_host_then_stay_get_approved(): void
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['status' => HostStatus::PendingReview])->save();
        $verify = app(VerificationService::class);
        $this->giveLegalDetails($host);
        foreach (['government_id', 'selfie', 'pan', 'property_ownership'] as $type) {
            $verify->submit($host, \App\Enums\VerificationDocumentType::from($type), UploadedFile::fake()->create("{$type}.pdf", 100, 'application/pdf'));
        }

        // Host Review refuses to approve before the documents are checked.
        Livewire::withQueryParams(['host_id' => $host->id])->test(HostReviewDashboard::class)->call('approveHost');
        $this->assertSame(HostStatus::PendingReview, $host->hostProfile->refresh()->status);

        // Verification Queue: approve all four.
        foreach ($host->verificationDocuments()->get() as $doc) {
            Livewire::test(ListVerificationDocuments::class)->callTableAction('approve', $doc);
            $this->assertSame(VerificationStatus::Approved, $doc->refresh()->status);
        }

        // Now Host Review approves, and a note is kept.
        Livewire::withQueryParams(['host_id' => $host->id])->test(HostReviewDashboard::class)
            ->call('approveHost')
            ->set('note', 'Called the host, all fine.')->call('saveNote');
        $this->assertSame(HostStatus::Approved, $host->hostProfile->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'host.admin_note', 'reason' => 'Called the host, all fine.']);

        // Listing moderation: approve, then unpublish.
        $listing = $this->makeListing($host);
        $listing->forceFill(['status' => ListingStatus::PendingApproval])->save();
        Livewire::test(ListPendingListings::class)->callTableAction('approve', $listing);
        $this->assertSame(ListingStatus::Approved, $listing->refresh()->status);
        Livewire::test(ListPendingListings::class, ['activeTab' => 'live'])
            ->callTableAction('unpublish', $listing, data: ['reason' => 'Test listing, removed before launch.']);
        $this->assertNotSame(ListingStatus::Approved, $listing->refresh()->status);
    }

    public function test_reject_needs_a_reason_and_tells_the_host(): void
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['status' => HostStatus::PendingReview])->save();

        Livewire::withQueryParams(['host_id' => $host->id])->test(HostReviewDashboard::class)
            ->set('rejectReason', 'short')->call('rejectHost')->assertHasErrors('rejectReason');
        $this->assertSame(HostStatus::PendingReview, $host->hostProfile->refresh()->status);

        Livewire::withQueryParams(['host_id' => $host->id])->test(HostReviewDashboard::class)
            ->set('rejectReason', 'Property proof is unreadable, please upload a clearer copy.')->call('rejectHost');
        $this->assertSame(HostStatus::Rejected, $host->hostProfile->refresh()->status);
        Notification::assertSentTo($host, \App\Notifications\HostApplicationReviewed::class);
    }

    public function test_staff_reply_to_a_support_ticket(): void
    {
        $guest = $this->makeUser();
        $ticket = SupportTicket::query()->create(['reference' => 'TCK-9', 'user_id' => $guest->id, 'category' => 'booking_problem',
            'subject' => 'Arrival time', 'status' => 'open', 'priority' => 'normal']);

        Livewire::test(ListTickets::class)->callTableAction('reply', $ticket, data: ['body' => 'You can arrive from 2 pm.', 'internal' => false]);
        $this->assertDatabaseHas('ticket_messages', ['support_ticket_id' => $ticket->id, 'body' => 'You can arrive from 2 pm.', 'is_staff' => true]);
    }
}
