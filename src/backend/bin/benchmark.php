<?php
require __DIR__.'/bootstrap.php';
$options = getopt('', ['url:', 'n:', 'concurrency:']);
$base = rtrim($options['url'] ?? 'http://127.0.0.1:8000', '/');
$n = max(10, min(200, (int)($options['n'] ?? 30)));
$concurrency = max(1, min(8, (int)($options['concurrency'] ?? 4)));
function request(string $path, string $token = '', bool $off = false, ?array $body = null): array
{
    global $base;
    $headers = ['Content-Type: application/json'];
    if ($token) $headers[] = 'Authorization: Bearer '.$token;
    if ($off) $headers[] = 'X-Cache-Mode: off';
    $ch = curl_init($base.$path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>$headers, CURLOPT_TIMEOUT=>60]);
    if ($body !== null) curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($body)]);
    $cache = '';
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, function($ch, $line) use (&$cache) {
        if (stripos($line, 'X-Cache:') === 0) $cache = trim(substr($line, 8));
        return strlen($line);
    });
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($code !== 200 || $raw === false) throw new RuntimeException('HTTP '.$code.' '.$path.' '.curl_error($ch));
    $ms = curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000;
    curl_close($ch);
    return ['ms'=>$ms, 'cache'=>$cache, 'body'=>json_decode($raw, true)];
}
function parallelRps(string $path, string $token, bool $off): float
{
    global $base, $n, $concurrency;
    $start = hrtime(true); $done = 0;
    while ($done < $n) {
        $multi = curl_multi_init(); $handles = [];
        for ($i=0; $i<min($concurrency, $n-$done); $i++) {
            $ch = curl_init($base.$path);
            $headers = ['Authorization: Bearer '.$token];
            if ($off) $headers[] = 'X-Cache-Mode: off';
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>$headers, CURLOPT_TIMEOUT=>60]);
            curl_multi_add_handle($multi, $ch); $handles[] = $ch;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) curl_multi_select($multi, 0.1);
        } while ($running && $status === CURLM_OK);
        foreach ($handles as $ch) {
            if (curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200 || curl_errno($ch)) throw new RuntimeException('Ошибка параллельного запроса');
            curl_multi_remove_handle($multi, $ch); curl_close($ch); $done++;
        }
        curl_multi_close($multi);
    }
    return $n / ((hrtime(true)-$start)/1e9);
}
$login = request('/api/auth/login', '', false, ['email'=>'admin@example.test','password'=>'123456']);
$token = $login['body']['token'];
$scenarios = [
    'Меню'=>'/api/dishes',
    'Карточка заказа'=>'/api/orders/6',
    'Последние 100'=>'/api/orders?limit=100',
    'Поиск по клиенту'=>'/api/orders?q='.rawurlencode('Иван').'&limit=100',
    'Статистика'=>'/api/stats',
    'Готовые заказы'=>'/api/orders?status=ready&limit=100',
    'Заказы по сумме'=>'/api/orders?sort=-total&limit=100',
];
$result = ['orders'=>(int)\App\Core\Database::connection()->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'requests'=>$n, 'concurrency'=>$concurrency, 'php'=>PHP_VERSION, 'rows'=>[]];
foreach ($scenarios as $label=>$path) {
    \App\Core\Cache::clear();
    $first = request($path, $token);
    $row = ['scenario'=>$label,'path'=>$path,'cold_ms'=>$first['ms'],'cold_status'=>$first['cache']];
    foreach (['off'=>true, 'warm'=>false] as $mode=>$off) {
        $times = []; $statuses = [];
        for ($i=0; $i<$n; $i++) {
            $response = request($path, $token, $off);
            $times[] = $response['ms']; $statuses[] = $response['cache'];
        }
        sort($times);
        $row[$mode] = ['mean_ms'=>array_sum($times)/$n, 'p95_ms'=>$times[(int)ceil(.95*$n)-1],
            'rps'=>parallelRps($path, $token, $off), 'statuses'=>array_values(array_unique($statuses))];
    }
    $row['speedup'] = $row['off']['mean_ms']/$row['warm']['mean_ms'];
    $result['rows'][] = $row;
    fwrite(STDERR, $label.': '.$row['cold_status'].' / '.implode(',', $row['warm']['statuses'])."\n");
}
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";
