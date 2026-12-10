<?php

namespace App\Filament\Clusters\Admin\Resources\Statistics;

use App\Models\Statistic;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use App\Filament\Clusters\Admin\AdminCluster;
use App\Filament\Clusters\Admin\Resources\Statistics\Pages\CreateStatistic;
use App\Filament\Clusters\Admin\Resources\Statistics\Pages\EditStatistic;
use App\Filament\Clusters\Admin\Resources\Statistics\Pages\ListStatistics;
use App\Filament\Clusters\Admin\Resources\Statistics\Schemas\StatisticForm;
use App\Filament\Clusters\Admin\Resources\Statistics\Tables\StatisticsTable;

class StatisticResource extends Resource
{
    protected static ?string $model = Statistic::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $cluster = AdminCluster::class;

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Statistic';

    protected static ?string $navigationLabel = 'Statistics';

    protected static ?string $recordTitleAttribute = 'individual_id';

    public static function canAccess(): bool
    {
        return setting('admin_module');
    }

    public static function form(Schema $schema): Schema
    {
        return StatisticForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StatisticsTable::configure($table);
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
            'index' => ListStatistics::route('/'),
            'create' => CreateStatistic::route('/create'),
            'edit' => EditStatistic::route('/{record}/edit'),
        ];
    }
}
