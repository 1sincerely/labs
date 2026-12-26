<?php
require __DIR__.'/bootstrap.php';
\App\Core\Database::connection()->exec(file_get_contents(BASE_PATH.'/../database/sql/15_ai.sql'));
\App\Core\Database::connection()->exec(file_get_contents(BASE_PATH.'/../database/sql/16_indexes.sql'));
echo "Миграции и индексы применены, данные сохранены.\n";
