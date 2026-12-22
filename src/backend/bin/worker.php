<?php
require __DIR__.'/bootstrap.php';
use App\Core\Queue;
use App\Core\Database;
use App\Jobs\Jobs;
$options = getopt('', ['queue:', 'until-empty']);
$queue = $options['queue'] ?? 'default';
$untilEmpty = array_key_exists('until-empty', $options);
$running = true;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $stop = function () use (&$running) { $running = false; };
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}
try {
    $pdo = Database::connection();
    $lockName = config('cache')['prefix'].Queue::key($queue);
    $stmt = $pdo->prepare('SELECT pg_try_advisory_lock(hashtextextended(:name,0))');
    $stmt->execute(['name'=>$lockName]);
    if (!$stmt->fetchColumn()) throw new RuntimeException('Для этой очереди уже работает воркер');
    $recovered = Queue::recover($queue);
    echo 'Возвращено в очередь: '.$recovered."\n";
    while ($running) {
        Queue::promote($queue);
        if ($untilEmpty) {
            $stats = Queue::stats($queue);
            if ($stats['waiting'] === 0 && $stats['delayed'] === 0) break;
        }
        try { $reserved = Queue::reserve($queue, 1); }
        catch (RedisException $e) {
            if (!$running) break;
            throw $e;
        }
        if ($reserved === null) continue;
        [$job,$raw] = $reserved;
        $start = microtime(true);
        try {
            Jobs::run($job);
            Queue::ack($raw, $queue);
            printf("%s %s готово за %.3f с\n", $job['id'], $job['type'], microtime(true)-$start);
        } catch (Throwable $e) {
            $dead = Queue::fail($job, $raw, $e->getMessage(), $queue);
            echo $job['id'].' попытка '.($job['attempts']+1).': '.$e->getMessage().($dead ? ' — в мёртвую очередь' : ' — отложен повтор')."\n";
        }
    }
    $pdo->prepare('SELECT pg_advisory_unlock(hashtextextended(:name,0))')->execute(['name'=>$lockName]);
    echo "Воркер остановлен.\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
