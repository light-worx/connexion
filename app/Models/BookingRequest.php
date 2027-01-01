<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingRequest extends Model
{
    public $table = 'booking_requests';
    protected $guarded = ['id'];
    protected $casts = ['requirements' => 'array', 'reviewed_at' => 'datetime'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function dates(): HasMany
    {
        return $this->hasMany(BookingRequestDate::class)->orderBy('date');
    }
}