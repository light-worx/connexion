<?php

namespace App\Filament\Clusters\People\Resources\Individuals;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use App\Filament\Clusters\People\PeopleCluster;
use App\Filament\Clusters\People\Resources\Individuals\Pages\CreateIndividual;
use App\Filament\Clusters\People\Resources\Individuals\Pages\EditIndividual;
use App\Filament\Clusters\People\Resources\Individuals\Pages\ListIndividuals;
use App\Filament\Clusters\People\Resources\Individuals\Schemas\IndividualForm;
use App\Filament\Clusters\People\Resources\Individuals\Tables\IndividualsTable;
use App\Models\Individual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class IndividualResource extends Resource
{
    protected static ?string $model = Individual::class;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUser;

    protected static ?string $cluster = PeopleCluster::class;

    protected static ?string $recordTitleAttribute = 'fullname';

    public static function canAccess(): bool
    {
        return setting('people_module');
    }

    public static function form(Schema $schema): Schema
    {
        return IndividualForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return IndividualsTable::configure($table);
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
            'index' => ListIndividuals::route('/'),
            'create' => CreateIndividual::route('/create'),
            'edit' => EditIndividual::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['firstname', 'surname'];
    }
}
