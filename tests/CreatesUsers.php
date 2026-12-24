<?php

namespace Tests;

use App\Enums\Role;
use App\Models\User;

trait CreatesUsers
{
    private function createUser(Role $role = Role::MEMBER): User
    {
        $user = new User();
        $user->forceFill([
            'name_zh' => '測試',
            'name_en' => 'Test',
            'email'   => uniqid('user', true) . '@example.com',
            'role'    => $role->value,
        ])->save();

        return $user;
    }
}
