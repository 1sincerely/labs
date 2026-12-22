<?php
require __DIR__.'/bootstrap.php';
\App\Core\Database::connection()->exec(file_get_contents(BASE_PATH.'/../database/sql/13_search.sql'));
echo "Журнал подготовлен к событиям поиска.\n";
