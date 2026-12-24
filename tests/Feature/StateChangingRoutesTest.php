<?php

namespace Tests\Feature;

use App\Enums\EquipmentStatus;
use App\Enums\Role;
use App\Http\Livewire\CourseVideo\Page as CourseVideoPage;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Course;
use App\Models\Equipment;
use App\Models\Event;
use App\Models\Record;
use App\Models\Rental;
use App\Models\RentalEquipment;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesUsers;
use Tests\TestCase;

/** 會改變資料的動作不能用 GET 觸發，且必須帶 CSRF token */
class StateChangingRoutesTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private function createEvent(): Event
    {
        $event = new Event();
        $event->forceFill([
            'title' => '例會', 'category' => 3, 'start' => '2026-01-01 19:00', 'end' => '2026-01-01 21:00',
        ])->save();

        return $event;
    }

    private function createCourse(array $attributes = []): Course
    {
        $course = new Course();
        $course->forceFill($attributes + [
            'title' => '繩結', 'description' => '簡介', 'speaker' => '講者', 'location' => '社辦', 'image' => 'x.png',
            'start_date' => now()->addDay(), 'end_date' => now()->addDay()->addHour(),
        ])->save();

        return $course;
    }

    private function createRecord(): Record
    {
        $record = new Record();
        $record->forceFill([
            'name' => '玉山', 'description' => '簡介', 'category' => 1, 'image' => 'x.png', 'content' => '內容',
            'start_date' => '2026-01-01', 'end_date' => '2026-01-02',
        ])->save();

        return $record;
    }

    private function createRental(User $renter): Rental
    {
        $equipment = new Equipment();
        $equipment->forceFill([
            'category' => '大背包', 'description' => '背包', 'member_price' => 10, 'normal_price' => 20,
            'status' => EquipmentStatus::BORROWED->value,
        ])->save();
        $rental = new Rental();
        $rental->forceFill(['user_id' => $renter->id, 'rental_amount' => 10, 'rental_date' => '2026-01-01'])->save();
        (new RentalEquipment())->forceFill(['equipment_id' => $equipment->id, 'rental_id' => $rental->id])->save();

        return $rental;
    }

    /** Laravel 在測試中會略過 CSRF 檢查，這裡強制啟用 */
    private function enableCsrf(): void
    {
        $this->app->instance(VerifyCsrfToken::class, new class($this->app, $this->app->make(Encrypter::class)) extends VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public static function deletions(): array
    {
        return [
            'calendar' => ['createEvent', 'calendar.delete'],
            'course' => ['createCourse', 'course.destroy'],
            'record' => ['createRecord', 'record.delete'],
        ];
    }

    #[DataProvider('deletions')]
    public function test_get_does_not_delete(string $create, string $route): void
    {
        $model = $this->$create();

        $this->actingAs($this->createUser(Role::WEB_ADMIN))->get(route($route, $model->id));

        $this->assertNotNull($model->fresh());
    }

    #[DataProvider('deletions')]
    public function test_delete_without_csrf_token_is_rejected(string $create, string $route): void
    {
        $model = $this->$create();
        $this->enableCsrf();

        $this->actingAs($this->createUser(Role::WEB_ADMIN))->delete(route($route, $model->id))->assertStatus(419);

        $this->assertNotNull($model->fresh());
    }

    /** 瀏覽器會用 Sec-Fetch-Site 標示請求來源，只有同源可以不帶 token */
    #[DataProvider('foreignSites')]
    public function test_request_from_another_site_without_csrf_token_is_rejected(string $site): void
    {
        $event = $this->createEvent();
        $this->enableCsrf();

        $this->actingAs($this->createUser(Role::WEB_ADMIN))
            ->withHeader('Sec-Fetch-Site', $site)
            ->delete(route('calendar.delete', $event->id))
            ->assertStatus(419);

        $this->assertNotNull($event->fresh());
    }

    public static function foreignSites(): array
    {
        return ['cross-site' => ['cross-site'], 'same-site' => ['same-site'], 'none' => ['none']];
    }

    #[DataProvider('deletions')]
    public function test_officer_can_delete_with_csrf_token(string $create, string $route): void
    {
        $model = $this->$create();
        $this->enableCsrf();

        $this->actingAs($this->createUser(Role::WEB_ADMIN))
            ->withSession(['_token' => 'token'])
            ->post(route($route, $model->id), ['_token' => 'token', '_method' => 'DELETE'])
            ->assertRedirect();

        $this->assertNull($model->fresh());
    }

    #[DataProvider('deletions')]
    public function test_member_cannot_delete(string $create, string $route): void
    {
        $model = $this->$create();

        $this->actingAs($this->createUser())->delete(route($route, $model->id))
            ->assertRedirect(route('portal.index'));

        $this->assertNotNull($model->fresh());
    }

    public function test_get_does_not_return_rental(): void
    {
        $renter = $this->createUser();
        $rental = $this->createRental($renter);

        $this->actingAs($renter)->get(route('rental.returnPersonalRental', $rental->id));

        $this->assertNull($rental->fresh()->actual_return_date);
    }

    public function test_returning_rental_without_csrf_token_is_rejected(): void
    {
        $renter = $this->createUser();
        $rental = $this->createRental($renter);
        $this->enableCsrf();

        $this->actingAs($renter)->post(route('rental.returnPersonalRental', $rental->id))->assertStatus(419);

        $this->assertNull($rental->fresh()->actual_return_date);
    }

    public function test_get_does_not_log_out(): void
    {
        $this->actingAs($this->createUser())->get(route('portal.logout'));

        $this->assertAuthenticated();
    }

    public function test_logout_without_csrf_token_is_rejected(): void
    {
        $this->enableCsrf();

        $this->actingAs($this->createUser())->post(route('portal.logout'))->assertStatus(419);

        $this->assertAuthenticated();
    }

    public function test_logout_invalidates_session_and_regenerates_csrf_token(): void
    {
        $this->actingAs($this->createUser())
            ->withSession(['_token' => 'old-token', 'private' => 'data']);
        $oldSessionId = session()->getId();

        $this->from('/faq')->post(route('portal.logout'))
            ->assertRedirect('/faq')
            ->assertSessionMissing('private');

        $this->assertGuest();
        $this->assertNotSame($oldSessionId, session()->getId());
        $this->assertNotEmpty(session()->token());
        $this->assertNotSame('old-token', session()->token());
    }

    /** 畫面上要有對應的表單，且不再有 GET 連結 */
    private function assertHasForm(string $html, string $url, ?string $method = null): void
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($dom);
        $forms = $xpath->query("//form[@action='$url' and translate(@method, 'post', 'POST')='POST']");

        $this->assertSame(1, $forms->length, "找不到送往 $url 的表單");
        $this->assertSame(1, $xpath->query(".//input[@name='_token']", $forms->item(0))->length);
        if ($method) {
            $this->assertSame(1, $xpath->query(".//input[@name='_method' and @value='$method']", $forms->item(0))->length);
        }
        $this->assertSame(0, $xpath->query("//a[@href='$url']")->length);
        $this->assertStringNotContainsString("window.location='$url'", $html);
    }

    public function test_calendar_edit_page_submits_delete_form(): void
    {
        $event = $this->createEvent();

        $html = $this->actingAs($this->createUser(Role::WEB_ADMIN))
            ->get(route('calendar.edit', $event->id))->assertOk()->getContent();

        $this->assertHasForm($html, route('calendar.delete', $event->id), 'DELETE');
    }

    public function test_course_register_page_submits_delete_form_after_confirmation(): void
    {
        $course = $this->createCourse();

        $html = $this->actingAs($this->createUser(Role::WEB_ADMIN))
            ->get(route('course.showRegister'))->assertOk()->getContent();

        $this->assertHasForm($html, route('course.destroy', $course->id), 'DELETE');
        $this->assertStringContainsString('if (confirmDeleteCourse())', $html);
    }

    public function test_course_video_list_submits_delete_form_after_confirmation(): void
    {
        $course = $this->createCourse(['videoURL' => 'https://example.com/v']);
        $this->actingAs($this->createUser(Role::WEB_ADMIN));

        $html = Livewire::test(CourseVideoPage::class)->html();

        $this->assertHasForm($html, route('course.destroy', $course->id), 'DELETE');
        $this->assertStringContainsString('if (confirmDeleteCourse())', $html);
    }

    public function test_rental_list_submits_return_form(): void
    {
        $renter = $this->createUser();
        $rental = $this->createRental($renter);

        $html = $this->actingAs($renter)
            ->get(route('rental.personalRentalRecord'))->assertOk()->getContent();

        $this->assertHasForm($html, route('rental.returnPersonalRental', $rental->id));
    }

    public function test_navbar_submits_logout_form(): void
    {
        $html = $this->actingAs($this->createUser())->get(route('faq.index'))->assertOk()->getContent();

        $this->assertHasForm($html, route('portal.logout'));
        $this->assertStringNotContainsString('href="/portal/logout"', $html);
    }
}
