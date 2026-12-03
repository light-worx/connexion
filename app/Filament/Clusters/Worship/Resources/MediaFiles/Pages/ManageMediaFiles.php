<?php

namespace App\Filament\Clusters\Worship\Resources\MediaFiles\Pages;

use App\Filament\Clusters\Worship\Resources\MediaFiles\MediaFileResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMediaFiles extends ManageRecords
{
    protected static string $resource = MediaFileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}