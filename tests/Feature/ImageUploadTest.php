<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Course;
use App\Models\Record;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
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
        $this->app->instance('path.public', $this->publicPath);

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

    public function dangerousFiles(): array
    {
        return [
            'php script'                   => ['shell.php', '<?php echo 1;'],
            'php script named as image'    => ['shell.jpg', '<?php echo 1;'],
            'image content with php name'  => ['shell.php', "GIF89a\x01\x00\x01\x00<?php echo 1;"],
            'svg with script'              => ['x.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'html'                         => ['x.html', '<!DOCTYPE html><html><script>alert(1)</script></html>'],
        ];
    }

    /** @dataProvider dangerousFiles */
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

    /** @dataProvider dangerousFiles */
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

    /** @dataProvider dangerousFiles */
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
}
