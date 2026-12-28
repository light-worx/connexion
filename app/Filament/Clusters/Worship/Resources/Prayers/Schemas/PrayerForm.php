<?php

namespace App\Filament\Clusters\Worship\Resources\Prayers\Schemas;

use App\Presentation\SlideBuilder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class PrayerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->required(),
                TextInput::make('copyright'),
                Select::make('tags')
                    ->relationship('tags', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('type', 'liturgy'))
                    ->multiple()
                    ->preload()
                    ->createOptionForm([
                        Grid::make()
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug($state)))
                                    ->required(),
                                TextInput::make('type')
                                    ->default('liturgy')
                                    ->readonly()
                                    ->required(),
                                TextInput::make('slug')
                                    ->required(),
                            ]),
                    ]),
                Grid::make(['default' => 1, 'xl' => 2])
                    ->columnSpanFull()
                    ->schema([
                        RichEditor::make('words')
                            ->required()
                            ->live(debounce: 600),
                        View::make('filament.prayers.slide-preview')
                            ->viewData(function (Get $get): array {
                                $words = $get('words');

                                return [
                                    'preview' => app(SlideBuilder::class)->previewPrayer(
                                        $get('title'),
                                        filled($words) ? RichContentRenderer::make($words)->toHtml() : '',
                                    ),
                                    'withChords' => false,
                                ];
                            }),
                    ]),
            ]);
    }
}
