<?php

namespace Tests\Feature;

use App\Models\Course;
use Carbon\CarbonInterface;
use Tests\TestCase;

class CourseDatesTest extends TestCase
{
    /** Laravel 10 起會默默忽略 $dates，欄位變回字串 */
    public function test_course_period_is_cast_to_dates(): void
    {
        $course = (new Course())->setRawAttributes([
            'start_date' => '2026-03-11 19:00:00',
            'end_date'   => '2026-03-11 21:00:00',
        ]);

        $this->assertInstanceOf(CarbonInterface::class, $course->start_date);
        $this->assertInstanceOf(CarbonInterface::class, $course->end_date);
        $this->assertSame('19:00', $course->start_date->format('H:i'));
    }
}
