<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesUsers;
use Tests\TestCase;

/** 內文欄位被 CKEditor 隱藏，不能靠瀏覽器的 required 檢查，要由後端驗證 */
class PostFormTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private const PAYLOAD = ['type' => '1', 'pin' => '1', 'title' => '期初大會', 'content' => '<p>請準時出席</p>', 'expired_at' => '2030-05-01T18:30'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->createUser(Role::DESIGN));
    }

    private function createPost(): Post
    {
        $this->post(route('post.store'), self::PAYLOAD);

        return Post::sole();
    }

    private function assertEditorIsNotRequired(string $html): void
    {
        $this->assertSame(1, preg_match('/<textarea[^>]*id="CKeditor"[^>]*>/', $html, $textarea));
        $this->assertStringNotContainsString('required', $textarea[0]);
    }

    public function test_hidden_editor_field_does_not_block_browser_submission(): void
    {
        $this->assertEditorIsNotRequired($this->get(route('post.create'))->assertOk()->getContent());
        $this->assertEditorIsNotRequired($this->get(route('post.edit', $this->createPost()->id))->assertOk()->getContent());
    }

    public function test_creating_post_without_content_returns_to_form_with_input(): void
    {
        $this->from(route('post.create'))
            ->followingRedirects()
            ->post(route('post.store'), ['content' => ''] + self::PAYLOAD)
            ->assertOk()
            ->assertSee('請輸入公告內容')
            ->assertSee('value="期初大會"', false)
            ->assertSee('value="2030-05-01T18:30"', false)
            ->assertSee('<option value="1" selected>社課相關</option>', false)
            ->assertSee('<option value="1" selected>置頂</option>', false);

        $this->assertSame(0, Post::count());
    }

    public function test_updating_post_without_content_keeps_saved_post_and_input(): void
    {
        $post = $this->createPost();

        $this->from(route('post.edit', $post->id))
            ->followingRedirects()
            ->put(route('post.update', $post->id), ['content' => '', 'title' => '期末大會'] + self::PAYLOAD)
            ->assertOk()
            ->assertSee('請輸入公告內容')
            ->assertSee('value="期末大會"', false);

        $this->assertSame(['期初大會', '<p>請準時出席</p>'], [$post->fresh()->title, $post->fresh()->content]);
    }
}
