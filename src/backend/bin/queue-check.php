<?php
require __DIR__.'/bootstrap.php';
use App\Core\Queue;
use App\Jobs\Jobs;
try {
    $queue = 'check-'.bin2hex(random_bytes(4));
    $job = Jobs::make('demo', ['seconds'=>0]);
    Queue::push($job,$queue);
    echo json_encode(Queue::stats($queue))."\n";
    [$received,$raw] = Queue::reserve($queue,1);
    if ($received['id'] !== $job['id']) throw new RuntimeException('Нарушен порядок очереди');
    echo json_encode(Queue::stats($queue))."\n";
    Queue::ack($raw,$queue);
    $stats = Queue::stats($queue);
    if ($stats['waiting'] || $stats['processing']) throw new RuntimeException('Подтверждение не выполнено');
    echo json_encode($stats)."\nОчередь работает.\n";
} catch (Throwable $e) { fwrite(STDERR, 'Очередь недоступна: '.$e->getMessage()."\n"); exit(1); }
