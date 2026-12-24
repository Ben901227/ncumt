<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('portal_identifier')->nullable()->unique()->after('student_id')->comment('Portal 帳號識別碼');
            // 加密後每次的密文都不同，唯一索引沒有意義，長度也會超過 varchar(255)
            $table->dropUnique('users_personal_id_unique');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('personal_id')->nullable()->comment('身分證字號（加密）')->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('personal_id')->nullable()->comment('身分證字號')->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('personal_id', 'users_personal_id_unique');
            $table->dropUnique('users_portal_identifier_unique');
            $table->dropColumn('portal_identifier');
        });
    }
};
