<?php

namespace App\Filament\Clusters\Worship\Resources\BibleVersions\Pages;

use App\Filament\Clusters\Worship\Resources\BibleVersions\BibleVersionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBibleVersions extends ManageRecords
{
    protected static string $resource = BibleVersionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
