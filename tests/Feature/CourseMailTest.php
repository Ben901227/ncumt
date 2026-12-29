<?php

namespace Tests\Feature;

use App\Mail\Course\CourseRegister;
use App\Mail\Course\CourseReminder;
use App\Models\Course;
use App\Models\CourseRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\CreatesUsers;
use Tests\TestCase;

/** 升級安全網：社課報名與寄信。Laravel 9 會把 SwiftMailer 換成 Symfony Mailer */
class CourseMailTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-10 19:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createCourse(array $attributes = []): Course
    {
        $course = new Course();
        $course->forceFill($attributes + [
            'title' => '地圖判讀', 'description' => '認識等高線', 'image' => 'uploads/c.png', 'speaker' => '王講師',
            'location' => '工程二館', 'start_date' => '2026-03-11 19:00:00', 'end_date' => '2026-03-11 21:00:00',
        ])->save();

        return $course;
    }

    private function register(User $user, Course $course): CourseRecord
    {
        $record = new CourseRecord();
        $record->forceFill(['user_id' => $user->id, 'course_id' => $course->id])->save();

        return $record;
    }

    public function test_member_registers_and_confirmation_mail_is_queued(): void
    {
        Mail::fake();
        $course = $this->createCourse();
        $member = $this->createUser();

        $this->actingAs($member)
            ->from(route('course.showRegister'))
            ->post(route('course.register', $course->id))
            ->assertRedirect(route('course.showRegister'))
            ->assertSessionHas('status', '測試「地圖判讀」社課報名完成');

        $record = CourseRecord::sole();
        $this->assertEquals([$member->id, $course->id], [$record->user_id, $record->course_id]);
        Mail::assertQueued(CourseRegister::class, 1);
        Mail::assertQueued(CourseRegister::class, fn ($mail) => $mail->hasTo($member->email));

        $this->get(route('course.showRegister'))->assertSee('已報名完成')->assertDontSee('一鍵報名');
    }

    public function test_guest_is_sent_to_login_when_registering(): void
    {
        Mail::fake();
        $course = $this->createCourse();

        $this->post(route('course.register', $course->id))->assertRedirect(route('portal.index'));

        $this->assertSame(0, CourseRecord::count());
        Mail::assertNothingQueued();
    }

    public function test_registering_twice_keeps_one_record_and_sends_one_mail(): void
    {
        Mail::fake();
        $course = $this->createCourse();
        $this->actingAs($this->createUser())->from(route('course.showRegister'));

        $this->post(route('course.register', $course->id));
        $this->post(route('course.register', $course->id))
            ->assertRedirect(route('course.showRegister'))
            ->assertSessionHas('status', '你已經報名過「地圖判讀」，不需要重複報名');

        $this->assertSame(1, CourseRecord::count());
        Mail::assertQueued(CourseRegister::class, 1);
    }

    /** 不用 Mail::fake()，讓信件真的經過佇列序列化與 mailer（phpunit.xml 使用 array transport） */
    public function test_confirmation_mail_passes_through_queue_and_mailer(): void
    {
        $subjects = [];
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$subjects) {
            $subjects[] = $event->message->getSubject();
        });

        $this->actingAs($this->createUser())
            ->post(route('course.register', $this->createCourse()->id))
            ->assertRedirect();

        $this->assertSame(['「地圖判讀」報名完成'], $subjects);
    }

    public function test_confirmation_mail_content(): void
    {
        $mail = new CourseRegister($this->register($this->createUser(), $this->createCourse()));

        $html = $mail->render();
        foreach (['測試，社課報名完成', '地圖判讀', '王講師', '2026.03.11 19:00 - 21:00', '工程二館'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertSame('「地圖判讀」報名完成', $mail->subject);
        $this->assertTrue($mail->hasFrom('ncumt40@gmail.com'));
    }

    public function test_reminder_is_sent_to_everyone_registered_for_tomorrows_courses(): void
    {
        Mail::fake();
        [$first, $second, $other] = [$this->createUser(), $this->createUser(), $this->createUser()];
        $lateNight = $this->createCourse(['title' => '夜間社課', 'start_date' => '2026-03-11 23:59:00', 'end_date' => '2026-03-12 01:00:00']);
        $tomorrow = $this->createCourse();
        $this->register($first, $tomorrow);
        $this->register($second, $tomorrow);
        $this->register($first, $lateNight);

        // 今天、後天的社課不提醒
        $this->register($other, $this->createCourse(['start_date' => '2026-03-10 23:59:59']));
        $this->register($other, $this->createCourse(['start_date' => '2026-03-12 00:00:00']));

        CourseReminder::sendEmail();

        Mail::assertSent(CourseReminder::class, 3);
        Mail::assertSent(CourseReminder::class, fn ($mail) => $mail->hasTo($second->email));
        $this->assertCount(2, Mail::sent(CourseReminder::class, fn ($mail) => $mail->hasTo($first->email)));
        Mail::assertNotSent(CourseReminder::class, fn ($mail) => $mail->hasTo($other->email));
    }

    public function test_no_reminder_without_registrations_or_courses(): void
    {
        Mail::fake();

        CourseReminder::sendEmail();
        $this->createCourse();
        CourseReminder::sendEmail();

        Mail::assertNothingSent();
    }

    public function test_reminder_mail_content(): void
    {
        $mail = new CourseReminder($this->createCourse(['end_date' => '2026-03-12 10:00:00']), $this->createUser());

        $html = $mail->render();
        foreach (['測試，您好', '地圖判讀', '王講師', '2026.03.11 19:00 - 2026.03.12 10:00', '工程二館'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertSame('「地圖判讀」報名提醒', $mail->subject);
        $this->assertTrue($mail->hasFrom('ncumt40@gmail.com'));
    }

    /** 排程在 app/Console/Kernel.php，升級 Kernel 或排程寫法時不能漏掉 */
    public function test_reminder_and_queue_worker_are_scheduled(): void
    {
        $this->artisan('schedule:list')->assertExitCode(0);

        $events = collect($this->app->make(\Illuminate\Console\Scheduling\Schedule::class)->events());
        $this->assertTrue($events->contains(fn ($event) => $event->expression === '0 19 * * *'));
        $this->assertTrue($events->contains(fn ($event) => $event->expression === '* * * * *'
            && str_contains((string) $event->command, 'queue:work')));
    }
}
