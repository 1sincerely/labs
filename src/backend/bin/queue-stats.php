<?php
require __DIR__.'/bootstrap.php';
$options = getopt('', ['queue:', 'dead']);
$queue = $options['queue'] ?? 'default';
try {
    echo json_encode(\App\Core\Queue::stats($queue), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
    if (isset($options['dead'])) foreach (\App\Core\Queue::redis()->lRange(\App\Core\Queue::key($queue, ':dead'),0,-1) as $raw) echo $raw."\n";
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage()."\n"); exit(1); }
