<?php

namespace Tests\Feature;

use App\Mail\Course\CourseReminder;
use App\Models\Course;
use App\Models\CourseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\CreatesUsers;
use Tests\TestCase;

class CourseReminderTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    public function test_log_identifies_user_and_course_by_id_without_email(): void
    {
        $user = $this->createUser();
        $course = new Course();
        $course->forceFill([
            'title' => '繩結', 'description' => '簡介', 'speaker' => '講者', 'location' => '社辦', 'image' => 'x.png',
            'start_date' => now()->addDay(), 'end_date' => now()->addDay(),
        ])->save();
        (new CourseRecord())->forceFill(['course_id' => $course->id, 'user_id' => $user->id])->save();
        Mail::fake();
        $logs = [];
        Log::listen(function ($log) use (&$logs) {
            $logs[] = $log;
        });

        CourseReminder::sendEmail();

        Mail::assertSent(CourseReminder::class, fn ($mail) => $mail->hasTo($user->email));
        $this->assertCount(1, $logs);
        $this->assertStringNotContainsString($user->email, $logs[0]->message . json_encode($logs[0]->context));
        $this->assertSame(['user_id' => $user->id, 'course_id' => $course->id], $logs[0]->context);
    }
}
