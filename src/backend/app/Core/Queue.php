<?php
declare(strict_types=1);
namespace App\Core;
final class Queue
{
    private static ?\Redis $connection = null;
    public static function redis(): \Redis
    {
        if (self::$connection !== null) return self::$connection;
        if (!class_exists(\Redis::class)) throw new \RuntimeException('Расширение redis не установлено');
        $cfg = config('cache');
        $redis = new \Redis();
        $redis->connect($cfg['host'], $cfg['port'], 0.5);
        $redis->setOption(\Redis::OPT_READ_TIMEOUT, 5);
        $redis->setOption(\Redis::OPT_PREFIX, $cfg['prefix']);
        $redis->ping();
        return self::$connection = $redis;
    }
    public static function key(string $queue, string $suffix = ''): string
    {
        if (!preg_match('/^[a-z0-9_-]{1,32}$/D', $queue)) throw new \InvalidArgumentException('Неверное имя очереди');
        return 'queue:'.$queue.$suffix;
    }
    public static function push(array $job, string $queue = 'default'): void
    {
        self::redis()->lPush(self::key($queue), json_encode($job, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
    public static function reserve(string $queue = 'default', int $timeout = 2): ?array
    {
        $raw = self::redis()->blmove(self::key($queue), self::key($queue, ':processing'), 'RIGHT', 'LEFT', $timeout);
        if ($raw === false || $raw === null) return null;
        $job = json_decode($raw, true);
        if (!is_array($job) || !isset($job['id'], $job['type'], $job['payload'], $job['attempts'])) {
            $job = ['id'=>bin2hex(random_bytes(8)), 'type'=>'invalid', 'payload'=>[], 'attempts'=>0, 'original'=>$raw];
        }
        return [$job, $raw];
    }
    public static function ack(string $raw, string $queue = 'default'): void
    {
        self::redis()->lRem(self::key($queue, ':processing'), $raw, 1);
    }
    public static function fail(array $job, string $raw, string $error, string $queue = 'default'): bool
    {
        $job['attempts']++;
        $job['error'] = mb_substr($error, 0, 1000);
        $dead = $job['attempts'] >= config('queue')['max_attempts'];
        $target = self::key($queue, $dead ? ':dead' : ':delayed');
        $score = microtime(true) + config('queue')['retry_delay'] * (2 ** ($job['attempts'] - 1));
        $script = <<<'LUA'
if redis.call('LREM', KEYS[1], 1, ARGV[1]) == 0 then return 0 end
if ARGV[4] == '1' then
    redis.call('LPUSH', KEYS[2], ARGV[2])
else
    redis.call('ZADD', KEYS[2], ARGV[3], ARGV[2])
end
return 1
LUA;
        self::redis()->eval($script, [self::key($queue, ':processing'), $target, $raw,
            json_encode($job, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), (string)$score, $dead ? '1' : '0'], 2);
        return $dead;
    }
    public static function promote(string $queue = 'default'): int
    {
        $script = <<<'LUA'
local jobs = redis.call('ZRANGEBYSCORE', KEYS[1], '-inf', ARGV[1], 'LIMIT', 0, 100)
for _, raw in ipairs(jobs) do
    if redis.call('ZREM', KEYS[1], raw) == 1 then redis.call('LPUSH', KEYS[2], raw) end
end
return #jobs
LUA;
        return (int)self::redis()->eval($script, [self::key($queue, ':delayed'), self::key($queue), (string)microtime(true)], 2);
    }
    public static function recover(string $queue = 'default'): int
    {
        $count = 0;
        while (self::redis()->lMove(self::key($queue, ':processing'), self::key($queue), 'RIGHT', 'LEFT') !== false) $count++;
        return $count;
    }
    public static function stats(string $queue = 'default'): array
    {
        $r = self::redis();
        $oldest = $r->lRange(self::key($queue), -1, -1);
        $created = $oldest ? strtotime(json_decode($oldest[0], true)['created_at'] ?? '') : false;
        return ['waiting'=>$r->lLen(self::key($queue)), 'processing'=>$r->lLen(self::key($queue, ':processing')),
            'delayed'=>$r->zCard(self::key($queue, ':delayed')), 'dead'=>$r->lLen(self::key($queue, ':dead')),
            'oldest_seconds'=>$created === false ? null : max(0, time()-$created)];
    }
    public static function clear(string $queue = 'default'): void
    {
        self::redis()->del(self::key($queue), self::key($queue, ':processing'),
            self::key($queue, ':delayed'), self::key($queue, ':dead'));
        if($queue==='default')self::redis()->del('export:scheduled');
    }
}
