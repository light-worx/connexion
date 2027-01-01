<?php

namespace Tests\Feature;

use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class BookingDatesTest extends TestCase
{
    public function test_weekly_dates_stop_one_year_from_today(): void
    {
        $this->travelTo('2027-01-01 09:00:00');

        $dates = app(BookingService::class)->dates(
            CarbonImmutable::parse('2027-01-05'), 'weekly', CarbonImmutable::parse('2030-01-01')
        );

        $this->assertSame('2027-12-28', $dates->last()->toDateString());
        $this->assertCount(52, $dates);
    }

    public function test_monthly_dates_keep_the_same_weekday_of_the_month(): void
    {
        $this->travelTo('2027-01-01 09:00:00');

        $dates = app(BookingService::class)->dates(
            CarbonImmutable::parse('2027-01-12'), 'monthly', CarbonImmutable::parse('2027-03-31')
        );

        $this->assertSame(
            ['2027-01-12', '2027-02-09', '2027-03-09'],
            $dates->map->toDateString()->all()
        );
    }
}