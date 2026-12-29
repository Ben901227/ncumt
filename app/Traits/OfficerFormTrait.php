<?php

namespace App\Traits;

use Illuminate\Http\Request;

trait OfficerFormTrait
{
    /** datetime-local 欄位送出的格式；編輯頁沒改日期時瀏覽器會帶上秒數 */
    protected const DATE_TIME = 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d H:i,Y-m-d H:i:s';

    /**
     * 驗證幹部表單，錯誤訊息用欄位的中文名稱組成
     *
     * @param array<string, mixed> $rules
     * @param array<string, string> $names 欄位的中文名稱
     * @param array<string, string> $messages 個別欄位的訊息，優先於共用訊息
     */
    protected function validateForm(Request $request, array $rules, array $names, array $messages = []): void
    {
        $request->validate($rules, $messages + [
            'required'    => '請輸入:attribute',
            'string'      => ':attribute格式不正確',
            'date_format' => ':attribute格式不正確',
            'max'         => ':attribute不能超過 :max 個字',
            'in'          => '請選擇:attribute',
        ], $names);
    }
}
