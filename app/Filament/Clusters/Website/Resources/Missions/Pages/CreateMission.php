<?php

namespace App\Filament\Clusters\Website\Resources\Missions\Pages;

use Filament\Resources\Pages\CreateRecord;
use App\Filament\Clusters\Website\Resources\Missions\MissionResource;

class CreateMission extends CreateRecord
{
    protected static string $resource = MissionResource::class;
}
