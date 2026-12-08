<?php

declare(strict_types=1);

namespace App\Filament\Resources\HostLedgerResource\Pages;

use App\Enums\BookingStatus;
use App\Enums\EscrowStatus;
use App\Filament\Resources\HostLedgerResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ListHostLedger extends ListRecords
{
    use \App\Filament\Concerns\DownloadsCsv;

    protected static string $resource = HostLedgerResource::class;

    protected function csvHoldsMoney(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return static::getResource()::table($table)
            ->modifyQueryUsing(fn (Builder $query) => $this->withTotals($query));
    }

    /** Adds the per-host counts and money totals as columns, in the database. */
    private function withTotals(Builder $query): Builder
    {
        $period = $this->tableFilters['period'] ?? [];
        $from = filled($period['from'] ?? null) ? Carbon::parse($period['from'])->startOfDay() : null;
        $until = filled($period['until'] ?? null) ? Carbon::parse($period['until'])->endOfDay() : null;

        $listings = fn () => DB::table('listings')
            ->whereColumn('listings.host_id', 'host_profiles.user_id')
            ->whereNull('listings.deleted_at');

        $escrow = function (array $statuses) use ($from, $until) {
            return DB::table('escrow_transactions')
                ->whereColumn('escrow_transactions.host_id', 'host_profiles.user_id')
                ->whereIn('escrow_transactions.status', array_map(fn (EscrowStatus $s) => $s->value, $statuses))
                ->when($from, fn ($q) => $q->whereRaw('COALESCE(escrow_transactions.held_at, escrow_transactions.created_at) >= ?', [$from]))
                ->when($until, fn ($q) => $q->whereRaw('COALESCE(escrow_transactions.held_at, escrow_transactions.created_at) <= ?', [$until]));
        };

        $earned = [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed, EscrowStatus::PayoutProcessing, EscrowStatus::ReleasedToHost];
        $held = [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed, EscrowStatus::PayoutProcessing];

        $bookings = DB::table('bookings')
            ->whereColumn('bookings.host_id', 'host_profiles.user_id')
            ->whereIn('bookings.status', [BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value, BookingStatus::Completed->value])
            ->when($from, fn ($q) => $q->where('bookings.created_at', '>=', $from))
            ->when($until, fn ($q) => $q->where('bookings.created_at', '<=', $until));

        return $query
            ->select('host_profiles.*')
            ->selectSub($listings()->selectRaw('COUNT(*)'), 'properties')
            ->selectSub($listings()->where('listings.status', 'approved')->selectRaw('COUNT(*)'), 'live_listings')
            ->selectSub($listings()->join('listing_units', 'listing_units.listing_id', '=', 'listings.id')->selectRaw('COUNT(*)'), 'rooms')
            ->selectSub($bookings->selectRaw('COUNT(*)'), 'bookings')
            ->selectSub($escrow($earned)->selectRaw('COALESCE(SUM(gross_amount_minor), 0)'), 'gross_minor')
            ->selectSub($escrow($earned)->selectRaw('COALESCE(SUM(platform_commission_minor + COALESCE(guest_service_fee_minor, 0)), 0)'), 'commission_minor')
            ->selectSub($escrow($earned)->selectRaw('COALESCE(SUM(commission_gst_minor), 0)'), 'commission_gst_minor')
            ->selectSub($escrow([EscrowStatus::ReleasedToHost])->selectRaw('COALESCE(SUM(COALESCE(settlement_host_payout_minor, host_payout_minor)), 0)'), 'released_minor')
            ->selectSub($escrow($held)->selectRaw('COALESCE(SUM(host_payout_minor), 0)'), 'held_minor');
    }
}
