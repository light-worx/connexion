<?php

namespace App\Services;

use App\Models\BookingRequest;
use App\Models\BookingRequestDate;
use App\Models\Diaryentry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(private AvailabilityService $availability) {}

    public function dates(CarbonImmutable $first, string $frequency, CarbonImmutable $until): Collection
    {
        $first = $first->startOfDay();
        $until = $until->startOfDay()->min(CarbonImmutable::today()->addYear());
        $dates = collect();

        if ($frequency === 'once') {
            return $first->lte(CarbonImmutable::today()->addYear()) ? collect([$first]) : $dates;
        }

        if ($frequency === 'monthly') {
            $nth = intdiv($first->day - 1, 7) + 1;

            for ($month = $first->startOfMonth(); $month->lte($until); $month = $month->addMonth()) {
                $date = $month->nthOfMonth($nth, $first->dayOfWeek);

                if ($date && $date->lte($until)) {
                    $dates->push($date);
                }
            }

            return $dates;
        }

        $weeks = $frequency === 'fortnightly' ? 2 : 1;

        for ($date = $first; $date->lte($until); $date = $date->addWeeks($weeks)) {
            $dates->push($date);
        }

        return $dates;
    }

    /**
     * @param  array{venue_id: int, start_time: string, end_time: string, frequency: string, purpose: string, attendees?: ?int, requirements?: ?array<mixed>}  $data  times as H:i
     * @param  array<int, string>  $dates  Y-m-d
     */
    public function submit(Tenant $tenant, array $data, array $dates): BookingRequest
    {
        $today = CarbonImmutable::today();

        $this->ensure((bool) $tenant->active, 'This venue user is not active.');
        $this->ensure($data['start_time'] < $data['end_time'], 'The end time must be after the start time.');
        $this->ensure($dates !== [], 'Choose at least one date.');
        $this->ensure(
            min($dates) > $today->toDateString() && max($dates) <= $today->addYear()->toDateString(),
            'Dates must be after today and no more than a year ahead.'
        );

        return DB::transaction(function () use ($tenant, $data, $dates) {
            $this->lockVenue($data['venue_id']);

            $clashes = $this->availability->clashes($data['venue_id'], $dates, $data['start_time'], $data['end_time']);
            $this->ensure($clashes === [], 'Already booked: '.implode(', ', $clashes));

            $request = BookingRequest::create([...$data, 'tenant_id' => $tenant->id]);
            $request->dates()->createMany(array_map(fn (string $date) => ['date' => $date], array_unique($dates)));

            return $request;
        });
    }

    /** @param  array<int, int>  $skipDateIds  dates the office is leaving out */
    public function approve(BookingRequest $request, User $reviewer, array $skipDateIds = []): void
    {
        DB::transaction(function () use ($request, $reviewer, $skipDateIds) {
            $this->lockVenue($request->venue_id);
            $request->refresh();
            $this->ensure($request->status === 'pending', 'This request has already been dealt with.');

            [$skipped, $wanted] = $request->dates()->where('status', 'pending')->get()
                ->partition(fn (BookingRequestDate $row) => in_array($row->id, $skipDateIds));

            $clashes = $this->availability->clashes(
                $request->venue_id,
                $wanted->map(fn ($row) => $row->date->toDateString())->all(),
                $request->start_time,
                $request->end_time,
                includePending: false,
            );
            $this->ensure($clashes === [], 'Leave out these dates first: '.implode(', ', $clashes));

            foreach ($wanted as $row) {
                $entry = Diaryentry::create([
                    'diarisable_type' => 'tenant',
                    'diarisable_id' => $request->tenant_id,
                    'venue_id' => $request->venue_id,
                    'details' => $request->purpose,
                    'diarydatetime' => $row->date->toDateString().' '.$request->start_time,
                    'endtime' => $request->end_time,
                    'calendar' => 0,
                ]);
                $row->update(['status' => 'approved', 'diaryentry_id' => $entry->id]);
            }

            $skipped->each->update(['status' => 'declined']);
            $this->review($request, $reviewer, $wanted->isEmpty() ? 'declined' : 'approved');
        });
    }

    public function decline(BookingRequest $request, User $reviewer, string $reason): void
    {
        DB::transaction(function () use ($request, $reviewer, $reason) {
            $this->lockVenue($request->venue_id);
            $request->refresh();
            $this->ensure($request->status === 'pending', 'This request has already been dealt with.');

            $request->dates()->update(['status' => 'declined']);
            $this->review($request, $reviewer, 'declined', $reason);
        });
    }

    /** Cancels one date, removing it from the diary. */
    public function cancelDate(BookingRequestDate $row): void
    {
        DB::transaction(function () use ($row) {
            $row->diaryentry?->delete();
            $row->update(['status' => 'cancelled', 'diaryentry_id' => null]);

            $request = $row->bookingRequest;

            if (! $request->dates()->whereIn('status', ['pending', 'approved'])->exists()) {
                $request->update(['status' => 'cancelled']);
            }
        });
    }

    private function review(BookingRequest $request, User $reviewer, string $status, ?string $reason = null): void
    {
        $request->update([
            'status' => $status,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'decline_reason' => $reason,
        ]);
    }

    // One booking change per venue at a time
    private function lockVenue(int $venueId): void
    {
        Venue::whereKey($venueId)->lockForUpdate()->firstOrFail();
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['booking' => $message]);
        }
    }
}