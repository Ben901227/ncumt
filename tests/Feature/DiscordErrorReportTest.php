<?php

namespace Tests\Feature;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Tests\TestCase;

class DiscordErrorReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_query_values_are_not_sent_to_discord(): void
    {
        $handler = new TestHandler();
        config(['logging.channels.discord' => [
            'driver' => 'custom',
            'via'    => fn () => new Logger('discord', [$handler]),
        ]]);

        try {
            DB::table('users')->insert(['no_such_column' => 'A123456789', 'phone' => '0912345678']);
            $this->fail('應該要發生資料庫錯誤');
        } catch (QueryException $e) {
            $this->app->make(ExceptionHandler::class)->report($e);
        }

        $this->assertCount(1, $handler->getRecords());
        $record = $handler->getRecords()[0];
        $sent = (new LineFormatter())->format($record);
        $this->assertStringNotContainsString('A123456789', $sent);
        $this->assertStringNotContainsString('0912345678', $sent);
        $this->assertStringContainsString('QueryException', $record['message']);
    }

    /** Discord 連不上時，不能蓋掉原本的錯誤，也不能把 webhook 網址寫進 log */
    public function test_unreachable_discord_does_not_throw_or_leak_webhook(): void
    {
        $log = new TestHandler();
        config([
            'logging.default'                      => 'capture',
            'logging.channels.capture'             => ['driver' => 'custom', 'via' => fn () => new Logger('capture', [$log])],
            'logging.channels.discord.webhook_url' => 'http://127.0.0.1:1/webhook-token',
        ]);

        $this->app->make(ExceptionHandler::class)->report(new \RuntimeException('原本的錯誤'));

        $this->assertTrue($log->hasErrorThatContains('原本的錯誤'));
        $this->assertTrue($log->hasWarningThatContains('Discord 通知傳送失敗'));
        foreach ($log->getRecords() as $record) {
            $this->assertStringNotContainsString('webhook-token', (new LineFormatter())->format($record));
        }
    }
}
