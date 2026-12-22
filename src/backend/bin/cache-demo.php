<?php
require __DIR__.'/bootstrap.php';
use App\Core\Cache;
Cache::delete('demo:slow');
for ($i = 1; $i <= 3; $i++) {
    $loaded = false;
    $start = hrtime(true);
    $value = Cache::remember('demo:slow', 60, function () use (&$loaded) {
        $loaded = true;
        sleep(1);
        return ['message' => 'Данные получены'];
    });
    $status = Cache::redis() === null ? 'BYPASS' : ($loaded ? 'MISS' : 'HIT');
    printf("%d: %s, %.3f с, %s\n", $i, $status, (hrtime(true)-$start)/1e9, $value['message']);
}
