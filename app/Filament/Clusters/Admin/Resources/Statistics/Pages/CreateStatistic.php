<?php

namespace App\Filament\Clusters\Admin\Resources\Statistics\Pages;

use Filament\Resources\Pages\CreateRecord;
use App\Filament\Clusters\Admin\Resources\Statistics\StatisticResource;

class CreateStatistic extends CreateRecord
{
    protected static string $resource = StatisticResource::class;
}
