<?php

namespace App\Filament\Clusters\Admin\Resources\Projects\Pages;

use Filament\Resources\Pages\CreateRecord;
use App\Filament\Clusters\Admin\Resources\Projects\ProjectResource;

class CreateProject extends CreateRecord
{
    protected static string $resource = ProjectResource::class;

    protected function afterCreate(): void
    {
        $this->record->syncLeadsToGroup();
    }
}
