<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Database;
final class AiJobRepository
{
    public function create(int $userId,int $categoryId): array
    {
        $s=Database::connection()->prepare('INSERT INTO ai_jobs(user_id,category_id) VALUES (:user,:category) RETURNING *');$s->execute(['user'=>$userId,'category'=>$categoryId]);return $s->fetch();
    }
    public function find(int $id): ?array
    {
        $s=Database::connection()->prepare('SELECT * FROM ai_jobs WHERE id=:id');$s->execute(['id'=>$id]);$r=$s->fetch();
        if(!$r)return null;$r['id']=(int)$r['id'];$r['user_id']=(int)$r['user_id'];$r['category_id']=(int)$r['category_id'];$r['result']=$r['result']===null?null:json_decode($r['result'],true);return $r;
    }
    public function update(int $id,string $status,?array $result=null,?string $error=null): void
    {
        $s=Database::connection()->prepare('UPDATE ai_jobs SET status=:status,result=CAST(:result AS jsonb),error=:error,updated_at=CURRENT_TIMESTAMP WHERE id=:id');
        $s->execute(['id'=>$id,'status'=>$status,'result'=>$result===null?null:json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'error'=>$error]);
    }
}
