<?php

namespace App\Filament\Clusters\Admin\Resources\Statistics\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class StatisticForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('statdate')
                    ->native(false)
                    ->displayFormat('Y-m-d')
                    ->format('Y-m-d')
                    ->required(),
                Select::make('servicetime')
                    ->required()
                    ->label('Service time')
                    ->options(fn () => array_combine(setting('general.services'),setting('general.services')))
                    ->placeholder(''),
                TextInput::make('attendance')
                    ->required()
                    ->numeric(),
                Toggle::make('included')->label('Include in average')
                    ->default(1)
                    ->required(),
            ]);
    }
}
