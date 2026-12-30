<?php

namespace App\Filament\Clusters\Worship\Resources\Songs\Actions;

use App\Support\ChordPro;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Livewire\Component;

class ImportChordProAction
{
    public static function make(): Action
    {
        return Action::make('importChordPro')
            ->label('Import from SongSelect')
            ->icon('heroicon-o-clipboard-document')
            ->modalDescription('Paste the whole ChordPro text. This replaces the current lyrics and verse order. Nothing is saved until you save the song.')
            ->modalSubmitActionLabel('Import')
            ->schema([
                Textarea::make('chordpro')
                    ->label('ChordPro text')
                    ->rows(18)
                    ->required(),
            ])
            ->action(function (array $data, Component $livewire) {
                $song = ChordPro::parse($data['chordpro']);

                if ($song['lyrics'] === '') {
                    Notification::make()->title('No lyrics found in that text')->danger()->send();

                    return;
                }

                // Song field => value. Change the keys to suit your columns.
                $fields = [
                    'title' => $song['meta']['title'] ?? null,
                    'author' => $song['meta']['artist'] ?? null,
                    'key' => $song['meta']['key'] ?? null,
                    'tempo' => $song['meta']['time'] ?? null, // our "tempo" is the time signature
                    'copyright' => trim(preg_replace('/\s*\|\s*/', ' ', $song['meta']['copyright'] ?? '')),
                    'firstline' => $song['firstline'],
                    'lyrics' => $song['lyrics'],
                    'verseorder' => $song['verseorder'],
                ];

                // $data on a create or edit page holds the state of the whole form
                $livewire->data = array_merge($livewire->data, array_filter($fields, filled(...)));

                Notification::make()->title('Song imported. Check it, then save.')->success()->send();
            });
    }
}