<?php

namespace App\Services;

use App\Models\BookingRequestDate;
use App\Models\Diaryentry;
use Illuminate\Support\Facades\DB;

class AvailabilityService
{
    /**
     * @param  array<int, string>  $dates  Y-m-d
     * @return array<int, string>  the dates that are already taken
     */
    public function clashes(int $venueId, array $dates, string $start, string $end, bool $includePending = true): array
    {
        $taken = Diaryentry::query()
            ->where('venue_id', $venueId)
            ->whereIn(DB::raw('date(diarydatetime)'), $dates)
            ->whereTime('diarydatetime', '<', $end)
            ->where('endtime', '>', $start)
            ->pluck('diarydatetime')
            ->map(fn ($value) => substr((string) $value, 0, 10));

        if ($includePending) {
            $pending = BookingRequestDate::query()
                ->where('status', 'pending')
                ->whereIn('date', $dates)
                ->whereHas('bookingRequest', fn ($query) => $query
                    ->where('venue_id', $venueId)
                    ->where('start_time', '<', $end)
                    ->where('end_time', '>', $start))
                ->get()
                ->map(fn (BookingRequestDate $row) => $row->date->toDateString());

            $taken = $taken->merge($pending);
        }

        return $taken->unique()->sort()->values()->all();
    }
}