<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Database;
final class SearchDocumentRepository
{
    private function select(): string
    {
        return 'SELECT d.id,d.name AS title,d.description,d.category_id,c.name AS category_title,d.price,d.available
            FROM dishes d JOIN categories c ON c.id=d.category_id';
    }
    public function batch(int $after = 0, ?int $categoryId = null): array
    {
        $sql=$this->select().' WHERE d.id>:after';$params=['after'=>$after];
        if($categoryId!==null){$sql.=' AND d.category_id=:category';$params['category']=$categoryId;}
        $stmt=Database::connection()->prepare($sql.' ORDER BY d.id LIMIT 500');$stmt->execute($params);
        return array_map([$this,'document'],$stmt->fetchAll());
    }
    public function find(int $id): ?array
    {
        $stmt=Database::connection()->prepare($this->select().' WHERE d.id=:id');$stmt->execute(['id'=>$id]);
        $row=$stmt->fetch();return $row ? $this->document($row) : null;
    }
    public function document(array $row): array
    {
        return ['id'=>(int)$row['id'],'title'=>$row['title'],'description'=>$row['description'],
            'category_id'=>(int)$row['category_id'],'category_title'=>$row['category_title'],
            'price'=>(float)$row['price'],'available'=>(bool)$row['available'],'indexed_at'=>gmdate(DATE_ATOM)];
    }
    public function fallback(string $q,array $filters): array
    {
        $where=['d.name ILIKE :q'];$params=['q'=>'%'.strtr($q,['\\'=>'\\\\','%'=>'\\%','_'=>'\\_']).'%'];
        if(isset($filters['category_id'])){$where[]='d.category_id=:category';$params['category']=$filters['category_id'];}
        if(isset($filters['available'])){$where[]='d.available=:available';$params['available']=$filters['available']?'true':'false';}
        $pdo=Database::connection();$clause=' WHERE '.implode(' AND ',$where);
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM dishes d'.$clause);$stmt->execute($params);$total=(int)$stmt->fetchColumn();
        $stmt=$pdo->prepare($this->select().$clause.' ORDER BY d.id LIMIT '.(int)$filters['limit'].' OFFSET '.(int)$filters['offset']);
        $stmt->execute($params);$results=[];
        foreach($stmt->fetchAll() as $row){$doc=$this->document($row);$doc['score']=null;$doc['highlight']=(object)[];$results[]=$doc;}
        return ['total'=>$total,'engine'=>'postgres','results'=>$results];
    }
}
