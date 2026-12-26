<?php
require dirname(__DIR__).'/bin/bootstrap.php';
$root=dirname(BASE_PATH,2);$passed=0;$failed=0;
function check(string $name,bool $ok): void{global $passed,$failed;$ok?$passed++:$failed++;echo ($ok?'PASS: ':'FAIL: ').$name."\n";}
foreach(['README.md','docs/architecture.md','docs/testing.md','docs/changes.md','docs/demo.md','Dockerfile','docker-compose.yml','.github/workflows/tests.yml'] as $name)check('Файл '.$name,is_file($root.'/'.$name)&&filesize($root.'/'.$name)>100);
foreach(['architecture','testing','changes','demo'] as $name){$s=@file_get_contents($root.'/docs/'.$name.'.md')?:'';check('Нет заглушек: '.$name,!preg_match('/\bTODO\b|ЗАПОЛНИТЕ|вставьте здесь/iu',$s));}
check('Схема архитектуры',is_file($root.'/images/lab16/architecture.png'));
$testing=@file_get_contents($root.'/docs/testing.md')?:'';preg_match_all('/^\|\s*\d+\s*\|/m',$testing,$rows);check('Таблица минимум на 12 сценариев',count($rows[0])>=12);
$readme=@file_get_contents($root.'/README.md')?:'';$current=explode('## Лабораторная работа №16',$readme,2)[1]??'';
check('Mock и отсутствие платных вызовов',str_contains($current,'mock')&&str_contains($current,'Платные'));
check('Запуск с чистого клона',str_contains($current,'чистого клона')&&str_contains($current,'init-db.php'));
$demo=@file_get_contents($root.'/docs/demo.md')?:'';
check('Поминутный план демонстрации',str_contains($demo,'9:00')&&str_contains($demo,'0:00'));
check('Запасной план',str_contains($demo,'Запасной план')&&str_contains($demo,'PostgreSQL'));
$before=json_decode(@file_get_contents($root.'/docs/profile/before.json')?:'',true);$after=json_decode(@file_get_contents($root.'/docs/profile/after.json')?:'',true);
check('Два профиля на одинаковом объёме',($before['dishes']??0)>=500000&&($before['dishes']??0)===($after['dishes']??null)&&count($before['plans']??[])>=4&&count($after['plans']??[])>=4);
$changes=@file_get_contents($root.'/docs/changes.md')?:'';check('Метрики и ограничения замеров',str_contains($changes,'p95')&&str_contains($changes,'SQL')&&str_contains($changes,'n=3'));
check('Скриншоты демонстрации',count(glob($root.'/images/lab16/[0-9]*.png')?:[])>=7);
$architecture=@file_get_contents($root.'/docs/architecture.md')?:'';$all=true;foreach(['PostgreSQL','Redis','OpenSearch','ClickHouse','Grafana','AI mock','request_id'] as $name)$all=$all&&str_contains($architecture,$name);check('Компоненты и путь запроса',$all);
echo "Итого: $passed PASS, $failed FAIL\n";exit($failed?1:0);
