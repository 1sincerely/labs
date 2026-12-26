<?php
declare(strict_types=1);
namespace App\Core;
final class MeasuredStatement extends \PDOStatement
{
    protected function __construct(){}
    public function execute(?array $params=null): bool{return Profiler::measure($this->queryString,fn()=>parent::execute($params));}
}
