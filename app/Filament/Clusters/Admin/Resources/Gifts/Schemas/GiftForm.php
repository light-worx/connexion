<?php

namespace App\Filament\Clusters\Admin\Resources\Gifts\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class GiftForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('pgnumber')->label('PG number')
                    ->required()
                    ->numeric(),
                DatePicker::make('paymentdate')->label('Payment date')
                    ->required(),
                TextInput::make('amount')
                    ->required()
                    ->numeric(),
            ]);
    }
}
