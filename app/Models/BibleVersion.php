<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BibleVersion extends Model
{
    public $table = 'bible_versions';
    protected $guarded = ['id'];
    protected $casts = [
        'rights_confirmed'    => 'boolean',
        'rights_confirmed_at' => 'datetime',
        'is_default'          => 'boolean',
    ];

    protected static function booted(): void
    {
        // Record who confirmed the rights, and when.
        static::saving(function (BibleVersion $v) {
            if ($v->rights_confirmed && ! $v->rights_confirmed_at) {
                $v->rights_confirmed_at = now();
                $v->rights_confirmed_by = auth()->id();
            }
        });

        // Only one default version.
        static::saved(function (BibleVersion $v) {
            if ($v->is_default) {
                static::where('id', '!=', $v->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }
}