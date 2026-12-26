<?php
namespace App\Models;
class DishRepository extends PgRepository
{
    protected string $table='dishes';
    protected array $columns=['name','description','price','category_id','available'];
    public function page(array $filters): array
    {
        $where=[];$params=[];
        if(isset($filters['category_id'])){$where[]='category_id=:category';$params['category']=$filters['category_id'];}
        if(($filters['q']??'')!==''){$where[]='name ILIKE :q';$params['q']='%'.strtr($filters['q'],['\\'=>'\\\\','%'=>'\\%','_'=>'\\_']).'%';}
        $clause=$where?' WHERE '.implode(' AND ',$where):'';
        $s=$this->db()->prepare('SELECT COUNT(*) FROM dishes'.$clause);$s->execute($params);$total=(int)$s->fetchColumn();
        $s=$this->db()->prepare('SELECT * FROM dishes'.$clause.' ORDER BY id LIMIT '.(int)$filters['limit'].' OFFSET '.(int)$filters['offset']);$s->execute($params);
        return ['items'=>$s->fetchAll(),'total'=>$total];
    }
    public function save(array $dish): void
    {
        $this->update((int) $dish['id'], [
            'name' => $dish['name'],
            'description' => $dish['description'],
            'price' => $dish['price'],
            'category_id' => $dish['category_id'],
            'available' => $dish['available'] ? 'true' : 'false',
        ]);
    }
    public function categoryExists(int $id): bool
    {
        $s=$this->db()->prepare('SELECT 1 FROM categories WHERE id=:id');
        $s->execute(['id'=>$id]);return $s->fetchColumn()!==false;
    }
}
