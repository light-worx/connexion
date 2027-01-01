<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingRequestDate extends Model
{
    public $table = 'booking_request_dates';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['date' => 'date'];

    public function bookingRequest(): BelongsTo
    {
        return $this->belongsTo(BookingRequest::class);
    }

    public function diaryentry(): BelongsTo
    {
        return $this->belongsTo(Diaryentry::class);
    }
}