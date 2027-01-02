<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SongVersion extends Model
{
    public $table = 'song_versions';
    protected $guarded = ['id'];

    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }

    /** An unsaved copy of the song with this version's differences applied. */
    public function applyTo(Song $song): Song
    {
        $copy = clone $song;
        $copy->lyrics = $this->lyrics ?: $song->lyrics;
        $copy->verseorder = $this->verseorder ?: $song->verseorder;

        return $copy;
    }
}