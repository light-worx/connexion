<?php

namespace App\Filament\Clusters\Worship\Resources\Songs\Pages;

use Filament\Resources\Pages\CreateRecord;
use App\Filament\Clusters\Worship\Resources\Songs\SongResource;
use App\Filament\Clusters\Worship\Resources\Songs\Actions\ImportChordProAction;

class CreateSong extends CreateRecord
{
    protected static string $resource = SongResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportChordProAction::make(),
        ];
    }
}
