<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\BookingStatus;
use App\Filament\Resources\GuestReviewResource;
use App\Models\Booking;
use App\Models\GuestReview;
use App\Models\Review;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Are reviews happening, and are the reminders earning their keep?
 * Looks at stays that ended in the last 30 days.
 */
class ReviewHealth extends StatsOverviewWidget
{
    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = 'full';

    public function getHeading(): ?string
    {
        return 'Reviews (stays ended in the last 30 days)';
    }

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    protected function getStats(): array
    {
        $ended = Booking::query()
            ->whereIn('status', [BookingStatus::CheckedIn, BookingStatus::Completed])
            ->whereBetween('check_out_date', [now()->subDays(30)->toDateString(), now()->toDateString()]);

        $stays = (clone $ended)->count();
        $guestReviewed = (clone $ended)->whereHas('review')->count();
        $hostReviewed = (clone $ended)->whereHas('guestReview')->count();
        $reminded = (clone $ended)->where('review_reminders_sent', '>', 0)->count();
        $remindedThenReviewed = (clone $ended)->where('review_reminders_sent', '>', 0)->whereHas('review')->count();

        $pct = fn (int $part, int $whole) => $whole > 0 ? round($part * 100 / $whole).'%' : '—';

        $lowGuestReviews = GuestReview::query()->published()->where('rating', '<=', 2)
            ->where('created_at', '>=', now()->subDays(30))->count();
        $lowListingReviews = Review::query()->where('rating', '<=', 2)->where('is_published', true)
            ->where('created_at', '>=', now()->subDays(30))->count();

        return [
            Stat::make('Guests who reviewed', $pct($guestReviewed, $stays))
                ->description($guestReviewed.' of '.$stays.' stays'),
            Stat::make('Hosts who reviewed the guest', $pct($hostReviewed, $stays))
                ->description($hostReviewed.' of '.$stays.' stays'),
            Stat::make('Reminders that worked', $pct($remindedThenReviewed, $reminded))
                ->description($remindedThenReviewed.' of '.$reminded.' reminded guests went on to review'),
            Stat::make('1–2 star reviews', (string) ($lowGuestReviews + $lowListingReviews))
                ->description($lowListingReviews.' of stays · '.$lowGuestReviews.' of guests')
                ->color(($lowGuestReviews + $lowListingReviews) > 0 ? 'warning' : 'success')
                ->url(GuestReviewResource::getUrl()),
        ];
    }
}
