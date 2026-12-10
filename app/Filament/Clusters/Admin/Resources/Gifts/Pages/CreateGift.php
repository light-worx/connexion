<?php

namespace App\Filament\Clusters\Admin\Resources\Gifts\Pages;

use Filament\Resources\Pages\CreateRecord;
use App\Filament\Clusters\Admin\Resources\Gifts\GiftResource;

class CreateGift extends CreateRecord
{
    protected static string $resource = GiftResource::class;
}
