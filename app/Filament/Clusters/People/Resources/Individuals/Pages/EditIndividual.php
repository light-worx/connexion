<?php

namespace App\Filament\Clusters\People\Resources\Individuals\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use App\Filament\Clusters\People\Resources\Individuals\IndividualResource;
use Filament\Actions\RestoreAction;

class EditIndividual extends EditRecord
{
    protected static string $resource = IndividualResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RestoreAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! auth()->user()->can('Manage:Giving')) {
            unset($data['giving']);
        }
        unset($data['uid'], $data['app']);
        return $data;
    }
}
