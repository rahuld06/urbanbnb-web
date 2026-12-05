<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\WebhookEventResource\Pages;
use App\Models\WebhookEvent;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * Read-only log of what Razorpay (and RazorpayX) told us: payments authorised,
 * refunds processed, payouts sent or failed. When a guest says "I paid" or a
 * host says "no money arrived", this is where the answer starts, without
 * needing server access. Nothing here can be changed or re-run.
 */
class WebhookEventResource extends Resource
{
    protected static ?string $model = WebhookEvent::class;

    protected static ?string $slug = 'payment-webhooks';

    protected static ?string $navigationIcon = 'heroicon-o-signal';

    protected static ?string $navigationGroup = AdminNavigation::FINANCE;

    protected static ?string $navigationLabel = 'Payment gateway log';

    protected static ?string $modelLabel = 'payment message';

    protected static ?int $navigationSort = 50;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->canModerate() ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $failed = WebhookEvent::query()->whereNotNull('error')->where('created_at', '>=', now()->subDays(7))->count();

        return $failed > 0 ? (string) $failed : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Received')->dateTime('j M, H:i')->sortable()
                    ->description(fn (WebhookEvent $r) => $r->created_at?->diffForHumans()),
                TextColumn::make('provider')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'razorpay' => 'Razorpay',
                        'razorpayx' => 'RazorpayX payouts',
                        default => str($state)->headline()->toString(),
                    }),
                TextColumn::make('type')->label('Event')->searchable(),
                TextColumn::make('reference')->label('About')
                    ->state(fn (WebhookEvent $r) => self::reference($r))->searchable(query: fn ($query, string $search) => $query
                        ->where('payload', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
                    ->copyable()->placeholder('—'),
                TextColumn::make('processed_at')->label('Result')->badge()
                    ->state(fn (WebhookEvent $r) => $r->error ? 'Failed' : ($r->processed_at ? 'Handled' : 'Waiting'))
                    ->color(fn (string $state) => match ($state) {
                        'Failed' => 'danger',
                        'Handled' => 'success',
                        default => 'warning',
                    })
                    ->description(fn (WebhookEvent $r) => $r->error ? str($r->error)->limit(60)->toString() : null),
            ])
            ->filters([
                SelectFilter::make('provider')->options(fn () => WebhookEvent::query()->distinct()->pluck('provider', 'provider')),
                TernaryFilter::make('failed')
                    ->label('Failed only')
                    ->queries(true: fn ($query) => $query->whereNotNull('error'), false: fn ($query) => $query->whereNull('error')),
            ])
            ->actions([ViewAction::make()->label('Details')]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make()->columns(3)->schema([
                TextEntry::make('id')->label('Message ID')->copyable(),
                TextEntry::make('type')->label('Event'),
                TextEntry::make('created_at')->label('Received')->dateTime('j M Y, H:i:s'),
                TextEntry::make('processed_at')->label('Handled at')->dateTime('j M Y, H:i:s')->placeholder('Not handled'),
                TextEntry::make('error')->label('Error')->placeholder('None')->color('danger')->columnSpan(2),
                // state(), not formatStateUsing(): the payload is an array, and Filament
                // would render an array entry item by item and crash on the nested ones.
                TextEntry::make('payload')->label('What was received')->columnSpanFull()
                    ->state(fn (WebhookEvent $r) => new HtmlString('<pre class="text-xs whitespace-pre-wrap">'
                        .e(json_encode(self::redacted($r->payload ?? []), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
                        .'</pre>')),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWebhookEvents::route('/')];
    }

    /** The payment, refund or payout id the message is about, for searching. */
    private static function reference(WebhookEvent $event): ?string
    {
        $p = $event->payload['payload'] ?? [];
        foreach (['payment', 'refund', 'payout', 'fund_account', 'dispute'] as $entity) {
            if ($id = $p[$entity]['entity']['id'] ?? null) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Bank account numbers, card digits, VPAs and contact details are masked:
     * support staff need to see what happened, not the guest's banking data.
     */
    public static function redacted(array $data): array
    {
        $sensitive = ['account_number', 'ifsc', 'vpa', 'address', 'card', 'bank_account', 'email', 'contact', 'phone', 'last4', 'name'];

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, $sensitive, true) && $value !== null && $value !== '') {
                $data[$key] = '•••';   // the whole value, whether text or a nested block
            } elseif (is_array($value)) {
                $data[$key] = self::redacted($value);
            }
        }

        return $data;
    }
}
