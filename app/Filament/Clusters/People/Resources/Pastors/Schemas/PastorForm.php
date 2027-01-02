<?php

namespace App\Filament\Clusters\People\Resources\Pastors\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PastorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('individual_id')
                    ->label('Carer')
                    ->relationship('individual', 'surname')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->fullname)
                    ->searchable(['firstname', 'surname'])
                    ->preload()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages(['unique' => 'This person is already a carer.']),
                Toggle::make('active')->default(true),
            ]);
    }
}
