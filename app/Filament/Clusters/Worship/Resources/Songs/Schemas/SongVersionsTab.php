<?php

namespace App\Filament\Clusters\Worship\Resources\Songs\Schemas;

use App\Presentation\SlideBuilder;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;

class SongVersionsTab
{
    public static function make(): Tab
    {
        return Tab::make('Versions')->schema([
            Repeater::make('versions')
                ->relationship()
                ->hiddenLabel()
                ->defaultItems(0)
                ->addActionLabel('Add a version')
                ->collapsible()
                ->itemLabel(fn (array $state) => $state['name'] ?? 'New version')
                ->schema([
                    TextInput::make('name')
                        ->placeholder('e.g. Evening band')
                        ->required()
                        ->maxLength(100),
                    TextInput::make('verseorder')
                        ->label('Verse order')
                        ->helperText('Leave blank to use the standard order.')
                        ->maxLength(191)
                        ->live(onBlur: true),
                    Grid::make(['default' => 1, 'xl' => 2])->schema([
                        Textarea::make('lyrics')
                            ->helperText('Leave blank to use the standard lyrics, including later corrections.')
                            ->rows(20)
                            ->live(onBlur: true)
                            ->extraInputAttributes(['style' => 'font-family: monospace'])
                            ->hintAction(Action::make('copyStandard')
                                ->label('Copy standard lyrics')
                                ->action(fn (Get $get, Set $set) => $set('lyrics', $get('../../lyrics')))),
                        View::make('filament.slide-preview')
                            ->viewData(fn (Get $get): array => [
                                'preview' => app(SlideBuilder::class)->previewSong(
                                    $get('../../title'),
                                    $get('lyrics') ?: $get('../../lyrics'),
                                    $get('verseorder') ?: $get('../../verseorder'),
                                ),
                                'withChords' => true,
                            ]),
                    ]),
                ]),
        ]);
    }
}