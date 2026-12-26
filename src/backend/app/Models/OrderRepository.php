<?php
declare(strict_types=1);
namespace App\Models;
class OrderRepository extends PgRepository
{
    protected string $table='orders';
    protected array $columns=['client_id','waiter_id','status','comment','updated_at'];
    private function selectSql(): string
    {
        return "SELECT o.*,COALESCE(c.name,'Гость') AS client_name,u.name AS waiter_name,
                COALESCE((SELECT SUM(quantity*unit_price) FROM order_items WHERE order_id=o.id),0) AS total
                FROM orders o LEFT JOIN clients c ON c.id=o.client_id LEFT JOIN users u ON u.id=o.waiter_id";
    }
    public function all(): array { return $this->search([]); }
    public function search(array $filters): array
    {
        $where=[];$params=[];
        if (($filters['status']??'')!=='') {$where[]='o.status=:status';$params['status']=$filters['status'];}
        if (($filters['q']??'')!=='') {
            $where[]='(c.name ILIKE :q_name OR CAST(o.id AS TEXT) ILIKE :q_id)';
            $params['q_name']=$params['q_id']='%'.$filters['q'].'%';
        }
        $sort=$filters['sort']??'-id';$desc=str_starts_with($sort,'-');$name=ltrim($sort,'-');
        $allowed=['id'=>'o.id','createdAt'=>'o.created_at','status'=>'o.status','total'=>'total'];
        $sql=$this->selectSql().($where?' WHERE '.implode(' AND ',$where):'');
        $sql.=' ORDER BY '.($allowed[$name]??'o.id').($desc?' DESC':' ASC').',o.id DESC';
        $sql .= ' LIMIT '.(int)($filters['limit'] ?? 100).' OFFSET '.(int)($filters['offset'] ?? 0);
        $s=$this->db()->prepare($sql);$s->execute($params);return $s->fetchAll();
    }
    public function find(int $id): ?array
    {
        $s=$this->db()->prepare($this->selectSql().' WHERE o.id=:id');$s->execute(['id'=>$id]);
        $order=$s->fetch();if (!$order) return null;
        $s=$this->db()->prepare('SELECT i.*,d.name AS dish_name FROM order_items i JOIN dishes d ON d.id=i.dish_id WHERE i.order_id=:id ORDER BY i.dish_id');
        $s->execute(['id'=>$id]);$order['items']=$s->fetchAll();return $order;
    }
    public function createWithItems(array $data,array $items): array
    {
        $pdo=$this->db();$pdo->beginTransaction();
        try {
            $order=$this->add($data);
            $s=$pdo->prepare('INSERT INTO order_items (order_id,dish_id,quantity,unit_price,notes) VALUES (:order_id,:dish_id,:quantity,:unit_price,:notes)');
            foreach($items as $item) $s->execute(['order_id'=>$order['id']]+$item);
            $result=$this->find((int)$order['id']);$pdo->commit();return $result;
        } catch (\Throwable $e) {$pdo->rollBack();throw $e;}
    }
    public function save(array $order): void
    {
        $this->changeStatus((int) $order['id'], $order['status']);
    }
    public function changeStatus(int $id,string $status): void
    {
        $s=$this->db()->prepare('UPDATE orders SET status=:status,updated_at=GREATEST(CURRENT_TIMESTAMP,created_at) WHERE id=:id');
        $s->execute(['status'=>$status,'id'=>$id]);
    }
    public function existsByDish(int $id): bool
    {
        $s=$this->db()->prepare('SELECT 1 FROM order_items WHERE dish_id=:id LIMIT 1');$s->execute(['id'=>$id]);return $s->fetchColumn()!==false;
    }
    public function countByDish(int $id): int
    {
        $s=$this->db()->prepare('SELECT COUNT(*) FROM order_items WHERE dish_id=:id');$s->execute(['id'=>$id]);return (int)$s->fetchColumn();
    }
    public function byDish(int $id,int $limit=100,int $offset=0): array
    {
        $s=$this->db()->prepare($this->selectSql().' JOIN order_items i ON i.order_id=o.id WHERE i.dish_id=:dish_id ORDER BY o.id DESC LIMIT '.max(1,min(100,$limit)).' OFFSET '.max(0,$offset));
        $s->execute(['dish_id'=>$id]);return $s->fetchAll();
    }
    public function statistics(): array
    {
        $counts=array_fill_keys(['new','cooking','ready','paid','cancelled'],0);
        foreach($this->db()->query('SELECT status,COUNT(*) AS n FROM orders GROUP BY status') as $row) $counts[$row['status']]=(int)$row['n'];
        return ['totalOrders'=>array_sum($counts),'byStatus'=>$counts];
    }
}
