<?php

namespace Tests\Feature;

use App\Models\User;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesUsers;
use Tests\TestCase;

class PortalLoginTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    /**
     * 使用真正的 Portal provider，只替換對外的 HTTP 回應
     */
    private function fakePortal(array $profile): void
    {
        $this->fakePortalResponses(
            new Response(200, [], json_encode(['access_token' => 'token'])),
            new Response(200, [], json_encode($profile)),
        );
    }

    private function fakePortalResponses(Response ...$responses): void
    {
        // 正式環境每次請求都會重建 driver，測試中要手動清掉前一次請求留下的
        Socialite::forgetDrivers();

        config(['ncu.portal' => [
            'client_id'     => 'id',
            'client_secret' => 'secret',
            'redirect'      => 'http://localhost/portal/callback',
            'guzzle'        => ['handler' => HandlerStack::create(new MockHandler($responses))],
        ]]);
    }

    private function profile(array $overrides = []): array
    {
        return array_merge([
            'identifier'  => 'guest-1',
            'chineseName' => '王小明',
            'email'       => 'guest@example.com',
        ], $overrides);
    }

    private function loginAs(array $profile): TestResponse
    {
        $this->fakePortal($profile);

        return $this->withSession(['state' => 'valid-state'])
            ->get('/portal/callback?code=code&state=valid-state');
    }

    private function createPortalUser(array $attributes): User
    {
        $user = $this->createUser();
        $user->forceFill($attributes)->save();

        return $user;
    }

    public function test_callback_with_wrong_state_does_not_log_in(): void
    {
        $this->fakePortal($this->profile());

        $this->withSession(['state' => 'valid-state'])
            ->get('/portal/callback?code=attacker-code&state=other-state')
            ->assertRedirect(route('portal.index'))
            ->assertSessionHas('status');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_callback_without_starting_login_does_not_log_in(): void
    {
        $this->fakePortal($this->profile());

        $this->get('/portal/callback?code=attacker-code')->assertRedirect(route('portal.index'));

        $this->assertGuest();
    }

    public function test_full_login_round_trip_creates_user(): void
    {
        $profile = $this->profile(['studentId' => '110000001']);
        $this->fakePortal($profile);
        $location = $this->get('/portal/login')->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        $this->fakePortal($profile);
        $this->get('/portal/callback?code=code&state=' . $query['state'])->assertRedirect();

        $user = User::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('110000001', $user->student_id);
        $this->assertSame('guest-1', $user->portal_identifier);
    }

    public function test_user_without_student_id_is_recognised_after_changing_email(): void
    {
        $this->loginAs($this->profile());
        $user = User::firstOrFail();
        $user->forceFill(['email' => 'changed@example.com'])->save();

        $this->loginAs($this->profile());

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
    }

    /** 會員把 email 改成別人的，那個人登入時不能進到該會員的帳號 */
    public function test_email_of_known_portal_account_is_not_used_for_matching(): void
    {
        $attacker = $this->createPortalUser(['portal_identifier' => 'attacker', 'email' => 'victim@example.com']);

        $this->loginAs($this->profile(['identifier' => 'victim', 'email' => 'victim@example.com']));

        $this->assertAuthenticated();
        $this->assertNotSame($attacker->id, auth()->id());
    }

    public function test_email_does_not_match_account_with_student_id(): void
    {
        $student = $this->createPortalUser(['student_id' => '110000001', 'email' => 'guest@example.com']);

        $this->loginAs($this->profile());

        $this->assertAuthenticated();
        $this->assertNotSame($student->id, auth()->id());
    }

    /** 上線前就存在、還沒記錄 Portal 識別碼的無學號帳號 */
    public function test_existing_account_without_student_id_is_linked_by_email_once(): void
    {
        $legacy = $this->createPortalUser(['email' => 'guest@example.com']);

        $this->loginAs($this->profile());

        $this->assertAuthenticatedAs($legacy);
        $this->assertSame('guest-1', $legacy->fresh()->portal_identifier);
    }

    public function test_ambiguous_email_is_not_linked(): void
    {
        $first = $this->createPortalUser(['email' => 'guest@example.com']);
        $second = $this->createPortalUser(['email' => 'guest@example.com']);

        $this->loginAs($this->profile());

        $this->assertNotContains(auth()->id(), [$first->id, $second->id]);
    }

    public function test_existing_student_is_matched_by_student_id(): void
    {
        $student = $this->createPortalUser(['student_id' => '110000001', 'email' => 'old@example.com']);

        $this->loginAs($this->profile(['identifier' => '110000001', 'studentId' => '110000001']));

        $this->assertAuthenticatedAs($student);
        $this->assertSame('110000001', $student->fresh()->portal_identifier);
    }

    public function test_personal_id_is_stored_encrypted(): void
    {
        $this->loginAs($this->profile(['personalId' => 'A123456789']));

        $user = User::firstOrFail();
        $stored = DB::table('users')->value('personal_id');
        $this->assertNotNull($stored);
        $this->assertStringNotContainsString('A123456789', $stored);
        $this->assertSame('A123456789', $user->personal_id);
        $this->assertArrayNotHasKey('personal_id', $user->toArray());
    }

    public function test_missing_personal_id_is_filled_on_later_login(): void
    {
        $this->loginAs($this->profile());
        $this->assertNull(User::firstOrFail()->personal_id);

        $this->loginAs($this->profile(['personalId' => 'A123456789']));

        $this->assertSame('A123456789', User::firstOrFail()->personal_id);
    }

    /** @return array<string, array{array}> */
    public static function missingEmails(): array
    {
        return ['field missing' => [[]], 'null' => [['email' => null]]];
    }

    #[DataProvider('missingEmails')]
    public function test_existing_student_can_log_in_when_portal_omits_email(array $email): void
    {
        $student = $this->createPortalUser(['student_id' => '110000001']);

        $this->loginAs(['identifier' => 'student-1', 'studentId' => '110000001', 'chineseName' => '王小明'] + $email)
            ->assertRedirect();

        $this->assertAuthenticatedAs($student);
    }

    #[DataProvider('missingEmails')]
    public function test_new_user_without_email_sees_message(array $email): void
    {
        $this->loginAs(['identifier' => 'guest-1', 'chineseName' => '王小明'] + $email)
            ->assertRedirect(route('portal.index'))
            ->assertSessionHas('status', 'Portal 沒有提供電子信箱，無法建立帳號，請聯絡網管。');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_retry_after_failed_login_returns_to_original_page(): void
    {
        $this->get(route('portal.index'), ['Referer' => route('record.index')]);
        $this->fakePortal($this->profile());
        $this->get('/portal/callback?code=code&state=expired')->assertRedirect(route('portal.index'));
        $this->get(route('portal.index'))->assertOk();

        $this->loginAs($this->profile())->assertRedirect(route('record.index'));

        $this->assertAuthenticated();
    }

    /** @return array<string, array{string}> */
    public static function unusablePreviousPages(): array
    {
        return [
            'portal site'    => ['https://portal.ncu.edu.tw/'],
            'lookalike host' => ['http://localhost.evil.test/'],
            'callback'       => ['http://localhost/portal/callback?code=1&state=2'],
            'login page'     => ['http://localhost/portal'],
        ];
    }

    #[DataProvider('unusablePreviousPages')]
    public function test_login_goes_home_when_previous_page_is_not_usable(string $previous): void
    {
        $this->get(route('portal.index'), ['Referer' => $previous])->assertOk();

        $this->loginAs($this->profile())->assertRedirect(route('index'));
    }

    /** 在 Portal 按拒絕時，網址帶 error 而沒有 code */
    public function test_denied_authorization_returns_to_login_page(): void
    {
        $this->fakePortalResponses(new Response(400, [], '{"error":"invalid_request"}'));

        $this->withSession(['state' => 'valid-state'])
            ->get('/portal/callback?error=access_denied&state=valid-state')
            ->assertRedirect(route('portal.index'))
            ->assertSessionHas('status', '尚未完成 Portal 授權，請重新登入。');

        $this->assertGuest();
    }

    public function test_portal_failure_returns_to_login_page_and_is_reported(): void
    {
        Exceptions::fake();
        $this->fakePortalResponses(new Response(503, [], 'maintenance'));

        $this->withSession(['state' => 'valid-state'])
            ->get('/portal/callback?code=code&state=valid-state')
            ->assertRedirect(route('portal.index'))
            ->assertSessionHas('status', 'Portal 暫時無法使用，請稍後再試。');

        $this->assertGuest();
        Exceptions::assertReported(ServerException::class);
    }

    /** @return array<string, array{string, string}> token 端點與使用者資料端點的回應內容 */
    public static function malformedPortalResponses(): array
    {
        $token = '{"access_token":"token"}';

        return [
            'token is a web page'       => ['<html>maintenance</html>', '{}'],
            'token is missing'          => ['{"error":"server_error"}', '{}'],
            'profile is a web page'     => [$token, '<html>maintenance</html>'],
            'profile without identifier' => [$token, '{"chineseName":"王小明","email":"guest@example.com"}'],
            'profile with empty identifier' => [$token, '{"identifier":"","email":"guest@example.com"}'],
        ];
    }

    /** Portal 回 200 但內容不對時，不能出現 500，也不能登入或建立帳號 */
    #[DataProvider('malformedPortalResponses')]
    public function test_malformed_portal_response_returns_to_login_page_and_is_reported(string $token, string $profile): void
    {
        Exceptions::fake();
        $this->fakePortalResponses(new Response(200, [], $token), new Response(200, [], $profile));

        $this->withSession(['state' => 'valid-state'])
            ->get('/portal/callback?code=code&state=valid-state')
            ->assertRedirect(route('portal.index'))
            ->assertSessionHas('status', 'Portal 暫時無法使用，請稍後再試。');

        $this->assertGuest();
        $this->assertSame(0, User::count());
        Exceptions::assertReported(\UnexpectedValueException::class);
    }

    public function test_login_log_only_contains_user_id(): void
    {
        Log::spy();

        $this->loginAs($this->profile(['studentId' => '110000001']));

        Log::shouldHaveReceived('info')->once()->with('User login', ['user_id' => User::firstOrFail()->id]);
    }
}
