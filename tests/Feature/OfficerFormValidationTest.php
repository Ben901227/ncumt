<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Course;
use App\Models\Event;
use App\Models\Faq;
use App\Models\Post;
use App\Models\Record;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesUsers;
use Tests\TestCase;

/** 幹部表單填錯時要回到表單顯示原因並保留輸入，不能出現 500 */
class OfficerFormValidationTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const MODELS = ['post' => Post::class, 'calendar' => Event::class, 'faq' => Faq::class, 'course' => Course::class, 'record' => Record::class];

    private const PAYLOADS = [
        'post'     => ['type' => '1', 'pin' => '1', 'title' => '期初大會', 'content' => '請準時出席', 'expired_at' => '2030-05-01T18:30'],
        'calendar' => ['title' => '幹部會議', 'category' => '3', 'start' => '2026-05-01T19:00', 'end' => '2026-05-01T21:00'],
        'faq'      => ['question' => '如何入社', 'answer' => '填寫表單'],
        'course'   => ['title' => '地圖判讀', 'description' => '認識等高線', 'start_date' => '2026-05-01T19:00',
            'end_date' => '2026-05-01T21:00', 'speaker' => '王講師', 'location' => '工程二館'],
        'record'   => ['name' => '玉山主峰', 'description' => '排雲線', 'category' => '1', 'start_date' => '2026-01-01',
            'end_date' => '2026-01-02', 'CKeditor' => '第一天到排雲山莊'],
    ];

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

    private function payload(string $form, array $overrides = []): array
    {
        $payload = $overrides + self::PAYLOADS[$form];
        if (in_array($form, ['course', 'record'])) {
            $path = tempnam(sys_get_temp_dir(), 'upload');
            file_put_contents($path, base64_decode(self::PNG));
            $payload['image'] = new UploadedFile($path, 'photo.png', null, null, true);
        }

        return $payload;
    }

    /** @return array<string, array{string, string, mixed, string}> */
    public static function invalidInputs(): array
    {
        $long = str_repeat('山', 256);
        // text 欄位上限是 65535 bytes，中文每字 3 bytes，字數看起來沒有超過也會存不進去
        $tooManyBytes = str_repeat('山', 21846);

        return [
            'post blank title'         => ['post', 'title', '   ', '請輸入公告標題'],
            'post long title'          => ['post', 'title', str_repeat('山', 51), '公告標題不能超過 50 個字'],
            'post without type'        => ['post', 'type', null, '請選擇公告類別'],
            'post unknown pin'         => ['post', 'pin', 'x', '請選擇是否置頂'],
            'post bad expiry'          => ['post', 'expired_at', '12030-05-01T18:30', '過期時間格式不正確'],
            'post too much content'    => ['post', 'content', $tooManyBytes, '公告內容過長'],
            'calendar blank title'     => ['calendar', 'title', '   ', '請輸入活動標題'],
            'calendar long title'      => ['calendar', 'title', $long, '活動標題不能超過 255 個字'],
            'calendar unknown category' => ['calendar', 'category', '5', '請選擇活動類別'],
            'calendar without start'   => ['calendar', 'start', '', '請輸入開始時間'],
            'calendar bad end'         => ['calendar', 'end', 'tomorrow', '結束時間格式不正確'],
            'faq blank question'       => ['faq', 'question', '   ', '請輸入問題'],
            'faq long question'        => ['faq', 'question', $long, '問題不能超過 255 個字'],
            'faq blank answer'         => ['faq', 'answer', '   ', '請輸入答案'],
            'course blank title'       => ['course', 'title', '   ', '請輸入社課名稱'],
            'course long title'        => ['course', 'title', str_repeat('山', 51), '社課名稱不能超過 50 個字'],
            'course without description' => ['course', 'description', '', '請輸入社課簡介'],
            'course too much description' => ['course', 'description', $tooManyBytes, '社課簡介過長'],
            'course without start'     => ['course', 'start_date', '', '請輸入開始時間'],
            'course bad end'           => ['course', 'end_date', 'x', '結束時間格式不正確'],
            'course blank speaker'     => ['course', 'speaker', '   ', '請輸入社課講師'],
            'course long location'     => ['course', 'location', $long, '社課地點不能超過 255 個字'],
            'course long video link'   => ['course', 'videoURL', 'https://example.com/' . str_repeat('a', 250), '連結不能超過 255 個字'],
            'course long slides link'  => ['course', 'pptURL', 'https://example.com/' . str_repeat('a', 250), '連結不能超過 255 個字'],
            'record blank name'        => ['record', 'name', '   ', '請輸入路線名稱'],
            'record long name'         => ['record', 'name', $long, '路線名稱不能超過 255 個字'],
            'record blank description' => ['record', 'description', '   ', '請輸入路線簡介'],
            'record without category'  => ['record', 'category', null, '請選擇路線類別'],
            'record without start'     => ['record', 'start_date', '', '請輸入出發日期'],
            'record bad end'           => ['record', 'end_date', '12026-01-02', '結束日期格式不正確'],
            'record without content'   => ['record', 'CKeditor', '', '請填寫紀錄內容'],
            'record too much content'  => ['record', 'CKeditor', $tooManyBytes, '紀錄內容過長'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_create_form_explains_invalid_input(string $form, string $field, mixed $value, string $message): void
    {
        $page = $this->from(route("$form.create"))->followingRedirects()
            ->post(route("$form.store"), $this->payload($form, [$field => $value]))
            ->assertOk()
            ->assertViewIs("$form.create");

        $this->assertErrorShown($message, $page->getContent());
        $this->assertSame(0, self::MODELS[$form]::count());
    }

    #[DataProvider('invalidInputs')]
    public function test_edit_form_explains_invalid_input(string $form, string $field, mixed $value, string $message): void
    {
        $this->post(route("$form.store"), $this->payload($form))->assertSessionHasNoErrors();
        $saved = self::MODELS[$form]::sole();

        $page = $this->from(route("$form.edit", $saved->id))->followingRedirects()
            ->put(route("$form.update", $saved->id), $this->payload($form, [$field => $value]))
            ->assertOk()
            ->assertViewIs("$form.edit");

        $this->assertErrorShown($message, $page->getContent());
        $this->assertSame($saved->getAttributes(), $saved->fresh()->getAttributes());
    }

    /** 只看錯誤提示的元素，欄位的 placeholder 可能有相同文字 */
    private function assertErrorShown(string $message, string $html): void
    {
        preg_match_all('/class="(?:text-danger|alert alert-danger)">([^<]*)</', $html, $shown);
        $this->assertStringContainsString($message, implode("\n", $shown[1]));
    }

    /** @return array<string, array{string, string, array<string, string>}> */
    public static function newInputs(): array
    {
        return [
            'calendar' => ['calendar', 'title', ['category' => '4', 'start' => '2027-03-01T08:00', 'end' => '2027-03-02T09:00']],
            'faq'      => ['faq', 'question', ['answer' => '改了很久的答案']],
        ];
    }

    /** 公告、社課、紀錄的保留輸入已在 PostFormTest 與 ImageUploadTest 檢查 */
    #[DataProvider('newInputs')]
    public function test_forms_keep_input_after_validation_error(string $form, string $blankField, array $input): void
    {
        $this->post(route("$form.store"), $this->payload($form));
        $id = self::MODELS[$form]::sole()->id;

        foreach ([["$form.create", 'post', "$form.store", []], ["$form.edit", 'put', "$form.update", [$id]]] as [$page, $method, $action, $parameters]) {
            $html = $this->from(route($page, $parameters))->followingRedirects()
                ->$method(route($action, $parameters), [$blankField => ' '] + $input + self::PAYLOADS[$form])
                ->assertOk()->getContent();

            foreach ($input as $name => $value) {
                $this->assertSame($value, $this->fieldValue($html, $name), "$page $name");
            }
        }
    }

    private function fieldValue(string $html, string $name): ?string
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($dom);
        $field = $xpath->query("//form[contains(@class,'createRecordForm')]//*[@name='$name']")->item(0);

        return match ($field->nodeName) {
            'textarea' => $field->textContent,
            'select'   => $xpath->query('.//option[@selected]', $field)->item(0)?->getAttribute('value'),
            default    => $field->getAttribute('value'),
        };
    }

    /** 編輯頁帶出的值含秒數，不改日期直接儲存也要能通過 */
    public function test_unchanged_values_from_the_edit_page_can_be_saved(): void
    {
        foreach (['post' => ['expired_at'], 'calendar' => ['start', 'end'], 'course' => ['start_date', 'end_date'], 'record' => ['start_date', 'end_date']] as $form => $dates) {
            $this->post(route("$form.store"), $this->payload($form))->assertSessionHasNoErrors();
            $id = self::MODELS[$form]::sole()->id;
            $html = $this->get(route("$form.edit", $id))->getContent();
            $values = array_combine($dates, array_map(fn ($date) => $this->fieldValue($html, $date), $dates));

            $this->put(route("$form.update", $id), $this->payload($form, $values))->assertSessionHasNoErrors();
        }
    }
}
