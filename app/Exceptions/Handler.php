<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;
use Illuminate\Support\Facades\Log;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });

    }

    public function report(Throwable $e)
    {
        parent::report($e);

        // 將錯誤記錄到 Discord。只傳類型與位置，錯誤訊息可能含個資（例如 SQL 的實際值），完整內容看 laravel.log
        if ($this->shouldReport($e)) {
            Log::channel('discord')->error(get_class($e), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'code' => $e->getCode(),
                'app_frame' => $this->appFrame($e),
            ]);
        }
    }

    /**
     * 最接近錯誤的專案程式位置，資料庫錯誤的 file/line 會落在 vendor 內
     */
    private function appFrame(Throwable $e): ?string
    {
        foreach ($e->getTrace() as $frame) {
            if (isset($frame['file']) && str_starts_with($frame['file'], app_path())) {
                return $frame['file'] . ':' . $frame['line'];
            }
        }

        return null;
    }

}


