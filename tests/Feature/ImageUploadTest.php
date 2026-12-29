<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Course;
use App\Models\Record;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesUsers;
use Tests\TestCase;

class ImageUploadTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private string $publicPath;

    protected function setUp(): void
    {
        parent::setUp();

        // 上傳會寫進 public/，測試改用暫存目錄
        $this->publicPath = sys_get_temp_dir() . '/' . uniqid('ncumt-public-');
        File::makeDirectory($this->publicPath);
        $this->app->usePublicPath($this->publicPath);

        $this->actingAs($this->createUser(Role::DESIGN));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicPath);

        parent::tearDown();
    }

    /**
     * 用真實檔案內容建立上傳檔（UploadedFile::fake() 只看檔名判斷類型）
     */
    private function upload(string $clientName, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $clientName, null, null, true);
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }

    private function storedFiles(): array
    {
        return array_map(fn ($file) => $file->getRelativePathname(), File::allFiles($this->publicPath));
    }

    private function recordPayload(array $overrides = []): array
    {
        return array_merge([
            'name'        => '玉山',
            'description' => '簡介',
            'category'    => 1,
            'start_date'  => '2026-01-01',
            'end_date'    => '2026-01-02',
            'CKeditor'    => '內容',
        ], $overrides);
    }

    private function coursePayload(array $overrides = []): array
    {
        return array_merge([
            'title'       => '地圖判讀',
            'description' => '簡介',
            'start_date'  => '2026-01-01 19:00',
            'end_date'    => '2026-01-01 21:00',
            'speaker'     => '講師',
            'location'    => '教室',
        ], $overrides);
    }

    public static function dangerousFiles(): array
    {
        return [
            'php script'                   => ['shell.php', '<?php echo 1;'],
            'php script named as image'    => ['shell.jpg', '<?php echo 1;'],
            'image content with php name'  => ['shell.php', "GIF89a\x01\x00\x01\x00<?php echo 1;"],
            'svg with script'              => ['x.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'html'                         => ['x.html', '<!DOCTYPE html><html><script>alert(1)</script></html>'],
        ];
    }

    #[DataProvider('dangerousFiles')]
    public function test_editor_upload_rejects_non_images(string $name, string $contents): void
    {
        $this->post(route('record.uploadImage'), ['upload' => $this->upload($name, $contents)])
            ->assertStatus(422)
            ->assertJson(['uploaded' => 0])
            ->assertJsonStructure(['error' => ['message']]);

        $this->assertSame([], $this->storedFiles());
    }

    public function test_editor_upload_extension_comes_from_content(): void
    {
        $response = $this->post(route('record.uploadImage'), ['upload' => $this->upload('photo.html', $this->png())])
            ->assertOk()
            ->assertJson(['uploaded' => 1]);

        $files = $this->storedFiles();
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.png', $files[0]);
        $this->assertSame(asset($files[0]), $response->json('url'));
    }

    #[DataProvider('dangerousFiles')]
    public function test_record_cover_rejects_non_images(string $name, string $contents): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->upload($name, $contents)]))
            ->assertSessionHasErrors('image');

        $this->assertSame([], $this->storedFiles());
        $this->assertSame(0, Record::count());
    }

    public function test_record_cover_accepts_image(): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->upload('photo.png', $this->png())]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('record.index'));

        $this->assertSame([Record::firstOrFail()->image], $this->storedFiles());
    }

    public function test_record_update_with_bad_cover_keeps_existing_image(): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->upload('photo.png', $this->png())]));
        $record = Record::firstOrFail();

        $this->put(route('record.update', $record->id), $this->recordPayload([
            'image' => $this->upload('shell.php', '<?php echo 1;'),
        ]))->assertSessionHasErrors('image');

        $this->assertSame([$record->image], $this->storedFiles());
        $this->assertSame($record->image, $record->fresh()->image);
    }

    public function test_record_can_be_updated_without_new_cover(): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->upload('photo.png', $this->png())]));
        $record = Record::firstOrFail();

        $this->put(route('record.update', $record->id), $this->recordPayload(['name' => '雪山']))
            ->assertSessionHasNoErrors();

        $this->assertSame('雪山', $record->fresh()->name);
    }

    #[DataProvider('dangerousFiles')]
    public function test_course_image_rejects_non_images(string $name, string $contents): void
    {
        $this->post(route('course.store'), $this->coursePayload(['image' => $this->upload($name, $contents)]))
            ->assertSessionHasErrors('image');

        $this->assertSame([], $this->storedFiles());
        $this->assertSame(0, Course::count());
    }

    public function test_course_update_with_bad_image_keeps_existing_image(): void
    {
        $this->post(route('course.store'), $this->coursePayload(['image' => $this->upload('photo.png', $this->png())]))
            ->assertSessionHasNoErrors();
        $course = Course::firstOrFail();

        $this->put(route('course.update', $course->id), $this->coursePayload([
            'image' => $this->upload('shell.php', '<?php echo 1;'),
        ]))->assertSessionHasErrors('image');

        $this->assertSame([$course->image], $this->storedFiles());
    }

    public static function awkwardNames(): array
    {
        return ['slash' => ['雪山/大霸尖山'], 'long' => [str_repeat('山', 90)], 'parent directory' => ['../../x']];
    }

    #[DataProvider('awkwardNames')]
    public function test_cover_filename_does_not_depend_on_record_name(string $name): void
    {
        $this->post(route('record.store'), $this->recordPayload(['name' => $name, 'image' => $this->upload('a.png', $this->png())]))
            ->assertRedirect(route('record.index'));

        $record = Record::firstOrFail();
        $this->assertSame($name, $record->name);
        $this->assertMatchesRegularExpression('#^uploads/images/records/[A-Za-z0-9]{40}\.png$#', $record->image);
        $this->assertSame([$record->image], $this->storedFiles());
    }

    public function test_new_covers_replace_old_files(): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->upload('a.png', $this->png())]));
        $this->post(route('course.store'), $this->coursePayload(['image' => $this->upload('a.png', $this->png())]));
        [$oldRecord, $oldCourse] = [Record::firstOrFail()->image, Course::firstOrFail()->image];

        $this->put(route('record.update', Record::firstOrFail()->id), $this->recordPayload(['name' => '6/15 雪山', 'image' => $this->upload('b.png', $this->png())]))
            ->assertRedirect();
        $this->put(route('course.update', Course::firstOrFail()->id), $this->coursePayload(['title' => '6/15 繩結', 'image' => $this->upload('b.png', $this->png())]))
            ->assertRedirect(route('course.showRegister'));

        [$newRecord, $newCourse] = [Record::firstOrFail()->image, Course::firstOrFail()->image];
        $this->assertNotContains($oldRecord, [$newRecord]);
        $this->assertNotContains($oldCourse, [$newCourse]);
        $this->assertEqualsCanonicalizing([$newRecord, $newCourse], $this->storedFiles());
    }

    /** 儲存失敗時資料庫仍指向舊圖，舊圖不能先被刪掉 */
    public function test_old_cover_is_kept_when_saving_fails(): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->upload('a.png', $this->png())]));
        $this->post(route('course.store'), $this->coursePayload(['image' => $this->upload('a.png', $this->png())]));
        [$record, $course] = [Record::firstOrFail(), Course::firstOrFail()];

        Record::updating(fn () => throw new \RuntimeException('模擬資料庫錯誤'));
        Course::updating(fn () => throw new \RuntimeException('模擬資料庫錯誤'));

        $this->put(route('record.update', $record->id), $this->recordPayload(['image' => $this->upload('b.png', $this->png())]))
            ->assertStatus(500);
        $this->put(route('course.update', $course->id), $this->coursePayload(['image' => $this->upload('b.png', $this->png())]))
            ->assertStatus(500);

        $this->assertContains($record->image, $this->storedFiles());
        $this->assertContains($course->image, $this->storedFiles());
    }

    public function test_forms_keep_input_after_rejected_image(): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->upload('a.png', $this->png())]));
        $this->post(route('course.store'), $this->coursePayload(['image' => $this->upload('a.png', $this->png())]));
        $bad = fn () => ['image' => $this->upload('x.png', '<?php echo 1;')];
        $record = Record::firstOrFail();
        $course = Course::firstOrFail();
        $recordInput = ['name' => '新路線', 'description' => '新簡介', 'category' => '0', 'start_date' => '2026-03-01', 'end_date' => '2026-03-02', 'CKeditor' => '改了很久的內容'];
        $courseInput = ['title' => '新社課', 'description' => '新說明', 'start_date' => '2026-03-01T19:00', 'end_date' => '2026-03-01T21:00',
            'speaker' => '新講師', 'location' => '新教室', 'videoURL' => 'https://example.com/v', 'pptURL' => 'https://example.com/p'];

        foreach ([['record.create', 'post', 'record.store', []], ['record.edit', 'put', 'record.update', [$record->id]]] as [$form, $method, $action, $id]) {
            $page = $this->from(route($form, $id))->followingRedirects()->$method(route($action, $id), $recordInput + $bad())->assertOk();
            $this->assertInputsKept($page, $recordInput);
        }
        foreach ([['course.create', 'post', 'course.store', []], ['course.edit', 'put', 'course.update', [$course->id]]] as [$form, $method, $action, $id]) {
            $page = $this->from(route($form, $id))->followingRedirects()->$method(route($action, $id), $courseInput + $bad())->assertOk();
            $this->assertInputsKept($page, $courseInput);
        }
    }

    public function test_record_edit_keeps_input_after_invalid_dates(): void
    {
        $this->post(route('record.store'), $this->recordPayload(['image' => $this->upload('a.png', $this->png())]));
        $id = Record::firstOrFail()->id;

        $this->from(route('record.edit', $id))->followingRedirects()
            ->put(route('record.update', $id), $this->recordPayload(['CKeditor' => '改了很久的內容', 'end_date' => '2025-01-01']))
            ->assertSee('改了很久的內容')
            ->assertSee('結束日期需在開始日期之後');
    }

    private function assertInputsKept($page, array $input): void
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $page->getContent());
        $xpath = new \DOMXPath($dom);
        foreach ($input as $name => $value) {
            $field = $xpath->query("//form[contains(@class,'createRecordForm')]//*[@name='$name']")->item(0);
            $actual = match ($field->nodeName) {
                'textarea' => $field->textContent,
                'select'   => $xpath->query('.//option[@selected]', $field)->item(0)?->getAttribute('value'),
                default    => $field->getAttribute('value'),
            };
            $this->assertSame($value, $actual, $name);
        }
    }

    public static function unsafeLinks(): array
    {
        return ['script' => ['javascript://example.com/%0aalert(1)'], 'data' => ['data://text/html,x']];
    }

    #[DataProvider('unsafeLinks')]
    public function test_course_links_only_accept_web_urls(string $url): void
    {
        foreach (['videoURL', 'pptURL'] as $field) {
            $this->post(route('course.store'), $this->coursePayload([$field => $url, 'image' => $this->upload('a.png', $this->png())]))
                ->assertSessionHasErrors([$field => '連結需以 http:// 或 https:// 開頭。']);
        }
        $this->assertSame(0, Course::count());

        // 已經存在資料庫的連結也不能輸出
        $course = new Course();
        $course->forceFill($this->coursePayload(['image' => 'x.png', 'videoURL' => $url, 'pptURL' => $url]))->save();
        $this->get(route('course.index'))->assertOk()->assertDontSee($url, false);
        $this->put(route('course.update', $course->id), $this->coursePayload(['pptURL' => $url]))->assertSessionHasErrors('pptURL');
    }
}
