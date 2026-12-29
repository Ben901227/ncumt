<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\CourseRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesUsers;
use Tests\TestCase;

/** 網址帶不存在的編號或已移除的頁面時顯示找不到，不能出現 500 */
class MissingPageTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    /** @return array<string, array{string, string}> */
    public static function missingItems(): array
    {
        return [
            'course edit'     => ['get', 'course.edit'],
            'course update'   => ['put', 'course.update'],
            'post edit'       => ['get', 'post.edit'],
            'post update'     => ['put', 'post.update'],
            'calendar edit'   => ['get', 'calendar.edit'],
            'calendar update' => ['put', 'calendar.update'],
        ];
    }

    #[DataProvider('missingItems')]
    public function test_missing_item_returns_404(string $method, string $route): void
    {
        $this->actingAs($this->createUser(Role::DESIGN))->$method(route($route, 999))->assertNotFound();
    }

    public function test_registering_for_missing_course_leaves_no_record(): void
    {
        Mail::fake();

        $this->actingAs($this->createUser())->post(route('course.register', 999))->assertNotFound();

        $this->assertSame(0, CourseRecord::count());
        Mail::assertNothingOutgoing();
    }

    /** @return array<string, array{string}> */
    public static function removedPages(): array
    {
        return ['post detail' => ['/post/1'], 'equipment by name' => ['/equipment/rope']];
    }

    /** 這些頁面從來沒有完成，也沒有任何連結；要落到網站的找不到頁面 */
    #[DataProvider('removedPages')]
    public function test_unfinished_page_shows_not_found_page(string $url): void
    {
        $this->actingAs($this->createUser(Role::DESIGN))->get($url)->assertNotFound()->assertViewIs('404');
    }

    public function test_every_route_points_to_an_existing_method(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $action = $route->getActionName();
            if (str_starts_with($action, 'App\\') && str_contains($action, '@')) {
                $this->assertTrue(method_exists(...explode('@', $action)), "{$route->uri()} → $action");
            }
        }
    }
}
