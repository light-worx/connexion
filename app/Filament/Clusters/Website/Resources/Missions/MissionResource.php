<?php

namespace App\Filament\Clusters\Website\Resources\Missions;

use App\Models\Mission;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use App\Filament\Clusters\Website\Resources\Missions\Pages\CreateMission;
use App\Filament\Clusters\Website\Resources\Missions\Pages\EditMission;
use App\Filament\Clusters\Website\Resources\Missions\Pages\ListMissions;
use App\Filament\Clusters\Website\Resources\Missions\Schemas\MissionForm;
use App\Filament\Clusters\Website\Resources\Missions\Tables\MissionsTable;
use App\Filament\Clusters\Website\WebsiteCluster;

class MissionResource extends Resource
{
    protected static ?string $model = Mission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $cluster = WebsiteCluster::class;

    protected static ?string $recordTitleAttribute = 'project';

    public static function canAccess(): bool
    {
        return setting('website_module');
    }

    public static function form(Schema $schema): Schema
    {
        return MissionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MissionsTable::configure($table);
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
            'index' => ListMissions::route('/'),
            'create' => CreateMission::route('/create'),
            'edit' => EditMission::route('/{record}/edit'),
        ];
    }
}
