<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\PageResource\Pages;
use App\Models\Page;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** Content pages: policies, explainers, anything the footer links to. */
class PageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-duplicate';

    protected static ?string $navigationGroup = AdminNavigation::SETTINGS;

    protected static ?string $navigationLabel = 'Website pages';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'title';

    public static function canViewAny(): bool
    {
        return auth()->user()?->canModerate() ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make()->columns(2)->schema([
                TextInput::make('title')
                    ->required()->maxLength(160)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (string $state, callable $set, ?Page $record) => $record
                        ? null
                        : $set('slug', Str::slug($state))),
                TextInput::make('slug')
                    ->required()->maxLength(120)
                    ->rule('regex:/^[a-z0-9\-]+$/')
                    ->unique(ignoreRecord: true)
                    // A page must never sit on top of a real route.
                    ->rule('not_in:admin,admin-files,login,logout,register,help,trips,stays,host,'
                        .'checkout,documents,bookings,become-a-host,storage,api')
                    ->helperText(fn (?Page $record) => 'Address: '.url('/').'/'.($record->slug ?? 'your-slug')),
                Textarea::make('excerpt')
                    ->label('One-line summary')
                    ->maxLength(300)->rows(2)->columnSpanFull(),
            ]),

            Section::make('Content')
                ->description('These codes always show the current setting: '.collect(Page::CODES)->map(fn ($what, $code) => "{$code} = {$what}")->implode('; ').'.')
                ->schema([
                RichEditor::make('body')
                    ->label('')
                    ->required()
                    ->toolbarButtons(['bold', 'italic', 'link', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote', 'undo', 'redo'])
                    ->columnSpanFull(),
            ]),

            Section::make('Where it appears')->columns(3)->schema([
                Select::make('footer_group')
                    ->label('Footer column')
                    ->options([
                        'support' => 'Support',
                        'hosting' => 'Hosting',
                        'company' => 'UrbanBNB',
                        'legal' => 'Legal (bottom row)',
                        'none' => 'Do not list in the footer',
                    ])
                    ->default('support')->required(),
                TextInput::make('position')->label('Order in that column')
                    ->numeric()->default(50)->required()->minValue(0)->maxValue(999),
                Toggle::make('is_published')->label('Published')->default(true)
                    ->helperText('Unpublished pages are visible to admins only.'),
                Toggle::make('needs_legal_review')
                    ->label('Show "not reviewed by a lawyer" warning')
                    ->helperText('Keep this on for Privacy and Terms until a lawyer has approved the wording.')
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('footer_group')
            ->columns([
                TextColumn::make('title')->searchable()->weight('bold')
                    ->description(fn (Page $record) => '/'.$record->slug),
                TextColumn::make('footer_group')->label('Footer column')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'support' => 'Support', 'hosting' => 'Hosting',
                        'company' => 'UrbanBNB', 'legal' => 'Legal', default => 'Hidden',
                    }),
                TextColumn::make('position')->label('Order')->alignCenter(),
                IconColumn::make('is_published')->label('Live')->boolean(),
                IconColumn::make('needs_legal_review')->label('Needs lawyer')->boolean()
                    ->trueColor('danger')->falseColor('gray'),
                TextColumn::make('editor.name')->label('Last edited by')->placeholder('—')->toggleable(),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->actions([
                Action::make('view')->label('Open')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Page $record) => route('page', $record))->openUrlInNewTab(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPages::route('/'),
            'create' => Pages\CreatePage::route('/create'),
            'edit' => Pages\EditPage::route('/{record}/edit'),
        ];
    }
}
