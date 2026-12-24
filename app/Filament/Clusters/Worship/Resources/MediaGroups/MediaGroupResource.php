<?php

namespace App\Filament\Clusters\Worship\Resources\MediaGroups;

use App\Filament\Clusters\Worship\Resources\MediaGroups\Pages\ManageMediaGroups;
use App\Filament\Clusters\Worship\WorshipCluster;
use App\Filament\Clusters\Worship\Resources\MediaFiles\MediaFileResource;
use App\Models\MediaFile;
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
use Illuminate\Support\Facades\DB;
use UnitEnum;

class MediaGroupResource extends Resource
{
    protected static ?string $model = MediaGroup::class;

    protected static ?int $navigationSort = 7;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare2Stack;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $cluster = WorshipCluster::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'media group';

    protected static ?string $pluralModelLabel = 'Media groups (slideshows)';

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
                        ->createOptionForm(static::fileForm()),
                ]),
        ]);
    }

    /** Upload form for a new image or clip, used wherever a file can be added. */
    public static function fileForm(): array
    {
        return [
            TextInput::make('title')->required()->maxLength(255),
            FileUpload::make('file')
                ->disk('local')
                ->directory('presentation-media')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4', 'video/webm'])
                ->maxSize(MediaFileResource::MAX_UPLOAD_KB)
                ->helperText('Image, or a video clip (MP4 H.264 or WebM).')
                ->required(),
            Toggle::make('loop')
                ->label('Loop (video)')
                ->helperText('In a slideshow, repeat the clip for the seconds-per-image time instead of playing it once.'),
        ];
    }

    /**
     * A group picker for a service's "add item" dialog: choose a group, make a new
     * one, or edit the chosen one (title, timing, and which images and clips it holds),
     * all without leaving the service.
     */
    public static function picker(string $name = 'content_id'): Select
    {
        return Select::make($name)
            ->label('Media group')
            ->options(fn () => MediaGroup::orderBy('title')->pluck('title', 'id'))
            ->searchable()
            ->required()
            ->createOptionForm(static::inlineFields())
            ->createOptionModalHeading('New media group')
            ->createOptionUsing(fn (array $data) => static::saveInline(null, $data)->getKey())
            ->editOptionForm(static::inlineFields())
            ->editOptionModalHeading('Edit media group (changes apply to every service that uses it)')
            ->fillEditOptionActionFormUsing(fn ($state) => static::fillInline(MediaGroup::with('items')->find($state)))
            ->updateOptionUsing(fn (array $data, $state) => static::saveInline(MediaGroup::find($state), $data));
    }

    public static function inlineFields(): array
    {
        return [
            TextInput::make('title')->required()->maxLength(255)->helperText('e.g. "Pre-service notices".'),
            Toggle::make('slideshow')->label('Advance automatically (slideshow)')->default(true)->live(),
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
                ->label('Images and video clips, in order')
                ->addActionLabel('Add image or clip')
                ->defaultItems(0)
                ->reorderable()
                ->columnSpanFull()
                ->schema([
                    Select::make('media_file_id')
                        ->label('Image or clip')
                        ->options(fn () => MediaFile::orderBy('title')->get()
                            ->mapWithKeys(fn ($m) => [$m->id => $m->title . ($m->type === 'video' ? ' (video)' : '')]))
                        ->searchable()
                        ->required()
                        ->createOptionForm(static::fileForm())
                        ->createOptionUsing(fn (array $data) => MediaFile::create($data)->getKey()),
                ]),
        ];
    }

    public static function fillInline(?MediaGroup $group): array
    {
        if (! $group) {
            return [];
        }

        return [
            'title'            => $group->title,
            'slideshow'        => $group->slideshow,
            'interval_seconds' => $group->interval_seconds ?? 8,
            'loop'             => $group->loop,
            'items'            => $group->items->map(fn ($i) => ['media_file_id' => $i->media_file_id])->values()->all(),
        ];
    }

    public static function saveInline(?MediaGroup $group, array $data): MediaGroup
    {
        return DB::transaction(function () use ($group, $data) {
            $fields = ['title' => $data['title'], 'slideshow' => (bool) ($data['slideshow'] ?? false)];
            if ($fields['slideshow']) {
                $fields['interval_seconds'] = (int) ($data['interval_seconds'] ?? 8);
                $fields['loop'] = (bool) ($data['loop'] ?? false);
            }

            if ($group) {
                $group->update($fields);
            } else {
                $group = MediaGroup::create($fields);
            }

            $group->items()->delete();
            foreach (array_values($data['items'] ?? []) as $i => $row) {
                $group->items()->create(['media_file_id' => $row['media_file_id'], 'sort_order' => $i]);
            }

            return $group;
        });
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