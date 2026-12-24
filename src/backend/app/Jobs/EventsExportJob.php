<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\ClickHouse;
use App\Core\ClickHouseException;
use App\Core\Database;
use App\Core\Queue;
final class EventsExportJob
{
    public static function exportBatch(): int
    {
        $from=(int)ClickHouse::query('SELECT max(id) AS last_id FROM events')[0]['last_id'];
        $stmt=Database::connection()->prepare("SELECT e.id,
            to_char(e.occurred_at AT TIME ZONE 'UTC','YYYY-MM-DD HH24:MI:SS.MS') AS occurred_at,
            e.type,e.category,COALESCE(e.user_id,0) AS user_id,COALESCE(u.name,'') AS user_name,
            COALESCE(u.role,'') AS user_role,COALESCE(e.entity_type,'') AS entity_type,
            COALESCE(e.entity_id,0) AS entity_id,e.description,e.details::text AS details,
            COALESCE(host(e.ip),'') AS ip,COALESCE(e.request_id,'') AS request_id
            FROM events e LEFT JOIN users u ON u.id=e.user_id WHERE e.id>:from ORDER BY e.id LIMIT :batch");
        $stmt->bindValue('from',$from,\PDO::PARAM_INT);
        $stmt->bindValue('batch',max(1,min(10000,(int)config('clickhouse')['export_batch'])),\PDO::PARAM_INT);
        $stmt->execute();return ClickHouse::insert('events',$stmt->fetchAll());
    }
    public static function exportAll(): int
    {
        $redis=Queue::redis();$token=bin2hex(random_bytes(16));
        if(!$redis->set('export:lock',$token,['nx','ex'=>300]))throw new \RuntimeException('Выгрузка уже выполняется');
        $total=0;
        try {
            while(($n=self::exportBatch())>0){
                $total+=$n;
                $renew=$redis->eval("if redis.call('GET',KEYS[1]) == ARGV[1] then return redis.call('EXPIRE',KEYS[1],300) end return 0",['export:lock',$token],1);
                if(!$renew)throw new \RuntimeException('Блокировка выгрузки потеряна');
            }
            return $total;
        } finally {
            $redis->eval("if redis.call('GET',KEYS[1]) == ARGV[1] then return redis.call('DEL',KEYS[1]) end return 0",['export:lock',$token],1);
        }
    }
    public function handle(array $payload,string $jobId,int $attempt): void
    {
        Queue::redis()->del('export:scheduled');
        try {$total=self::exportAll();echo 'Перенесено событий: '.$total."\n";}
        catch(ClickHouseException $e){
            if($e->getCode()!==503)throw $e;
            error_log('Выгрузка событий отложена: '.$e->getMessage());
        }
    }
}
