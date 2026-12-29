<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Event;
use App\Models\Faq;
use App\Models\Judgement;
use App\Models\Post;
use App\Models\Record;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesUsers;
use Tests\TestCase;

/** 升級安全網：未登入訪客看得到的頁面，在有資料與沒資料時都要能開啟 */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createRecord(array $attributes = []): Record
    {
        $record = new Record();
        $record->forceFill($attributes + [
            'name' => '玉山主峰', 'description' => '排雲線', 'category' => 1, 'image' => 'uploads/x.png',
            'content' => '第一天到排雲山莊', 'start_date' => '2026-01-01', 'end_date' => '2026-01-02',
        ])->save();

        return $record;
    }

    private function createCourse(array $attributes = []): Course
    {
        $course = new Course();
        $course->forceFill($attributes + [
            'title' => '地圖判讀', 'description' => '認識等高線', 'image' => 'uploads/c.png', 'speaker' => '王講師',
            'location' => '工程二館', 'start_date' => '2026-03-20 19:00:00', 'end_date' => '2026-03-20 21:00:00',
        ])->save();

        return $course;
    }

    public static function publicUrls(): array
    {
        return [
            'home'                 => ['/', '首頁'],
            'course videos'        => ['/course', '社課'],
            'course registration'  => ['/course/register', '目前沒有社課可以報名'],
            'records'              => ['/record', '紀錄'],
            'faq'                  => ['/faq', 'FAQ'],
            'judgement'            => ['/judgement', '評分'],
            'judgement records'    => ['/judgement/record', '目前沒有隊伍難度評分紀錄'],
            'judgement rule'       => ['/judgement/rule', '評分'],
            'judgement point rule' => ['/judgement/pointRule', '評分'],
            'about us'             => ['/aboutus', '登山社'],
        ];
    }

    #[DataProvider('publicUrls')]
    public function test_public_page_opens_without_any_data(string $url, string $expected): void
    {
        $this->get($url)->assertOk()->assertSee($expected);
    }

    public function test_home_page_lists_active_posts_events_and_records(): void
    {
        $author = $this->createUser();
        foreach (['有效公告' => '2026-03-11 00:00:00', '過期公告' => '2026-03-09 00:00:00'] as $title => $expiredAt) {
            $post = new Post();
            $post->forceFill([
                'user_id' => $author->id, 'type' => 1, 'pin' => 0, 'title' => $title,
                'content' => '內容', 'expired_at' => $expiredAt,
            ])->save();
        }
        $event = new Event();
        $event->forceFill([
            'title' => 'WeeklyMeeting', 'category' => 3, 'start' => '2026-03-12 19:00:00', 'end' => '2026-03-12 21:00:00',
        ])->save();
        $this->createRecord();

        $this->get('/')
            ->assertOk()
            ->assertSee('有效公告')
            ->assertDontSee('過期公告')
            ->assertSee('WeeklyMeeting')
            ->assertSee('2026-03-12 19:00:00')
            ->assertSee('玉山主峰')
            ->assertSee('2026-01-01-2026-01-02');
    }

    /** 置頂優先，其次才是建立時間 */
    public function test_home_page_puts_pinned_posts_first(): void
    {
        $author = $this->createUser();
        foreach (['置頂公告' => [1, '2026-03-01'], '一般公告' => [0, '2026-03-09']] as $title => [$pin, $createdAt]) {
            $post = new Post();
            $post->forceFill([
                'user_id' => $author->id, 'type' => 0, 'pin' => $pin, 'title' => $title, 'content' => '內容',
                'expired_at' => '2026-04-01 00:00:00', 'created_at' => $createdAt,
            ])->save();
        }

        $this->get('/')->assertSeeInOrder(['置頂公告', '一般公告']);
    }

    public function test_record_pages_show_saved_content(): void
    {
        $record = $this->createRecord();

        $this->get('/record')->assertOk()->assertSee('玉山主峰')->assertSee('高山');
        $this->get(route('record.show', $record->id))
            ->assertOk()
            ->assertSee('玉山主峰')
            ->assertSee('2026-01-01-2026-01-02')
            ->assertSee('第一天到排雲山莊');
    }

    public function test_missing_record_returns_not_found(): void
    {
        $this->get(route('record.show', 999999))->assertNotFound();
    }

    /** 報名頁只列今天以後、還沒有影片的社課 */
    public function test_course_registration_lists_upcoming_courses_only(): void
    {
        $this->createCourse();
        $this->createCourse(['title' => '當日社課', 'start_date' => '2026-03-10 08:00:00', 'end_date' => '2026-03-11 09:00:00']);
        $this->createCourse(['title' => '過去社課', 'start_date' => '2026-03-09 19:00:00', 'end_date' => '2026-03-09 21:00:00']);
        $this->createCourse(['title' => '影片社課', 'videoURL' => 'https://example.com/v']);

        $this->get('/course/register')
            ->assertOk()
            ->assertSeeInOrder(['當日社課', '地圖判讀'])
            ->assertSee('2026.03.20 19:00 - 21:00')
            ->assertSee('2026.03.10 08:00 - 2026.03.11 09:00')
            ->assertDontSee('過去社課')
            ->assertDontSee('影片社課');
    }

    public function test_course_page_lists_courses_with_video(): void
    {
        $this->createCourse(['title' => '影片社課', 'videoURL' => 'https://example.com/v']);
        $this->createCourse(['title' => '未上架社課']);

        $this->get('/course')
            ->assertOk()
            ->assertSee('影片社課')
            ->assertSee('https://example.com/v')
            ->assertDontSee('未上架社課');
    }

    public function test_faq_page_shows_question_and_answer(): void
    {
        $faq = new Faq();
        $faq->forceFill(['question' => '新手可以參加嗎', 'answer' => '可以'])->save();

        $this->get('/faq')->assertOk()->assertSee('新手可以參加嗎')->assertSee('可以');
    }

    public function test_judgement_page_shows_saved_judgement(): void
    {
        $judgement = new Judgement();
        $judgement->forceFill([
            'name' => '奇萊南華', 'normal_day' => 2, 'abnormal_day' => 1, 'trip_tag' => 0, 'level' => 2, 'road' => 1,
            'terrain' => 1, 'plant' => 1, 'energy' => 1, 'water' => 0, 'score' => 61, 'result_level' => 'B-',
        ])->save();

        foreach (['/judgement', '/judgement/record'] as $url) {
            $this->get($url)->assertOk()->assertSee('奇萊南華')->assertSee('三a')->assertSee('61 分')->assertSee('B-');
        }
    }

    public function test_unknown_url_uses_fallback_page(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertViewIs('404');
    }
}
