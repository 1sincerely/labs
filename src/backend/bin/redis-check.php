<?php
require __DIR__.'/bootstrap.php';
$redis = \App\Core\Cache::redis();
if (!$redis) { fwrite(STDERR, "Redis недоступен, приложение работает без кеша.\n"); exit(1); }
$info = $redis->info('server');
echo 'Redis отвечает: PONG, версия '.$info['redis_version']."\n";
