<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesUsers;
use Tests\TestCase;

/** 會改變資料表結構，不能包在 RefreshDatabase 的 transaction 內 */
class PortalIdentifierMigrationTest extends TestCase
{
    use CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate:fresh');
    }

    protected function tearDown(): void
    {
        // 讓下一個測試類別重建資料庫
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_24_100000_add_portal_identifier_and_widen_personal_id_in_users_table.php');
    }

    private function hasIndex(string $name): bool
    {
        return DB::select('SHOW INDEX FROM users WHERE Key_name = ?', [$name]) !== [];
    }

    private function assertUpgraded(): void
    {
        $this->assertTrue($this->hasIndex('users_portal_identifier_unique'));
        $this->assertFalse($this->hasIndex('users_personal_id_unique'));
        $this->assertSame('text', DB::select("SHOW COLUMNS FROM users LIKE 'personal_id'")[0]->Type);
    }

    public function test_rollback_and_migrate_again(): void
    {
        $this->assertUpgraded();

        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('users', 'portal_identifier'));
        $this->assertTrue($this->hasIndex('users_personal_id_unique'));

        $this->migration()->up();
        $this->assertUpgraded();
    }

    public function test_can_be_rerun_after_stopping_halfway(): void
    {
        $this->migration()->up();
        $this->assertUpgraded();

        // 只新增了欄位就中斷
        DB::statement('ALTER TABLE users DROP INDEX users_portal_identifier_unique');
        $this->migration()->up();
        $this->assertUpgraded();
    }

    public function test_works_when_personal_id_index_does_not_exist(): void
    {
        $this->migration()->down();
        DB::statement('ALTER TABLE users DROP INDEX users_personal_id_unique');

        $this->migration()->up();

        $this->assertUpgraded();
    }

    /** 加密後允許重複，rollback 不能因此停在一半 */
    public function test_rollback_finishes_when_personal_ids_are_duplicated(): void
    {
        foreach ([1, 2] as $ignored) {
            DB::table('users')->where('id', $this->createUser()->id)->update(['personal_id' => 'A123456789']);
        }

        $this->migration()->down();

        $this->assertFalse(Schema::hasColumn('users', 'portal_identifier'));
        $this->assertFalse($this->hasIndex('users_personal_id_unique'));
        $this->assertSame(2, DB::table('users')->where('personal_id', 'A123456789')->count());
    }
}
