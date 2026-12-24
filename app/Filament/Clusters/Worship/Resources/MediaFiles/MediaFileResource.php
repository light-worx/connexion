<?php

namespace App\Filament\Clusters\Worship\Resources\MediaFiles;

use App\Filament\Clusters\Worship\Resources\MediaFiles\Pages\ManageMediaFiles;
use App\Filament\Clusters\Worship\WorshipCluster;
use App\Models\MediaFile;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use UnitEnum;

class MediaFileResource extends Resource
{
    /** Biggest file the form accepts, in KB (2 GB). The server must allow it too: see config/livewire.php and php.ini. */
    public const MAX_UPLOAD_KB = 2097152;

    protected static ?string $model = MediaFile::class;

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $cluster = WorshipCluster::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'media file';

    protected static ?string $pluralModelLabel = 'Media (images and video)';

    public static function canAccess(): bool
    {
        return (bool) setting('worship_module') && (bool) setting('presentation_module');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')
                ->required()
                ->maxLength(255),
            FileUpload::make('file')
                ->disk('local')
                ->directory('presentation-media')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4', 'video/webm'])
                ->maxSize(static::MAX_UPLOAD_KB)
                ->helperText('Images: JPG, PNG, WebP, GIF. Video: MP4 (H.264) or WebM. Keep files as small as you can.')
                ->required(),
            Toggle::make('loop')
                ->label('Loop (videos)')
                ->helperText('Repeat the video until you move on.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('size')
                    ->formatStateUsing(fn ($state) => Number::fileSize((int) $state)),
                IconColumn::make('loop')->boolean(),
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
            'index' => ManageMediaFiles::route('/'),
        ];
    }
}