<?php

namespace Tests\Feature;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesUsers;
use Tests\TestCase;

class UserRoleUpdateTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    public function test_officer_cannot_promote_self_to_web_admin(): void
    {
        $officer = $this->createUser(Role::DESIGN);

        $this->actingAs($officer)
            ->post(route('user.updateRole', $officer->id), ['role' => Role::WEB_ADMIN->value])
            ->assertForbidden();

        $this->assertEquals(Role::DESIGN->value, $officer->fresh()->role);
    }

    public function test_officer_cannot_change_another_users_role(): void
    {
        $member = $this->createUser();

        $this->actingAs($this->createUser(Role::CLUB_LEADER))
            ->post(route('user.updateRole', $member->id), ['role' => Role::DESIGN->value])
            ->assertForbidden();

        $this->assertEquals(Role::MEMBER->value, $member->fresh()->role);
    }

    public function test_web_admin_can_change_role(): void
    {
        $member = $this->createUser();

        $this->actingAs($this->createUser(Role::WEB_ADMIN))
            ->post(route('user.updateRole', $member->id), ['role' => (string) Role::DESIGN->value])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('user.list', ['page' => 1]));

        $this->assertEquals(Role::DESIGN->value, $member->fresh()->role);
    }

    /** 不存在的角色會讓使用者列表的 Role::from() 出錯 */
    public function test_unknown_role_is_rejected(): void
    {
        $member = $this->createUser();

        $this->actingAs($this->createUser(Role::WEB_ADMIN))
            ->post(route('user.updateRole', $member->id), ['role' => 999])
            ->assertSessionHasErrors('role');

        $this->assertEquals(Role::MEMBER->value, $member->fresh()->role);
    }
}
