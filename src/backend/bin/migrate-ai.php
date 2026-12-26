<?php
require __DIR__.'/bootstrap.php';
\App\Core\Database::connection()->exec(file_get_contents(BASE_PATH.'/../database/sql/15_ai.sql'));
echo "Таблица AI-задач и журнал подготовлены.\n";
