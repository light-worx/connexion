<?php

namespace App\Filament\Clusters\Admin\Resources\Employees\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class EmployeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('firstname')
                    ->label('First name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('surname')
                    ->required()
                    ->maxLength(255),
                TextInput::make('leave')
                    ->required()
                    ->numeric(),
                TextInput::make('carriedforward')
                    ->label('Carried forward')
                    ->numeric(),
            ]);
    }
}
