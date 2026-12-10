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
];

