<?php
declare(strict_types=1);
namespace App\Core;
final class MeasuredPdo extends \PDO
{
    public function query(string $query,?int $fetchMode=null,mixed ...$args): \PDOStatement|false
    {
        return Profiler::measure($query,fn()=>$fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args));
    }
    public function exec(string $statement): int|false{return Profiler::measure($statement,fn()=>parent::exec($statement));}
}
