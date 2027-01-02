<?php

namespace App\Models;

use App\Traits\Taggable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Song extends Model
{
    use Taggable;

    public $table = 'songs';
    protected $guarded = ['id'];

    public function setitem(): MorphMany
    {
        return $this->morphMany(Setitem::class,'setitemable');
    }

    public function getLastUsedAttribute(): ?string
    {
        $service = Service::query()
            ->whereDate('servicedate', '<', now())
            ->whereHas('setitems', function ($q) {
                $q->where('content_type', 'song')
                ->where('content_id', $this->id);
            })
            ->latest('servicedate')
            ->first();

        return $service
            ? Carbon::parse($service->servicedate)->diffForHumans()
            : null;
    }

    public function versions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SongVersion::class)->orderBy('name');
    }
}
