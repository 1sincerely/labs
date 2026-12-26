<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\Queue;
final class Jobs
{
    public static function make(string $type, array $payload): array
    {
        return ['id'=>bin2hex(random_bytes(8)), 'type'=>$type, 'payload'=>$payload,
            'attempts'=>0, 'created_at'=>date(DATE_ATOM)];
    }
    public static function dispatch(array $job): ?string
    {
        if (config('debug') && ($_SERVER['HTTP_X_QUEUE_MODE'] ?? '') === 'sync') {
            self::run($job);
            return $job['id'];
        }
        try {
            Queue::push($job);
            return $job['id'];
        } catch (\Throwable $e) {
            error_log('Очередь недоступна: '.$e->getMessage());
            return null;
        }
    }
    public static function run(array $job): void
    {
        $handlers = ['notification'=>NotificationJob::class, 'report'=>ReportJob::class, 'demo'=>DemoJob::class, 'search_index'=>SearchIndexJob::class, 'events_export'=>EventsExportJob::class, 'ai_summary'=>AiSummaryJob::class];
        $handler = $handlers[$job['type']] ?? throw new \RuntimeException('Неизвестный тип задачи');
        (new $handler())->handle($job['payload'], $job['id'], (int)$job['attempts'] + 1);
    }
    public static function pause(float $seconds): void
    {
        $until = microtime(true) + max(0, $seconds);
        while (($left = $until - microtime(true)) > 0) usleep((int)min(100000, $left * 1000000));
    }
}
