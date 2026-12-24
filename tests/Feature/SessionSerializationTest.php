<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\CreatesUsers;
use Tests\TestCase;

/** session 以 json 存檔。用真的檔案，並在每次請求之間清掉記憶體中的內容 */
class SessionSerializationTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private string $path;
    private string $sessionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = storage_path('framework/testing/sessions-' . Str::random(8));
        $this->sessionId = Str::random(40);
        File::ensureDirectoryExists($this->path);
        config(['session.driver' => 'file', 'session.files' => $this->path]);
        $this->withCookie(config('session.cookie'), $this->sessionId);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);

        parent::tearDown();
    }

    private function storeSession(User $user, callable $encode): void
    {
        File::put("$this->path/$this->sessionId", $encode([
            '_token' => 'token',
            Auth::guard()->getName() => $user->id,
        ]));
    }

    /** 讓下一個請求只能從檔案讀回 session */
    private function forgetMemory(): void
    {
        session()->flush();
        Auth::forgetGuards();
    }

    private function storedSession(): ?array
    {
        return json_decode(File::get("$this->path/$this->sessionId"), true);
    }

    public function test_session_in_the_old_php_format_becomes_a_guest_without_an_error(): void
    {
        $this->storeSession($this->createUser(), 'serialize');

        $this->get(route('index'))->assertOk();
        $this->assertGuest();

        $this->forgetMemory();
        $this->get(route('rental.personalRentalRecord'))->assertRedirect(route('portal.index'));
        $this->assertIsArray($this->storedSession());
    }

    public function test_login_is_kept_between_requests(): void
    {
        $user = $this->createUser();
        $this->storeSession($user, 'json_encode');

        $this->get(route('rental.personalRentalRecord'))->assertOk();
        $this->forgetMemory();
        $this->get(route('rental.personalRentalRecord'))->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('token', $this->storedSession()['_token']);
    }

    public function test_flash_message_is_shown_once(): void
    {
        $this->storeSession($this->createUser(Role::WEB_ADMIN), 'json_encode');

        $this->post(route('faq.store'), ['question' => '問題', 'answer' => '答案'])->assertRedirect(route('faq.index'));
        $this->forgetMemory();
        $this->get(route('faq.index'))->assertOk()->assertSee('Faq 建立成功');
        $this->forgetMemory();
        $this->get(route('faq.index'))->assertOk()->assertDontSee('Faq 建立成功');
    }

    public function test_validation_errors_and_old_input_are_shown_after_redirect(): void
    {
        $this->storeSession($this->createUser(Role::WEB_ADMIN), 'json_encode');

        $this->from(route('course.create'))->post(route('course.store'), ['title' => '舊的標題'])
            ->assertRedirect(route('course.create'));
        $this->forgetMemory();
        $this->get(route('course.create'))->assertOk()->assertSee('舊的標題')->assertSee('請上傳圖片。');
    }
}
