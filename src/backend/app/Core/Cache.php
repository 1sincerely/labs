<?php
declare(strict_types=1);
namespace App\Core;
final class Cache
{
    private static ?\Redis $connection = null;
    private static bool $failed = false;
    private static string $status = 'HIT';

    public static function redis(): ?\Redis
    {
        $cfg = config('cache');
        if (!$cfg['enabled'] || self::$failed || !class_exists(\Redis::class)) return null;
        if (self::$connection !== null) return self::$connection;
        try {
            $redis = new \Redis();
            $redis->connect($cfg['host'], $cfg['port'], 0.15);
            $redis->setOption(\Redis::OPT_READ_TIMEOUT, 0.15);
            $redis->setOption(\Redis::OPT_PREFIX, $cfg['prefix']);
            $redis->ping();
            return self::$connection = $redis;
        } catch (\RedisException $e) {
            self::failure($e);
            return null;
        }
    }

    private static function failure(\RedisException $e): void
    {
        self::$failed = true;
        self::$connection = null;
        error_log('Redis недоступен: '.$e->getMessage());
    }

    public static function get(string $key): mixed
    {
        try {
            $raw = self::redis()?->get($key);
            return $raw === false || $raw === null ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\RedisException $e) {
            self::failure($e);
        } catch (\JsonException) {
            self::delete($key);
        }
        return null;
    }

    public static function set(string $key, mixed $value, int $ttl): void
    {
        // Небольшой разброс снижает число одновременных истечений записей.
        $ttl += random_int(0, (int)floor($ttl * 0.15));
        try {
            self::redis()?->setex($key, $ttl, json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } catch (\RedisException $e) {
            self::failure($e);
        }
    }

    public static function remember(string $key, int $ttl, callable $loader): mixed
    {
        if ((config('debug') && ($_SERVER['HTTP_X_CACHE_MODE'] ?? '') === 'off') || self::redis() === null) {
            self::mark('BYPASS');
            return $loader();
        }
        $value = self::get($key);
        if (self::$failed) {
            self::mark('BYPASS');
            return $loader();
        }
        if ($value !== null) {
            self::mark('HIT');
            return $value;
        }
        $value = $loader();
        // Отсутствующие ресурсы не кешируются.
        if ($value !== null) self::set($key, $value, $ttl);
        self::mark(self::$failed ? 'BYPASS' : 'MISS');
        return $value;
    }

    private static function mark(string $status): void
    {
        $rank = ['HIT'=>0, 'MISS'=>1, 'BYPASS'=>2];
        if ($rank[$status] > $rank[self::$status]) self::$status = $status;
        if (PHP_SAPI !== 'cli' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            header('X-Cache: '.self::$status);
        }
    }

    public static function delete(string $key): void
    {
        try { self::redis()?->del($key); }
        catch (\RedisException $e) { self::failure($e); }
    }

    public static function version(string $key): string
    {
        try {
            $redis = self::redis();
            if ($redis === null) return 'unavailable';
            // Случайное начало исключает повтор старой версии после вытеснения счётчика.
            $redis->set($key, (string)random_int(1, PHP_INT_MAX - 1000000), ['nx']);
            return (string)$redis->get($key);
        } catch (\RedisException $e) {
            self::failure($e);
            return 'unavailable';
        }
    }

    public static function bump(string $key): void
    {
        self::version($key);
        try { self::redis()?->incr($key); }
        catch (\RedisException $e) { self::failure($e); }
    }

    public static function clear(): void
    {
        // Меняем пространство ключей, старые записи исчезнут по TTL. Чужой кеш не трогаем.
        self::bump('orders:version');
        self::delete('dishes:all');
        self::bump('dishes:version');
    }
}
