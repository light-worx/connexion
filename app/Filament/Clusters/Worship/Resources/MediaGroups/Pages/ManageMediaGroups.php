<?php

namespace App\Filament\Clusters\Worship\Resources\MediaGroups\Pages;

use App\Filament\Clusters\Worship\Resources\MediaGroups\MediaGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMediaGroups extends ManageRecords
{
    protected static string $resource = MediaGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}