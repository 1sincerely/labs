<?php
require __DIR__.'/bootstrap.php';
\App\Core\Database::connection()->exec(file_get_contents(BASE_PATH.'/../database/sql/11_async.sql'));
echo "Таблицы notifications и report_requests готовы.\n";
