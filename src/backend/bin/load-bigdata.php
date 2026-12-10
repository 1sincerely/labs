<?php
require __DIR__.'/bootstrap.php';
if (config('db')['name'] !== 'restaurant_app' && !str_ends_with(config('db')['name'], '_test')) {
    fwrite(STDERR, "Нагрузочные данные разрешены только в учебной базе.\n"); exit(1);
}
$pdo = \App\Core\Database::connection();
$pdo->exec(file_get_contents(BASE_PATH.'/../database/sql/10_bigdata.sql'));
\App\Core\Cache::clear();
echo 'Заказов: '.$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn()."\n";
