<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\ListingModerationResource;
use App\Models\Listing;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;

/**
 * What guests are interested in: the stays saved most in the last 30 days,
 * next to how often they are actually booked. Many saves and few bookings
 * usually means a price, photo or availability problem worth a word with the host.
 */
class MostSavedStays extends TableWidget
{
    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Most-saved stays (last 30 days)';

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public function table(Table $table): Table
    {
        $since = now()->subDays(30);

        return $table
            ->query(fn () => Listing::query()
                ->select('listings.*')
                ->selectSub(DB::table('wishlists')->selectRaw('COUNT(*)')
                    ->whereColumn('wishlists.listing_id', 'listings.id')
                    ->where('wishlists.created_at', '>=', $since), 'recent_saves')
                ->selectSub(DB::table('bookings')->selectRaw('COUNT(*)')
                    ->whereColumn('bookings.listing_id', 'listings.id')
                    ->where('bookings.created_at', '>=', $since), 'recent_bookings')
                ->whereExists(fn ($q) => $q->from('wishlists')
                    ->whereColumn('wishlists.listing_id', 'listings.id')
                    ->where('wishlists.created_at', '>=', $since))
                ->orderByDesc('recent_saves'))
            ->paginated(false)
            ->defaultPaginationPageOption(5)
            ->modifyQueryUsing(fn ($query) => $query->limit(5))
            ->columns([
                TextColumn::make('title')->weight('bold')->description(fn (Listing $r) => $r->city),
                TextColumn::make('recent_saves')->label('Saved')->alignCenter(),
                TextColumn::make('recent_bookings')->label('Booked')->alignCenter(),
                TextColumn::make('nightly_price_minor')->label('Per night')->alignEnd()
                    ->formatStateUsing(fn (int $state) => '₹'.number_format($state / 100)),
            ])
            ->recordUrl(fn (Listing $r) => ListingModerationResource::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('Nobody has saved a stay in the last 30 days');
    }
}
