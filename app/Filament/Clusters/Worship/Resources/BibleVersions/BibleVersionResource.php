<?php

namespace App\Filament\Clusters\Worship\Resources\BibleVersions;

use App\Filament\Clusters\Worship\Resources\BibleVersions\Pages\ManageBibleVersions;
use App\Filament\Clusters\Worship\WorshipCluster;
use App\Models\BibleVersion;
use App\Presentation\Bible\BibleImporter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

class BibleVersionResource extends Resource
{
    protected static ?string $model = BibleVersion::class;

    protected static ?int $navigationSort = 6;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $cluster = WorshipCluster::class;

    protected static ?string $recordTitleAttribute = 'abbreviation';

    protected static ?string $modelLabel = 'Bible version';

    public static function canAccess(): bool
    {
        return (bool) setting('worship_module') && (bool) setting('presentation_module');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('abbreviation')
                ->required()
                ->maxLength(20)
                ->unique(ignoreRecord: true)
                ->helperText('Shown with the verses on screen, e.g. WEB, KJV.'),
            TextInput::make('name')
                ->required()
                ->maxLength(255),
            TextInput::make('language')
                ->maxLength(50),
            Select::make('rights_basis')
                ->label('Why can you use this text?')
                ->options([
                    'public_domain' => 'It is in the public domain',
                    'licensed'      => 'Our church holds a licence for it',
                    'permission'    => 'We have the publisher\'s permission',
                ])
                ->default('public_domain')
                ->required(),
            Textarea::make('copyright_notice')
                ->rows(3)
                ->helperText('Any copyright or licence wording that must accompany the text.'),
            Checkbox::make('rights_confirmed')
                ->label('I confirm this text is public domain, or that we have the right to store and project it.')
                ->accepted()
                ->required(),
            Toggle::make('is_default')
                ->label('Default version')
                ->helperText('Used for the Bible reading in the order of service.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('abbreviation')->searchable()->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('language'),
                TextColumn::make('rights_basis')->label('Rights')->badge(),
                TextColumn::make('verse_count')->label('Verses')->numeric(),
                IconColumn::make('is_default')->label('Default')->boolean(),
            ])
            ->defaultSort('abbreviation')
            ->recordActions([
                Action::make('import')
                    ->label('Import text')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->modalDescription('Zefania XML, OSIS XML, or CSV/tab-separated (book, chapter, verse, text). Any text already stored for this version is replaced.')
                    ->schema([
                        FileUpload::make('file')
                            ->disk('local')
                            ->directory('bible-imports')
                            ->maxSize(51200)
                            ->required(),
                    ])
                    ->action(function (BibleVersion $record, array $data) {
                        try {
                            $count = BibleImporter::import($record, Storage::disk('local')->path($data['file']));
                            Notification::make()->title("Imported {$count} verses into {$record->abbreviation}")->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Import failed')->body($e->getMessage())->danger()->persistent()->send();
                        } finally {
                            Storage::disk('local')->delete($data['file']);
                        }
                    }),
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
            'index' => ManageBibleVersions::route('/'),
        ];
    }
}