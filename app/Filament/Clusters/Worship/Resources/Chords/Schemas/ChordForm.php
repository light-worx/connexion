<?php

namespace App\Filament\Clusters\Worship\Resources\Chords\Schemas;

use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ChordForm
{
    // Low E to high E, the same order as a chord diagram
    private const STRINGS = ['s6' => 'E', 's5' => 'A', 's4' => 'D', 's3' => 'G', 's2' => 'B', 's1' => 'e'];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                Section::make('Chord')
                    ->columnSpan(['lg' => 2])
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextInput::make('chord')
                            ->label('Chord name')
                            ->placeholder('e.g. Am7, D/F#')
                            ->required()
                            ->maxLength(50)
                            ->autofocus(),

                        Select::make('fret')
                            ->label('Starting fret')
                            ->helperText('0 shows the nut')
                            ->options(range(0, 10))
                            ->default(0)
                            ->required()
                            ->live(),

                        TextInput::make('shape')
                            ->label('Quick entry')
                            ->placeholder('x32010')
                            ->helperText('Low E to high e. Use dashes for frets above 9: x-10-12-12-11-10')
                            ->columnSpanFull()
                            ->dehydrated(false)
                            ->live(onBlur: true)
                            ->afterStateHydrated(fn (Get $get, Set $set) => $set('shape', self::formatShape($get)))
                            ->afterStateUpdated(function (?string $state, Set $set) {
                                foreach (self::parseShape($state) ?? [] as $field => $value) {
                                    $set($field, $value);
                                }
                            })
                            ->rule(fn () => function (string $attribute, $value, Closure $fail) {
                                if (filled($value) && self::parseShape($value) === null) {
                                    $fail('Enter six values, each x or 0 to 11.');
                                }
                            }),

                        Grid::make(['default' => 3, 'sm' => 6])
                            ->columnSpanFull()
                            ->schema(self::stringSelects()),
                    ]),

                Section::make('Preview')
                    ->columnSpan(['lg' => 1])
                    ->schema([
                        View::make('filament.chords.diagram'),
                    ]),
            ]);
    }

    private static function stringSelects(): array
    {
        return collect(self::STRINGS)
            ->map(fn (string $label, string $field) => Select::make($field)
                ->label($label)
                ->options(['x' => 'x'] + range(0, 11))
                ->required()
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => $set('shape', self::formatShape($get))))
            ->values()
            ->all();
    }

    private static function parseShape(?string $shape): ?array
    {
        $shape = strtolower(trim($shape ?? ''));

        $parts = preg_match('/[\s,-]/', $shape)
            ? preg_split('/[\s,-]+/', $shape)
            : str_split($shape);

        $valid = ['x', ...array_map('strval', range(0, 11))];

        if (count($parts) !== 6 || array_diff($parts, $valid)) {
            return null;
        }

        return array_combine(array_keys(self::STRINGS), $parts);
    }

    private static function formatShape(Get $get): ?string
    {
        $values = array_map(fn (string $field) => (string) $get($field), array_keys(self::STRINGS));

        if (in_array('', $values, true)) {
            return null;
        }

        $separator = max(array_map('strlen', $values)) > 1 ? '-' : '';

        return implode($separator, $values);
    }
}