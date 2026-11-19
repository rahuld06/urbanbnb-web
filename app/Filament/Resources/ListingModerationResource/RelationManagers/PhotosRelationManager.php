<?php

declare(strict_types=1);

namespace App\Filament\Resources\ListingModerationResource\RelationManagers;

use App\Models\ListingPhoto;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

/** View, reorder and remove a listing's photos. */
class PhotosRelationManager extends RelationManager
{
    protected static string $relationship = 'photos';

    protected static ?string $title = 'Photos';

    protected static ?string $icon = 'heroicon-o-photo';

    /** The owner record's policy is about hosts, so staff rights come from the role. */
    public function isReadOnly(): bool
    {
        return ! (auth()->user()?->canModerate() ?? false);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('caption')->maxLength(160),
            TextInput::make('position')->numeric()->required()->minValue(1)
                ->helperText('1 is the cover photo guests see first.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->emptyStateHeading('No photos')
            ->emptyStateDescription('A listing cannot be approved without them.')
            ->columns([
                ImageColumn::make('path')->label('')->disk('public')->height(64),
                TextColumn::make('position')->label('Order')->alignCenter(),
                TextColumn::make('caption')->placeholder('—'),
                TextColumn::make('created_at')->label('Added')->since()->toggleable(),
            ])
            ->actions([
                EditAction::make()->visible(fn () => auth()->user()->canModerate()),
                DeleteAction::make()
                    ->visible(fn () => auth()->user()->canModerate())
                    ->before(function (ListingPhoto $record) {
                        // Remove the file too, or storage fills with orphans.
                        Storage::disk('public')->delete($record->path);
                    })
                    ->after(fn () => Notification::make()->title('Photo removed')->success()->send()),
            ]);
    }
}
