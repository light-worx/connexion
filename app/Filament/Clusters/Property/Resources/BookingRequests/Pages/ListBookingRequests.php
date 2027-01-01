<?php

namespace App\Filament\Clusters\Property\Resources\BookingRequests\Pages;

use App\Filament\Clusters\Property\Resources\BookingRequests\BookingRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListBookingRequests extends ListRecords
{
    protected static string $resource = BookingRequestResource::class;
}