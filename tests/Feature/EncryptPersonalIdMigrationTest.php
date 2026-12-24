<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesUsers;
use Tests\TestCase;

class EncryptPersonalIdMigrationTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private function migration(): object
    {
        $files = glob(database_path('migrations/*_encrypt_personal_id_in_users_table.php'));
        $this->assertCount(1, $files);

        return require $files[0];
    }

    public function test_existing_plaintext_is_encrypted_and_can_be_rolled_back(): void
    {
        $user = $this->createUser();
        $withoutId = $this->createUser();
        DB::table('users')->where('id', $user->id)->update(['personal_id' => 'A123456789']);

        $this->migration()->up();

        $stored = DB::table('users')->where('id', $user->id)->value('personal_id');
        $this->assertStringNotContainsString('A123456789', $stored);
        $this->assertSame('A123456789', $user->fresh()->personal_id);
        $this->assertNull($withoutId->fresh()->personal_id);

        // 中斷後重跑不能重複加密
        $this->migration()->up();
        $this->assertSame('A123456789', $user->fresh()->personal_id);

        $this->migration()->down();
        $this->assertSame('A123456789', DB::table('users')->where('id', $user->id)->value('personal_id'));
    }
}
