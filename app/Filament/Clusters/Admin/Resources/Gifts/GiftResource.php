<?php

namespace App\Filament\Clusters\Admin\Resources\Gifts;

use App\Models\Gift;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use App\Filament\Clusters\Admin\AdminCluster;
use App\Filament\Clusters\Admin\Resources\Gifts\Pages\CreateGift;
use App\Filament\Clusters\Admin\Resources\Gifts\Pages\EditGift;
use App\Filament\Clusters\Admin\Resources\Gifts\Pages\ListGifts;
use App\Filament\Clusters\Admin\Resources\Gifts\Schemas\GiftForm;
use App\Filament\Clusters\Admin\Resources\Gifts\Tables\GiftsTable;

class GiftResource extends Resource
{
    protected static ?string $model = Gift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $cluster = AdminCluster::class;

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Gift';

    protected static ?string $pluralModelLabel = 'Giving';

    protected static ?string $navigationLabel = 'Giving';

    protected static ?string $recordTitleAttribute = 'individual_id';

    public static function canAccess(): bool
    {
        return setting('admin_module');
    }

    public static function form(Schema $schema): Schema
    {
        return GiftForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return GiftsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGifts::route('/'),
            'create' => CreateGift::route('/create'),
            'edit' => EditGift::route('/{record}/edit'),
        ];
    }
}
