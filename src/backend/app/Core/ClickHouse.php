<?php
declare(strict_types=1);
namespace App\Core;
final class ClickHouse
{
    public static function identifier(string $value): string
    {
        if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/D',$value))throw new \InvalidArgumentException('Неверное имя базы или таблицы');
        return $value;
    }
    public static function request(string $sql,array $params=[],?string $data=null,bool $database=true,float $timeout=10): string
    {
        if(!function_exists('curl_init'))throw new ClickHouseException('Расширение curl не установлено',503);
        $cfg=config('clickhouse');$query=[];
        if($database)$query['database']=self::identifier($cfg['database']);
        foreach($params as $key=>$value){
            self::identifier((string)$key);
            if(!is_scalar($value)&&$value!==null)throw new \InvalidArgumentException('Неверный параметр запроса');
            $query['param_'.$key]=$value===null?'\\N':(is_bool($value)?(int)$value:$value);
        }
        if($data!==null)$query['query']=$sql;
        $ch=curl_init(rtrim($cfg['url'],'/').'/?'.http_build_query($query));
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$data??$sql,CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT_MS=>500,CURLOPT_TIMEOUT_MS=>(int)($timeout*1000),
            CURLOPT_HTTPHEADER=>['X-ClickHouse-User: '.$cfg['user'],'X-ClickHouse-Key: '.$cfg['password'],'Content-Type: text/plain; charset=utf-8']]);
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=curl_error($ch);unset($ch);
        if($raw===false||in_array($status,[502,503,504],true))throw new ClickHouseException('ClickHouse недоступен: '.$error,503);
        if($status!==200)throw new ClickHouseException('ClickHouse HTTP '.$status.': '.mb_substr($raw,0,800),$status);
        return $raw;
    }
    public static function query(string $sql,array $params=[]): array
    {
        $raw=trim(self::request(rtrim(trim($sql),';').' FORMAT JSONEachRow',$params));
        if($raw==='')return [];
        return array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),preg_split('/\r?\n/',$raw));
    }
    public static function execute(string $sql,array $params=[],float $timeout=10): void
    {
        self::request($sql,$params,null,true,$timeout);
    }
    public static function insert(string $table,array $rows): int
    {
        self::identifier($table);if(!$rows)return 0;$data='';
        foreach($rows as $row)$data.=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
        self::request('INSERT INTO '.$table.' FORMAT JSONEachRow',[],$data,true,30);
        return count($rows);
    }
    public static function init(bool $recreate=false): void
    {
        $db=self::identifier(config('clickhouse')['database']);
        self::request('CREATE DATABASE IF NOT EXISTS '.$db,[],null,false);
        if($recreate)self::execute('DROP TABLE IF EXISTS events');
        self::execute(file_get_contents(BASE_PATH.'/../database/sql/clickhouse-schema.sql'));
    }
}
