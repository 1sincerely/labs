<?php
require __DIR__.'/bootstrap.php';
use App\Core\ClickHouse;
try {
    $r=ClickHouse::query('SELECT version() AS version,1+1 AS result');
    echo 'ClickHouse отвечает: '.$r[0]['version']."\n";
    echo 'SELECT 1 + 1 = '.$r[0]['result']."\n";
    echo ClickHouse::query('SHOW CREATE TABLE events')[0]['statement']."\n";
    ClickHouse::execute('CREATE TABLE IF NOT EXISTS connection_check (id UInt32, label String) ENGINE=MergeTree ORDER BY id');
    try {
        ClickHouse::execute('TRUNCATE TABLE connection_check');
        ClickHouse::insert('connection_check',[['id'=>1,'label'=>'Проверка'],['id'=>2,'label'=>'Связь']]);
        echo 'Тестовая вставка: 2 строки, прочитано '.ClickHouse::query('SELECT count() AS n FROM connection_check')[0]['n']."\n";
    } finally {ClickHouse::execute('DROP TABLE IF EXISTS connection_check');}
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
