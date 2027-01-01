<?php

namespace App\Livewire;

use App\Models\BookingRequestDate;
use App\Models\Diaryentry;
use App\Models\Tenant;
use App\Models\Venue;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Livewire\Component;

class VenueBooking extends Component
{
    public int $step = 1;
    public $venue_id = '';
    public $date = '';
    public $start_time = '';
    public $end_time = '';
    public $frequency = 'once';
    public $until = '';
    public $purpose = '';
    public $attendees = null;
    public array $needs = [];
    public $notes = '';
    public bool $acceptTerms = false;

    private function tenant(): Tenant
    {
        abort_unless(setting('property_module'), 404);

        return Tenant::where('active', true)->findOrFail(session('booking_tenant_id'));
    }

    private function stepRules(int $step): array
    {
        $limit = today()->addYear()->toDateString();

        return $step === 1 ? [
            'venue_id' => ['required', Rule::exists('venues', 'id')->where('resource', 1)],
            'date' => ['required', 'date_format:Y-m-d', 'after:today', "before_or_equal:{$limit}"],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'frequency' => ['required', Rule::in(['once', 'weekly', 'fortnightly', 'monthly'])],
            'until' => ['exclude_if:frequency,once', 'required', 'date_format:Y-m-d', 'after_or_equal:date', "before_or_equal:{$limit}"],
        ] : [
            'purpose' => ['required', 'string', 'max:191'],
            'attendees' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'needs' => ['array'],
            'needs.*' => [Rule::in(config('booking.needs'))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function next(): void
    {
        $this->validate($this->stepRules($this->step));
        $this->step++;
    }

    public function back(): void
    {
        $this->step--;
    }

    /** @return array{free: array<int, string>, taken: array<int, string>} */
    private function dates(): array
    {
        $all = app(BookingService::class)->dates(
            CarbonImmutable::parse($this->date),
            $this->frequency,
            CarbonImmutable::parse($this->frequency === 'once' ? $this->date : $this->until),
        )->map->toDateString()->all();

        $taken = app(AvailabilityService::class)->clashes((int) $this->venue_id, $all, $this->start_time, $this->end_time);

        return ['free' => array_values(array_diff($all, $taken)), 'taken' => $taken];
    }

    /** Times only, so nobody sees who else has booked. */
    private function busy(): array
    {
        if (! $this->venue_id || ! strtotime((string) $this->date)) {
            return [];
        }

        $confirmed = Diaryentry::where('venue_id', $this->venue_id)->whereDate('diarydatetime', $this->date)->get()
            ->map(fn ($entry) => substr($entry->diarydatetime, 11, 5).' - '.substr($entry->endtime, 0, 5));

        $pending = BookingRequestDate::where('status', 'pending')->whereDate('date', $this->date)
            ->whereHas('bookingRequest', fn ($query) => $query->where('venue_id', $this->venue_id))
            ->with('bookingRequest')->get()
            ->map(fn ($row) => substr($row->bookingRequest->start_time, 0, 5).' - '.substr($row->bookingRequest->end_time, 0, 5));

        return $confirmed->toBase()->merge($pending)->unique()->sort()->values()->all();
    }

    public function submit(): void
    {
        $tenant = $this->tenant();
        $this->validate($this->stepRules(1) + $this->stepRules(2));

        $needsTerms = $tenant->terms_version !== config('booking.terms_version');

        if ($needsTerms) {
            $this->validate(['acceptTerms' => ['accepted']]);
        }

        app(BookingService::class)->submit($tenant, [
            'venue_id' => (int) $this->venue_id,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'frequency' => $this->frequency,
            'purpose' => $this->purpose,
            'attendees' => $this->attendees ?: null,
            'requirements' => ['needs' => $this->needs, 'notes' => $this->notes],
        ], $this->dates()['free']);

        if ($needsTerms) {
            $tenant->update(['terms_version' => config('booking.terms_version'), 'terms_accepted_at' => now()]);
        }

        if ($office = setting('email.church_email')) {
            defer(fn () => Mail::raw(
                "{$tenant->tenant} has sent a booking request. Please review it in the Property section.",
                fn ($message) => $message->to($office)->subject('New booking request'),
            ));
        }

        $this->step = 4;
    }

    public function render()
    {
        $tenant = $this->tenant();

        return view('livewire.venue-booking', [
            'tenant' => $tenant,
            'venues' => Venue::where('resource', 1)->orderBy('venue')->pluck('venue', 'id'),
            'busy' => $this->step === 1 ? $this->busy() : [],
            'review' => $this->step === 3 ? $this->dates() : null,
            'needsTerms' => $tenant->terms_version !== config('booking.terms_version'),
        ]);
    }
}