<?php
// config/app.php — настройки приложения. Файл возвращает массив.
// Подключение: $config = require BASE_PATH . '/config/app.php';

return [
    'name'  => 'Система заказов ресторана',   // название системы, показывается в шапке
    'debug' => true,               // true — на странице ошибки 500 показывается её текст (только при разработке!)
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '5432',
        'name' => getenv('DB_NAME') ?: 'restaurant_app',
        'user' => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: '',
    ],
    'token_ttl' => 7200,
    'search' => [
        'enabled' => getenv('SEARCH_ENABLED') !== '0',
        'url' => getenv('OPENSEARCH_URL') ?: 'http://127.0.0.1:'.(getenv('OPENSEARCH_PORT') ?: '9200'),
        'alias' => getenv('SEARCH_ALIAS') ?: 'restaurant_dishes',
    ],
    'clickhouse' => [
        'enabled' => getenv('CLICKHOUSE_ENABLED') !== '0',
        'url' => getenv('CLICKHOUSE_URL') ?: 'http://127.0.0.1:'.(getenv('CLICKHOUSE_PORT') ?: '8123'),
        'database' => getenv('CLICKHOUSE_DB') ?: 'analytics',
        'user' => getenv('CLICKHOUSE_USER') ?: 'app',
        'password' => getenv('CLICKHOUSE_PASSWORD') ?: 'secret',
        'export_batch' => (int)(getenv('CLICKHOUSE_BATCH') ?: 5000),
    ],
    'ai' => [
        'mode' => getenv('AI_MODE') ?: 'mock',
        'openai_url' => getenv('OPENAI_BASE_URL') ?: 'https://api.openai.com/v1',
        'openai_model' => getenv('OPENAI_MODEL') ?: '',
        'openai_key' => getenv('OPENAI_API_KEY') ?: '',
        'anthropic_url' => getenv('ANTHROPIC_BASE_URL') ?: 'https://api.anthropic.com/v1',
        'anthropic_model' => getenv('ANTHROPIC_MODEL') ?: '',
        'anthropic_key' => getenv('ANTHROPIC_API_KEY') ?: '',
        'timeout' => (float)(getenv('AI_TIMEOUT') ?: 20),
        'attempts' => 3,
        'backoff' => (float)(getenv('AI_BACKOFF') !== false ? getenv('AI_BACKOFF') : 0.5),
        'ttl' => 300,
        'limit' => (int)(getenv('AI_LIMIT') ?: 20),
    ],
    'queue' => [
        'max_attempts' => 3,
        'retry_delay' => 2,
        'notification_delay' => (float)(getenv('NOTIFICATION_DELAY') !== false ? getenv('NOTIFICATION_DELAY') : 2),
        'report_delay' => (float)(getenv('REPORT_DELAY') !== false ? getenv('REPORT_DELAY') : 1),
    ],
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('REDIS_PORT') ?: 6379),
        'prefix' => getenv('REDIS_PREFIX') ?: 'restaurant:'.(getenv('DB_NAME') ?: 'restaurant_app').':',
    ],
];

