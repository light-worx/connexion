<?php

namespace App\Filament\Clusters\Property\Resources\BookingRequests;

use App\Filament\Clusters\Property\PropertyCluster;
use App\Filament\Clusters\Property\Resources\BookingRequests\Pages\ListBookingRequests;
use App\Filament\Clusters\Property\Resources\BookingRequests\Tables\BookingRequestsTable;
use App\Models\BookingRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class BookingRequestResource extends Resource
{
    protected static ?string $model = BookingRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?string $cluster = PropertyCluster::class;

    public static function canAccess(): bool
    {
        return setting('property_module') && parent::canAccess();
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = BookingRequest::where('status', 'pending')->count();

        return $pending ? (string) $pending : null;
    }

    public static function table(Table $table): Table
    {
        return BookingRequestsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookingRequests::route('/'),
        ];
    }
}