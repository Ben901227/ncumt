<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class UserPolicy
{
    use HandlesAuthorization;

    /**
     * 本人或網管才能編輯個人資料（與使用者列表只對網管顯示編輯按鈕一致）
     */
    public function update(User $actor, User $user): bool
    {
        return $actor->id === $user->id || (int) $actor->role === Role::WEB_ADMIN->value;
    }

    /**
     * 只有網管可以變更角色，非網管的本人也不能改自己的角色
     */
    public function updateRole(User $actor, User $user): bool
    {
        return (int) $actor->role === Role::WEB_ADMIN->value;
    }
}
