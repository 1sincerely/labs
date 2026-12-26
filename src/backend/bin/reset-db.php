<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit;
if(!defined('BASE_PATH')) define('BASE_PATH',dirname(__DIR__));
if(!defined('APP_PATH')) define('APP_PATH',BASE_PATH.'/app');
require_once APP_PATH.'/autoload.php';require_once APP_PATH.'/helpers.php';
if(config('db')['name']!=='restaurant_app' && !str_ends_with(config('db')['name'],'_test')) {
    fwrite(STDERR,"Сброс разрешён для restaurant_app или базы с суффиксом _test.\n");exit(1);
}
try {
    $pdo=\App\Core\Database::connection();
    $pdo->exec('DROP TABLE IF EXISTS restaurant_lab8.events_big');
    // auth_tokens зависит от users, поэтому удаляется перед исходной схемой ЛР8.
    $pdo->exec('DROP TABLE IF EXISTS restaurant_lab8.ai_jobs,restaurant_lab8.events,restaurant_lab8.notifications,restaurant_lab8.report_requests,restaurant_lab8.auth_tokens');
    foreach(['01_schema.sql','02_seed.sql','09_auth.sql','11_async.sql','12_events.sql','13_search.sql','15_ai.sql','16_indexes.sql'] as $file) {
        $sql=file_get_contents(BASE_PATH.'/../database/sql/'.$file);$pdo->exec($sql);
        echo "Выполнен $file\n";
    }
    $stmt=$pdo->prepare('UPDATE users SET password_hash=:hash');
    $stmt->execute(['hash'=>password_hash('123456',PASSWORD_DEFAULT)]);
    $pdo->exec('ALTER TABLE users ALTER COLUMN password_hash SET NOT NULL');
    \App\Core\Cache::clear();
    try { \App\Ai\AiService::clear(); } catch(\Throwable $e) { fwrite(STDERR,"AI-кеш не очищен: Redis недоступен.\n"); }
    try { \App\Core\Queue::clear(); }
    catch (\Throwable $e) { fwrite(STDERR, 'Очередь не очищена: '.$e->getMessage()."\n"); }
    foreach (glob(BASE_PATH.'/storage/reports/*') ?: [] as $file) {
        if (is_file($file) && in_array(pathinfo($file, PATHINFO_EXTENSION), ['csv','tmp'], true)) unlink($file);
    }
    try { if(config('search')['enabled'])\App\Core\Search::reindexAll(); }
    catch (\Throwable $e) { fwrite(STDERR, 'Индекс поиска не обновлён: '.$e->getMessage()."\n"); }
    if(config('clickhouse')['enabled']){
        try {
            \App\Core\ClickHouse::init();
            \App\Core\ClickHouse::execute('TRUNCATE TABLE events');
            \App\Core\ClickHouse::execute('DROP TABLE IF EXISTS events_big');
        } catch(\Throwable $e){fwrite(STDERR,'Аналитическая копия не очищена: '.$e->getMessage()."\n");}
    }
    echo "База подготовлена. Учебный пароль: 123456\n";
} catch(\Throwable $e) {fwrite(STDERR,$e->getMessage()."\n");exit(1);}
