<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * 加密既有的身分證字號。與欄位異動分開，中斷後可以直接重跑。
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->eachPersonalId(function (string $value): string {
            return $this->decrypt($value) === null ? Crypt::encryptString($value) : $value;
        });
    }

    public function down(): void
    {
        $this->eachPersonalId(function (string $value): string {
            return $this->decrypt($value) ?? $value;
        });
    }

    private function eachPersonalId(callable $convert): void
    {
        DB::table('users')->select('id', 'personal_id')->whereNotNull('personal_id')
            ->chunkById(200, function ($users) use ($convert) {
                foreach ($users as $user) {
                    DB::table('users')->where('id', $user->id)
                        ->update(['personal_id' => $convert($user->personal_id)]);
                }
            });
    }

    /** 不是密文時回傳 null */
    private function decrypt(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException $e) {
            return null;
        }
    }
};
