<?php

namespace App\Filament\Clusters\Worship\Resources\Services\Schemas;

use App\Models\SongVersion;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;

class SongVersionSelect
{
    public static function make(): Select
    {
        return Select::make('song_version_id')
            ->label('Version')
            ->placeholder('Standard')
            ->options(fn (Get $get) => SongVersion::where('song_id', $get('content_id'))
                ->orderBy('name')->pluck('name', 'id'))
            ->visible(fn (Get $get) => $get('content_type') === 'song'
                && SongVersion::where('song_id', $get('content_id'))->exists());
    }
}