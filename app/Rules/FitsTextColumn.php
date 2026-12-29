<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** MySQL 的 text 欄位以 bytes 計算上限，中文每字 3 bytes，不能用 max 規則的字數判斷 */
class FitsTextColumn implements ValidationRule
{
    private const MAX_BYTES = 65535;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strlen($value) > self::MAX_BYTES) {
            $fail(':attribute過長，請縮短後再儲存');
        }
    }
}
