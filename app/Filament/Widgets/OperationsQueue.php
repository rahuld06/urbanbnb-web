<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\HostStatus;
use App\Enums\ListingStatus;
use App\Enums\TicketStatus;
use App\Filament\Resources\DisputeResource;
use App\Filament\Resources\HostProfileResource;
use App\Filament\Resources\ListingModerationResource;
use App\Filament\Resources\SupportTicketResource;
use App\Filament\Resources\VerificationDocumentResource;
use App\Models\Dispute;
use App\Models\HostProfile;
use App\Models\Listing;
use App\Models\SupportTicket;
use App\Models\VerificationDocument;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** What is waiting on a person. Each tile links to the queue it counts. */
class OperationsQueue extends StatsOverviewWidget
{
    public function getHeading(): ?string
    {
        return 'Waiting on us';
    }

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 5;
    }

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    protected function getStats(): array
    {
        $hosts = HostProfile::query()->where('status', HostStatus::PendingReview)->count();
        $listings = Listing::query()->where('status', ListingStatus::PendingApproval)->count();
        $kyc = VerificationDocument::query()->where('status', 'pending')->count();
        $tickets = SupportTicket::query()->where('awaiting_staff', true)
            ->whereNotIn('status', [TicketStatus::Resolved, TicketStatus::Closed])->count();
        $disputes = Dispute::query()->whereNull('resolved_at')->count();

        return [
            Stat::make('Host approvals', (string) $hosts)
                ->color($hosts > 0 ? 'warning' : 'success')
                ->url(HostProfileResource::getUrl()),

            Stat::make('Listings to review', (string) $listings)
                ->color($listings > 0 ? 'warning' : 'success')
                ->url(ListingModerationResource::getUrl()),

            Stat::make('KYC documents', (string) $kyc)
                ->color($kyc > 0 ? 'warning' : 'success')
                ->url(VerificationDocumentResource::getUrl()),

            Stat::make('Open tickets', (string) $tickets)
                ->description('waiting on a reply from us')
                ->color($tickets > 0 ? 'warning' : 'success')
                ->url(SupportTicketResource::getUrl()),

            Stat::make('Open disputes', (string) $disputes)
                ->description('money is frozen while these run')
                ->color($disputes > 0 ? 'danger' : 'success')
                ->url(DisputeResource::getUrl()),
        ];
    }
}
