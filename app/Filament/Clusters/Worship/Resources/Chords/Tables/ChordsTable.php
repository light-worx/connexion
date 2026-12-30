<?php

namespace App\Filament\Clusters\Worship\Resources\Chords\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ChordsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('chord')
                    ->searchable(),
                TextColumn::make('s1')->label('E')
                    ->searchable(),
                TextColumn::make('s2')->label('B')
                    ->searchable(),
                TextColumn::make('s3')->label('G')
                    ->searchable(),
                TextColumn::make('s4')->label('D')
                    ->searchable(),
                TextColumn::make('s5')->label('A')
                    ->searchable(),
                TextColumn::make('s6')->label('E')
                    ->searchable(),
                TextColumn::make('fret')
                    ->searchable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
