<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\BookingStatus;
use App\Enums\EscrowStatus;
use App\Enums\ListingStatus;
use App\Filament\Resources\BookingResource;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Models\Listing;
use App\Models\ListingNight;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

/**
 * Marketplace KPIs, last 30 days where a period applies.
 *
 * GMV is what guests paid. Revenue is what the platform keeps, which is the
 * guest fee plus commission. They are different numbers and conflating them is
 * the commonest way a marketplace flatters itself.
 */
class MarketplaceKpis extends StatsOverviewWidget
{
    public function getHeading(): ?string
    {
        return 'Marketplace';
    }

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    protected function getStats(): array
    {
        // Cached briefly: this is a dashboard, not a ledger, and the queries
        // scan the booking table.
        return Cache::remember('kpi.marketplace', now()->addMinutes(5), function () {
            $since = now()->subDays(30);

            $earning = [BookingStatus::Confirmed, BookingStatus::CheckedIn, BookingStatus::Completed];

            $bookings = Booking::query()->where('created_at', '>=', $since);
            $bookingCount = (clone $bookings)->whereIn('status', $earning)->count();

            $money = EscrowTransaction::query()
                ->where('created_at', '>=', $since)
                ->whereIn('status', [
                    EscrowStatus::HeldInEscrow, EscrowStatus::PayoutProcessing,
                    EscrowStatus::ReleasedToHost, EscrowStatus::Disputed,
                ])
                ->selectRaw('COALESCE(SUM(gross_amount_minor),0) gmv,
                             COALESCE(SUM(guest_service_fee_minor),0) fees,
                             COALESCE(SUM(platform_commission_minor),0) commission,
                             COUNT(*) n')
                ->first();

            $gmv = (int) $money->gmv;
            $revenue = (int) $money->fees + (int) $money->commission;
            $average = $money->n > 0 ? (int) round($gmv / $money->n) : 0;

            // Occupancy: nights sold against nights listings were live for
            $liveListings = Listing::query()->where('status', ListingStatus::Approved)->count();
            $nightsSold = ListingNight::query()
                ->where('source', 'booking')
                ->whereBetween('night', [$since, now()])
                ->count();
            $nightsAvailable = max(1, $liveListings * 30);

            $staying = Booking::query()->where('status', BookingStatus::CheckedIn)->whereNull('checked_out_at')->count();
            $active = $staying + Booking::query()->where('status', BookingStatus::Confirmed)->count();

            return [
                Stat::make('Revenue', '₹'.number_format($revenue / 100))
                    ->description('guest fee plus commission')
                    ->color('success'),

                Stat::make('Active bookings', number_format($active))
                    ->description(number_format($staying).' staying now')
                    ->color('success')
                    ->url(BookingResource::getUrl('index', ['activeTab' => 'upcoming'])),

                Stat::make('Active guests', number_format(
                    Booking::query()->where('created_at', '>=', now()->subDays(90))
                        ->distinct()->count('customer_id')))
                    ->description('booked in 90 days'),

                Stat::make('Active hosts', number_format(
                    Listing::query()->where('status', ListingStatus::Approved)->distinct()->count('host_id')))
                    ->description('with a live listing'),

                Stat::make('Stays ending today', number_format(
                    Booking::query()->where('status', BookingStatus::CheckedIn)->whereNull('checked_out_at')
                        ->whereDate('check_out_date', today())->count()))
                    ->description('not checked out yet')
                    ->url(BookingResource::getUrl('index', ['activeTab' => 'ongoing'])),

                Stat::make('Total users', number_format(User::query()->count()))
                    ->description(number_format(User::query()->where('created_at', '>=', $since)->count()).' in 30 days')
                    ->color('gray'),

                Stat::make('Live properties', number_format($liveListings))
                    ->description(number_format(
                        Listing::query()->where('status', ListingStatus::PendingApproval)->count()
                    ).' waiting for review'),

                Stat::make('Occupancy', round($nightsSold / $nightsAvailable * 100, 1).'%')
                    ->description(number_format($nightsSold).' nights sold')
                    ->color($nightsSold > 0 ? 'success' : 'gray'),

                Stat::make('Bookings', number_format($bookingCount))
                    ->description('confirmed in 30 days'),

                Stat::make('GMV', '₹'.number_format($gmv / 100))
                    ->description('what guests paid, 30 days')
                    ->color('success'),

                Stat::make('Commission', '₹'.number_format((int) $money->commission / 100))
                    ->description('from hosts, 30 days'),

                Stat::make('Average booking', '₹'.number_format($average / 100))
                    ->description('gross per booking'),
            ];
        });
    }
}
