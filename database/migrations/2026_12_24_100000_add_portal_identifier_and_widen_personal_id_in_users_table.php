<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL 的 DDL 不能放在 transaction 內還原，每一步都先檢查現況，中斷後才能直接重跑。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'portal_identifier')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('portal_identifier')->nullable()->after('student_id')->comment('Portal 帳號識別碼');
            });
        }

        if (!$this->hasIndex('users_portal_identifier_unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('portal_identifier', 'users_portal_identifier_unique');
            });
        }

        // 加密後每次的密文都不同，唯一索引沒有意義，長度也會超過 varchar(255)
        if ($this->hasIndex('users_personal_id_unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_personal_id_unique');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->text('personal_id')->nullable()->comment('身分證字號（加密）')->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('personal_id')->nullable()->comment('身分證字號')->change();
        });

        // 加密期間無法檢查重複。若已有重複值就不加回唯一索引，避免 rollback 停在一半
        if (!$this->hasIndex('users_personal_id_unique') && !$this->hasDuplicatePersonalId()) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('personal_id', 'users_personal_id_unique');
            });
        }

        // 索引會隨欄位一起移除
        if (Schema::hasColumn('users', 'portal_identifier')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('portal_identifier');
            });
        }
    }

    private function hasIndex(string $name): bool
    {
        return DB::select('SHOW INDEX FROM users WHERE Key_name = ?', [$name]) !== [];
    }

    private function hasDuplicatePersonalId(): bool
    {
        return DB::table('users')->whereNotNull('personal_id')
            ->groupBy('personal_id')->havingRaw('COUNT(*) > 1')->select('personal_id')->first() !== null;
    }
};
