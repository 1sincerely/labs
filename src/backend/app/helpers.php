<?php
// app/helpers.php — небольшие вспомогательные функции для всего приложения.

declare(strict_types=1);

// Читает настройку из config/app.php: config('name'), config('debug')
function config(string $key): mixed
{
    static $config = null;                                 // файл читается один раз
    $config ??= require BASE_PATH . '/config/app.php';
    return $config[$key] ?? null;
}

// Безопасный вывод текста в HTML: заменяет символы < > & " на безопасные коды.
// Защита от XSS: данные пользователя в шаблонах всегда выводим через e(...), а не напрямую.
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body(): array
{
    $raw = file_get_contents('php://input');

    if ($raw === false) {
        json(['error' => 'Не удалось прочитать тело запроса'], 500);
    }

    try {
        $data = json_decode(
            $raw,
            associative: false,
            flags: JSON_THROW_ON_ERROR
        );
    } catch (\JsonException) {
        json([
            'error' => 'Тело запроса не является корректным JSON',
        ], 400);
    }

    if (!$data instanceof \stdClass) {
        json([
            'error' => 'Ошибка валидации',
            'errors' => [
                'body' => 'Тело запроса должно быть JSON-объектом',
            ],
        ], 422);
    }

    return (array) $data;
}

function validationError(array $errors): never
{
    json([
        'error' => 'Ошибка валидации',
        'errors' => $errors,
    ], 422);
}

// Перенаправляет браузер на другой адрес и завершает работу скрипта.
function redirect(string $path): never
{
    header('Location: ' . $path);                          // 302: «ваша страница теперь по этому адресу»
    exit;
}

function notFound(string $message = 'Ресурс не найден'): never
{
    json(['error' => $message], 404);
}

function resourceId(string $id): int
{
    if (!ctype_digit($id) || strlen($id)>10 || (int)$id<1 || (int)$id>2147483647) notFound();
    return (int)$id;
}
function public_user(array $user): array
{
    return ['id'=>(int)$user['id'],'name'=>$user['name'],'email'=>$user['email'],
            'login'=>$user['login'],'role'=>$user['role']];
}
function require_auth(): array
{
    if (empty($GLOBALS['current_user'])) json(['error'=>'Требуется авторизация'],401);
    return $GLOBALS['current_user'];
}
function require_role(string ...$roles): array
{
    $user=require_auth();
    if (!in_array($user['role'],$roles,true)) json(['error'=>'Недостаточно прав для этого действия'],403);
    return $user;
}
