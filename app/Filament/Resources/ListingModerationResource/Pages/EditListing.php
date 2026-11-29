<?php

namespace App\Filament\Resources\ListingModerationResource\Pages;

use App\Enums\ListingStatus;
use App\Filament\Resources\ListingModerationResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Log;

class EditListing extends EditRecord
{
    protected static string $resource = ListingModerationResource::class;

    public function getTitle(): string
    {
        return 'Edit: '.$this->record->title;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('review')
                ->label('Back to review')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(fn () => ListingModerationResource::getUrl('view', [$this->record])),

            Action::make('preview')
                ->label('Open public page')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => url('/stays/'.$this->record->public_id))
                ->openUrlInNewTab(),
        ];
    }

    /**
     * An edit by staff is worth a trace: it is somebody else's listing.
     *
     * moderated_by is guarded on the model, so it is written with forceFill
     * rather than through the form, which would silently drop it.
     */
    protected function handleRecordUpdate($record, array $data): \Illuminate\Database\Eloquent\Model
    {
        $before = $record->only(array_keys($data));

        $record->fill($data);
        $record->forceFill(['moderated_by' => auth()->id()]);
        $record->save();

        // Casts turn some fields into enums or dates, which cannot be cast to a string directly.
        $plain = fn ($v) => match (true) {
            $v instanceof \BackedEnum => (string) $v->value,
            $v instanceof \DateTimeInterface => $v->format('Y-m-d H:i:s'),
            is_array($v) => json_encode($v),
            default => (string) $v,
        };
        $changed = array_keys(array_udiff_assoc($data, $before, fn ($a, $b) => $plain($a) <=> $plain($b)));

        Log::info('Admin edited a listing', [
            'listing' => $record->public_id,
            'admin' => auth()->id(),
            'fields' => $changed,
        ]);

        return $record;
    }

    protected function afterSave(): void
    {
        if ($this->record->status === ListingStatus::Approved) {
            Notification::make()
                ->title('Saved')
                ->body('This listing is live, so guests see the change immediately.')
                ->warning()
                ->send();
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        // Replaced by afterSave() when the listing is live.
        return $this->record->status === ListingStatus::Approved
            ? null
            : Notification::make()->title('Saved')->success();
    }
}
