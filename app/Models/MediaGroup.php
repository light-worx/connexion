<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MediaGroup extends Model
{
    public $table = 'media_groups';
    protected $guarded = ['id'];
    protected $casts = ['slideshow' => 'boolean', 'loop' => 'boolean', 'interval_seconds' => 'integer'];

    public function items(): HasMany
    {
        return $this->hasMany(MediaGroupItem::class)->orderBy('sort_order');
    }
}