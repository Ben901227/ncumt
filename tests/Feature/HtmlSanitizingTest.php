<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Http\Livewire\CourseVideo\Page;
use App\Http\Livewire\JudgementComponent\Form;
use App\Models\Course;
use App\Models\Post;
use App\Models\Record;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesUsers;
use Tests\TestCase;

/**
 * 直接寫入資料庫再讀頁面，確認既有資料在輸出時也會被過濾
 */
class HtmlSanitizingTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private function renderPost(string $html): string
    {
        $post = new Post();
        $post->forceFill([
            'user_id'    => 1,
            'type'       => 0,
            'pin'        => 0,
            'title'      => '公告',
            'content'    => $html,
            'expired_at' => now()->addDay(),
        ])->save();

        return $this->get(route('index'))->assertOk()->getContent();
    }

    private function renderRecord(string $html): string
    {
        $record = new Record();
        $record->forceFill([
            'name'        => '玉山',
            'image'       => 'cover.png',
            'content'     => $html,
            'description' => '簡介',
            'category'    => 1,
            'start_date'  => '2026-01-01',
            'end_date'    => '2026-01-02',
        ])->save();

        return $this->get(route('record.show', $record->id))->assertOk()->getContent();
    }

    private function createCourse(string $html, ?string $videoUrl): void
    {
        $course = new Course();
        $course->forceFill([
            'title'       => '地圖判讀',
            'videoURL'    => $videoUrl,
            'image'       => 'cover.png',
            'description' => $html,
            'speaker'     => '講師',
            'location'    => '教室',
            'start_date'  => now()->addDay(),
            'end_date'    => now()->addDay()->addHours(2),
        ])->save();
    }

    private function renderCourseRegister(string $html): string
    {
        $this->createCourse($html, null);

        return $this->get(route('course.showRegister'))->assertOk()->getContent();
    }

    private function renderCourseVideo(string $html): string
    {
        $this->createCourse($html, 'https://www.youtube.com/watch?v=abc');

        return Livewire::test(Page::class)->lastRenderedDom;
    }

    public static function pages(): array
    {
        return [
            'post'            => ['renderPost'],
            'record'          => ['renderRecord'],
            'course register' => ['renderCourseRegister'],
            'course video'    => ['renderCourseVideo'],
        ];
    }

    #[DataProvider('pages')]
    public function test_page_strips_active_content(string $render): void
    {
        $page = $this->$render(
            '<p>安全內容</p>'
            . '<script>evilScript()</script>'
            . '<img src="/a.png" onerror="evilHandler()">'
            . '<a href="javascript:evilLink()">連結</a>'
        );

        $this->assertStringContainsString('<p>安全內容</p>', $page);
        $this->assertStringContainsString('src="/a.png"', $page);
        $this->assertStringNotContainsString('evilScript', $page);
        $this->assertStringNotContainsString('evilHandler', $page);
        $this->assertStringNotContainsString('evilLink', $page);
    }

    public static function dangerousHtml(): array
    {
        return [
            'mixed case javascript'   => ['<a href=" JaVaScRiPt:evil()">x</a>'],
            'data link'               => ['<a href="data:text/html,evil">x</a>'],
            'svg'                     => ['<svg onload="evil()"><circle/></svg>'],
            'style element'           => ['<style>body{background:url(//evil)}</style>'],
            'css overlay'             => ['<p style="position:fixed;top:0;evil:1">x</p>'],
            'foreign class'           => ['<p class="position-fixed evil">x</p>'],
            'livewire directive'      => ['<p wire:click="evil" x-data="evil">x</p>'],
            'form'                    => ['<form action="https://evil.test"><input name="evil"></form>'],
            'foreign iframe'          => ['<iframe src="https://evil.test/"></iframe>'],
            'lookalike iframe'        => ['<iframe src="https://www.youtube.com.evil.test/embed/x"></iframe>'],
            'javascript oembed'       => ['<figure class="media"><oembed url="javascript:evil()"></oembed></figure>'],
        ];
    }

    #[DataProvider('dangerousHtml')]
    public function test_dangerous_html_is_removed(string $html): void
    {
        $page = $this->renderRecord('<p>開始</p>' . $html);

        $this->assertStringContainsString('<p>開始</p>', $page);
        $this->assertStringNotContainsString('evil', $page);
        $this->assertStringNotContainsString('position:fixed', $page);
    }

    public function test_javascript_link_split_by_newline_is_not_executable(): void
    {
        $page = $this->renderRecord('<a href="java&#10;script:evil()">x</a>');

        // 冒號被編碼後只是相對網址，瀏覽器不會當成 javascript:
        $this->assertStringNotContainsString('script:evil', $page);
    }

    /** CKEditor 5 classic build 會輸出的格式 */
    public static function editorHtml(): array
    {
        return [
            'headings'       => ['<h2>一</h2><h3>二</h3><h4>三</h4>'],
            'inline'         => ['<p><strong>粗</strong><i>斜</i>第一行<br>第二行</p>'],
            'lists'          => ['<ul><li>一<ul><li>二</li></ul></li></ul><ol><li>三</li></ol>'],
            'quote'          => ['<blockquote><p>引言</p></blockquote>'],
            'link'           => ['<p><a href="https://example.com/?a=1&amp;b=2">連結</a></p>'],
            'mail link'      => ['<p><a href="mailto:a@example.com">信箱</a></p>'],
            'image'          => ['<figure class="image"><img src="https://example.com/a.png" alt="山"><figcaption>圖說</figcaption></figure>'],
            'side image'     => ['<figure class="image image-style-side"><img src="/uploads/a.png" alt="山"></figure>'],
            'resized image'  => ['<figure class="image image_resized" style="width:50%;"><img src="/a.png" alt="山"></figure>'],
            'inline image'   => ['<p>文字<img src="/a.png" alt="山">文字</p>'],
            'table'          => ['<figure class="table"><table><thead><tr><th>甲</th><th>乙</th></tr></thead><tbody><tr><td colspan="2">丙</td></tr></tbody></table></figure>'],
            'media embed'    => ['<figure class="media"><oembed url="https://www.youtube.com/watch?v=abc"></oembed></figure>'],
            'youtube iframe' => ['<iframe src="https://www.youtube.com/embed/abc" width="560" height="315" allowfullscreen></iframe>'],
        ];
    }

    #[DataProvider('editorHtml')]
    public function test_editor_formatting_is_preserved(string $html): void
    {
        $this->assertStringContainsString($html, $this->renderRecord($html));
    }

    public function test_link_opening_a_new_tab_keeps_target_without_opener(): void
    {
        $page = $this->renderRecord('<a target="_blank" rel="noopener noreferrer" href="https://example.com/new">連結</a>');

        $this->assertMatchesRegularExpression('#<a (?=[^>]*target="_blank")(?=[^>]*rel="[^"]*noopener)(?=[^>]*href="https://example.com/new")#', $page);
    }

    public function test_plain_text_keeps_line_breaks_and_symbols(): void
    {
        $this->assertStringContainsString("第一行\n第二行 A &amp; B", $this->renderCourseRegister("第一行\n第二行 A & B"));
    }

    public function test_record_form_escapes_old_editor_input(): void
    {
        $this->actingAs($this->createUser(\App\Enums\Role::DESIGN));

        $this->withSession(['_old_input' => ['CKeditor' => '</textarea><script>evil()</script>']])
            ->get(route('record.create'))
            ->assertOk()
            ->assertDontSee('</textarea><script>evil()', false);
    }

    public function test_judgement_result_escapes_route_name(): void
    {
        Livewire::test(Form::class, ['mode' => Mode::CREATE->value])
            ->set('name', '<img src=x onerror=evil()>')
            ->set('normal_day', 1)
            ->set('abnormal_day', 0)
            ->set('level', 0)
            ->set('road', 1)
            ->set('terrain', 1)
            ->set('plant', 1)
            ->set('energy', 1)
            ->call('calculate')
            ->assertHasNoErrors()
            ->assertDontSeeHtml('<img src=x')
            ->assertSeeHtml('路線名稱：&lt;img src=x onerror=evil()&gt;<br')
            ->assertSee('難度等級');
    }
}
