<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Course;
use App\Models\Event;
use App\Models\Faq;
use App\Models\Post;
use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\CreatesUsers;
use Tests\TestCase;

/**
 * 升級安全網：幹部新增、編輯內容時欄位要正確寫入，編輯頁要帶出原值。
 * 圖片驗證見 ImageUploadTest；內文一律用純文字，避免綁死 HTML 過濾規則。
 */
class OfficerContentTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private string $publicPath;
    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        // 上傳會寫進 public/，測試改用暫存目錄
        $this->publicPath = sys_get_temp_dir() . '/' . uniqid('ncumt-public-');
        File::makeDirectory($this->publicPath);
        // Laravel 10 起 public_path() 不再讀容器的 path.public，要改用 usePublicPath()
        method_exists($this->app, 'usePublicPath')
            ? $this->app->usePublicPath($this->publicPath)
            : $this->app->instance('path.public', $this->publicPath);

        $this->officer = $this->createUser(Role::DESIGN);
        $this->actingAs($this->officer);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicPath);

        parent::tearDown();
    }

    private function image(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, base64_decode(self::PNG));

        return new UploadedFile($path, 'photo.png', null, null, true);
    }

    public static function createPages(): array
    {
        return [
            'post' => ['post.create'], 'calendar' => ['calendar.create'], 'faq' => ['faq.create'],
            'course' => ['course.create'], 'record' => ['record.create'],
        ];
    }

    /** @dataProvider createPages */
    public function test_create_page_opens(string $route): void
    {
        $this->get(route($route))->assertOk()->assertSee('<form', false);
    }

    public function test_officer_creates_and_edits_post(): void
    {
        $payload = ['type' => 1, 'pin' => 1, 'title' => '期初大會', 'content' => '請準時出席', 'expired_at' => '2026-05-01T18:30'];

        $this->post(route('post.store'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('index'));

        $post = Post::sole();
        $this->assertEquals($this->officer->id, $post->user_id);
        $this->assertEquals([1, 1, '期初大會'], [$post->type, $post->pin, $post->title]);
        $this->assertStringContainsString('請準時出席', $post->content);
        $this->assertEquals('2026-05-01 18:30:00', $post->expired_at);

        $this->get(route('post.edit', $post->id))->assertOk()->assertSee('期初大會')->assertSee('請準時出席');

        $editor = $this->createUser(Role::CLUB_LEADER);
        $this->actingAs($editor)
            ->put(route('post.update', $post->id), ['type' => 2, 'pin' => 0, 'title' => '期末大會', 'content' => '改地點'] + $payload)
            ->assertRedirect(route('index'));

        $post->refresh();
        $this->assertEquals([$editor->id, 2, 0, '期末大會'], [$post->user_id, $post->type, $post->pin, $post->title]);
        $this->assertStringContainsString('改地點', $post->content);
    }

    public function test_officer_creates_and_edits_calendar_event(): void
    {
        $payload = ['title' => '幹部會議', 'category' => 3, 'start' => '2026-05-01T19:00', 'end' => '2026-05-01T21:00'];

        $this->post(route('calendar.store'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('index'));

        $event = Event::sole();
        $this->assertEquals(
            ['幹部會議', 3, '2026-05-01 19:00:00', '2026-05-01 21:00:00'],
            [$event->title, $event->category, $event->start, $event->end]
        );

        $this->get(route('calendar.edit', $event->id))->assertOk()->assertSee('幹部會議')->assertSee('2026-05-01 19:00:00');

        $this->put(route('calendar.update', $event->id), ['title' => '山防演練', 'category' => 4, 'end' => '2026-05-02T12:00'] + $payload)
            ->assertRedirect(route('index'));

        $event->refresh();
        $this->assertEquals(['山防演練', 4, '2026-05-02 12:00:00'], [$event->title, $event->category, $event->end]);
    }

    /** 首頁行事曆讀的就是這份陣列，分類前綴與顏色依 category 決定 */
    public function test_calendar_index_returns_events_for_fullcalendar(): void
    {
        $this->post(route('calendar.store'), [
            'title' => '岩場練習', 'category' => 0, 'start' => '2026-05-01T08:00', 'end' => '2026-05-01T17:00',
        ]);

        $this->getJson(route('calendar.index'))->assertOk()->assertExactJson([[
            'id' => Event::sole()->id, 'title' => '出隊 | 岩場練習', 'start' => '2026-05-01 08:00:00',
            'end' => '2026-05-01 17:00:00', 'color' => '#A8D8B9',
        ]]);
    }

    public function test_officer_creates_and_edits_faq(): void
    {
        $this->post(route('faq.store'), ['question' => '如何入社', 'answer' => '填寫表單'])
            ->assertRedirect(route('faq.index'))
            ->assertSessionHas('status', 'Faq 建立成功');

        $faq = Faq::sole();
        $this->assertSame('如何入社', $faq->question);
        $this->assertStringContainsString('填寫表單', $faq->answer);

        $this->get(route('faq.edit', $faq->id))->assertOk()->assertSee('如何入社')->assertSee('填寫表單');

        $this->put(route('faq.update', $faq->id), ['question' => '社費多少', 'answer' => '請洽財務長'])
            ->assertRedirect(route('faq.index'))
            ->assertSessionHas('status', 'Faq 更新成功');

        $this->assertSame('社費多少', $faq->fresh()->question);
        $this->assertStringContainsString('請洽財務長', $faq->fresh()->answer);
    }

    public function test_officer_creates_and_edits_course(): void
    {
        $payload = [
            'title' => '地圖判讀', 'description' => '認識等高線', 'start_date' => '2026-05-01T19:00',
            'end_date' => '2026-05-01T21:00', 'speaker' => '王講師', 'location' => '工程二館',
        ];

        $this->post(route('course.store'), $payload + ['image' => $this->image()])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('course.showRegister'))
            ->assertSessionHas('status', '社課新增成功');

        $course = Course::sole();
        $this->assertEquals(
            ['地圖判讀', '王講師', '工程二館', '2026-05-01 19:00:00', '2026-05-01 21:00:00', null, null],
            [$course->title, $course->speaker, $course->location, (string) $course->start_date, (string) $course->end_date, $course->videoURL, $course->pptURL]
        );
        $this->assertStringContainsString('認識等高線', $course->description);
        $this->assertEquals([$this->officer->id, $this->officer->id], [$course->create_user, $course->modify_user]);
        $this->assertFileExists($this->publicPath . '/' . $course->image);

        // 升級時 $dates 改成 $casts，編輯頁的 datetime-local 值格式不能變
        $this->get(route('course.edit', $course->id))
            ->assertOk()
            ->assertSee('value="地圖判讀"', false)
            ->assertSee('value="2026-05-01 19:00:00"', false);

        $editor = $this->createUser(Role::TECH_LEADER);
        $this->actingAs($editor)
            ->put(route('course.update', $course->id), [
                'title' => '繩結教學', 'videoURL' => 'https://example.com/v', 'pptURL' => 'https://example.com/p',
            ] + $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('course.showRegister'));

        $updated = $course->fresh();
        $this->assertEquals(
            ['繩結教學', 'https://example.com/v', 'https://example.com/p', $course->image, $this->officer->id, $editor->id],
            [$updated->title, $updated->videoURL, $updated->pptURL, $updated->image, $updated->create_user, $updated->modify_user]
        );
    }

    private function recordPayload(array $overrides = []): array
    {
        return $overrides + [
            'name' => '玉山主峰', 'description' => '排雲線', 'category' => 1, 'start_date' => '2026-01-01',
            'end_date' => '2026-01-02', 'CKeditor' => '第一天到排雲山莊',
        ];
    }

    public function test_officer_creates_and_edits_record(): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->image()]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('record.index'));

        $record = Record::sole();
        $this->assertEquals(
            ['玉山主峰', '排雲線', 1, '2026-01-01', '2026-01-02'],
            [$record->name, $record->description, $record->category, $record->start_date, $record->end_date]
        );
        $this->assertStringContainsString('第一天到排雲山莊', $record->content);
        $this->assertFileExists($this->publicPath . '/' . $record->image);

        $this->get(route('record.edit', $record->id))
            ->assertOk()
            ->assertSee('value="玉山主峰"', false)
            ->assertSee('value="2026-01-01"', false);

        $this->put(route('record.update', $record->id), $this->recordPayload([
            'name' => '雪山東峰', 'category' => 0, 'end_date' => '2026-01-03', 'CKeditor' => '改寫內容',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('record.show', $record->id));

        $updated = $record->fresh();
        $this->assertEquals(
            ['雪山東峰', 0, '2026-01-03', $record->image],
            [$updated->name, $updated->category, $updated->end_date, $updated->image]
        );
        $this->assertStringContainsString('改寫內容', $updated->content);
    }

    public function test_record_end_date_cannot_be_before_start_date(): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->image(), 'end_date' => '2025-12-31']))
            ->assertSessionHasErrors(['end_date' => '結束日期需在開始日期之後。']);
        $this->assertSame(0, Record::count());

        $this->post(route('record.store'), $this->recordPayload(['image' => $this->image()]));
        $record = Record::sole();
        $this->put(route('record.update', $record->id), $this->recordPayload(['end_date' => '2025-12-31']))
            ->assertSessionHas('status', '結束日期需在開始日期之後，請再次確認。');
        $this->assertSame('2026-01-02', $record->fresh()->end_date);
    }

    public function test_member_cannot_open_or_submit_officer_forms(): void
    {
        $this->actingAs($this->createUser());

        foreach (['post', 'calendar', 'faq', 'course', 'record'] as $name) {
            $this->get(route("$name.create"))->assertRedirect(route('portal.index'));
            $this->post(route("$name.store"), ['title' => 'x', 'question' => 'x'])->assertRedirect(route('portal.index'));
        }

        $this->assertSame([0, 0, 0, 0, 0], [Post::count(), Event::count(), Faq::count(), Course::count(), Record::count()]);
    }
}
