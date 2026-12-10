<?php

namespace App\Filament\Clusters\Admin\Resources\Statistics\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StatisticsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('statdate')
                    ->date()
                    ->sortable(),
                TextColumn::make('servicetime')
                    ->searchable(),
                TextColumn::make('attendance')
                    ->numeric()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
            ]);
    }
}
