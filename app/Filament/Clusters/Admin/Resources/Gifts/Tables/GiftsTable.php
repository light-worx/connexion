<?php

namespace App\Filament\Clusters\Admin\Resources\Gifts\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GiftsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('pgnumber')->label('PG number')
                    ->numeric()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('paymentdate')->label('Payment date')
                    ->date()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('amount')
                    ->numeric()
                    ->sortable()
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
