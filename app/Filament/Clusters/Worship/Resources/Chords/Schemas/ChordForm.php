<?php

namespace App\Filament\Clusters\Worship\Resources\Chords\Schemas;

use App\Models\Chord;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;
use Joaopaulolndev\FilamentPdfViewer\Forms\Components\PdfViewerField;

class ChordForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make([
                    TextInput::make('chord')
                        ->required()
                        ->maxLength(50),
                    Select::make('fret')
                        ->required()
                        ->default(0)
                        ->options([0,1,2,3,4,5,6,7,8,9,10]),
                    PdfViewerField::make('preview')
                        ->hiddenOn('create')
                        ->label('')
                        ->minHeight('30svh')
                        ->fileUrl(fn (Chord $record) => url('/') . '/admin/reports/chord/' . $record->id),
                ]),
                Group::make([
                    Select::make('s1')->label('E string (treble)')
                        ->required()
                        ->options([0,1,2,3,4,5,6,7,8,9,10,11,'x'=>'x']),
                    Select::make('s2')->label('B string')
                        ->required()
                        ->options([0,1,2,3,4,5,6,7,8,9,10,11,'x'=>'x']),
                    Select::make('s3')->label('G string')
                        ->required()
                        ->options([0,1,2,3,4,5,6,7,8,9,10,11,'x'=>'x']),
                    Select::make('s4')->label('D string')
                        ->required()
                        ->options([0,1,2,3,4,5,6,7,8,9,10,11,'x'=>'x']),
                    Select::make('s5')->label('A string')
                        ->required()
                        ->options([0,1,2,3,4,5,6,7,8,9,10,11,'x'=>'x']),
                    Select::make('s6')->label('E string (bass)')
                        ->required()
                        ->options([0,1,2,3,4,5,6,7,8,9,10,11,'x'=>'x']),
                ])
            ]);
    }
}
