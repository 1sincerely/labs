<?php
require __DIR__.'/bootstrap.php';
\App\Core\Database::connection()->exec(file_get_contents(BASE_PATH.'/../database/sql/12_events.sql'));
echo "Таблица events и индексы готовы.\n";
