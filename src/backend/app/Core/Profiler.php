<?php
declare(strict_types=1);
namespace App\Core;
final class Profiler
{
    public static int $queries=0;
    public static function measure(string $sql,callable $fn): mixed
    {
        if(preg_match('/^\s*(SET|BEGIN|COMMIT|ROLLBACK)\b/i',$sql))return $fn();
        self::$queries++;$start=hrtime(true);
        try{return $fn();}finally{
            $ms=(hrtime(true)-$start)/1e6;
            if($ms>=(float)(getenv('SLOW_MS')?:100))error_log('МЕДЛЕННЫЙ ЗАПРОС: '.round($ms,2).' мс; операция '.strtoupper(strtok(ltrim($sql)," \n\t")));
        }
    }
}
