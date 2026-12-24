<?php

namespace App\Logging;

use Illuminate\Support\Facades\Log;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;

class DiscordLogger
{
    public function __invoke(array $config)
    {
        $webhookUrl = $config['webhook_url'];

        $logger = new Logger('discord');
        $logger->pushHandler(new DiscordHandler($webhookUrl));

        return $logger;
    }
}

class DiscordHandler extends AbstractProcessingHandler
{
    private $webhookUrl;

    public function __construct($webhookUrl, int|string|Level $level = Level::Error, bool $bubble = true)
    {
        parent::__construct($level, $bubble);
        $this->webhookUrl = $webhookUrl;
    }

    protected function write(LogRecord $record): void
    {
        if (empty($this->webhookUrl)) {
            return;
        }

        $message = "**Error: **". $record->message;

        // 提取上下文中的信息
        $context = $record->context;
        $file = $context['file'] ?? 'Unknown file';
        $line = $context['line'] ?? 'Unknown line';
        $code = $context['code'] ?? 'Unknown code';
        $appFrame = $context['app_frame'] ?? 'Unknown';

        $message .= sprintf(
            "\n**File:** %s\n**Line:** %d\n**Code:** %s\n**App:** %s\n\n",
            $file,
            $line,
            $this->convertObjectToString($code),
            $appFrame
        );

        // 準備發送的 Discord 消息
        $payload = [
            'content' => $message,
        ];

        // 發送 HTTP 請求到 Discord
        try {
            $client = new \GuzzleHttp\Client(['connect_timeout' => 2, 'timeout' => 3]);
            $client->post($this->webhookUrl, [
                'json' => $payload,
            ]);
        } catch (\Throwable $e) {
            // 通知失敗不能影響原本的錯誤處理。例外訊息含 webhook 網址，只記類型
            Log::warning('Discord 通知傳送失敗', ['exception' => get_class($e)]);
        }
    }

    private function convertObjectToString($object): string
    {
        if (is_object($object)) {
            return method_exists($object, '__toString') ? (string) $object : get_class($object);
        }
        return $object;
    }
}
