<?php

namespace App\Filament\Clusters\Worship\Resources\MediaGroups;

use App\Filament\Clusters\Worship\Resources\MediaGroups\Pages\ManageMediaGroups;
use App\Filament\Clusters\Worship\WorshipCluster;
use App\Models\MediaGroup;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class MediaGroupResource extends Resource
{
    protected static ?string $model = MediaGroup::class;

    protected static ?int $navigationSort = 7;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare2Stack;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $cluster = WorshipCluster::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'image group';

    protected static ?string $pluralModelLabel = 'Image groups (slideshows)';

    public static function canAccess(): bool
    {
        return (bool) setting('worship_module') && (bool) setting('presentation_module');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')
                ->required()
                ->maxLength(255)
                ->helperText('e.g. "Pre-service notices".'),
            Toggle::make('slideshow')
                ->label('Advance automatically (slideshow)')
                ->default(true)
                ->live(),
            TextInput::make('interval_seconds')
                ->label('Seconds per image')
                ->helperText('Video clips play to the end instead, unless the clip is set to loop.')
                ->numeric()->minValue(1)->maxValue(600)->default(8)
                ->visible(fn (Get $get) => (bool) $get('slideshow')),
            Toggle::make('loop')
                ->label('Start again after the last image or clip')
                ->default(true)
                ->visible(fn (Get $get) => (bool) $get('slideshow')),
            Repeater::make('items')
                ->relationship()
                ->orderColumn('sort_order')
                ->label('Images and video clips, in order')
                ->addActionLabel('Add image or clip')
                ->defaultItems(0)
                ->columnSpanFull()
                ->schema([
                    Select::make('media_file_id')
                        ->label('Image or clip')
                        ->relationship('file', 'title')
                        ->getOptionLabelFromRecordUsing(fn ($record) => $record->title . ($record->type === 'video' ? ' (video)' : ''))
                        ->searchable()
                        ->preload()
                        ->required()
                        ->createOptionForm([
                            TextInput::make('title')->required()->maxLength(255),
                            FileUpload::make('file')
                                ->disk('local')
                                ->directory('presentation-media')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4', 'video/webm'])
                                ->maxSize(512000)
                                ->helperText('Image, or a video clip (MP4 H.264 or WebM). A clip starts by itself when its turn comes.')
                                ->required(),
                            Toggle::make('loop')
                                ->label('Loop (video)')
                                ->helperText('Repeat the clip for the seconds-per-image time instead of playing it once.'),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('items_count')->counts('items')->label('Items'),
                IconColumn::make('slideshow')->boolean(),
                TextColumn::make('interval_seconds')->label('Seconds')->placeholder('–'),
            ])
            ->defaultSort('title')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMediaGroups::route('/'),
        ];
    }
}