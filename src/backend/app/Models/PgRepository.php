<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Database;
use PDO;
abstract class PgRepository
{
    // Имена берутся только из классов моделей, значения — из параметров запросов.
    protected string $table;
    protected array $columns=[];
    protected function db(): PDO { return Database::connection(); }
    public function all(): array { return $this->db()->query("SELECT * FROM {$this->table} ORDER BY id")->fetchAll(); }
    public function find(int $id): ?array
    {
        $stmt=$this->db()->prepare("SELECT * FROM {$this->table} WHERE id=:id");
        $stmt->execute(['id'=>$id]);
        return $stmt->fetch() ?: null;
    }
    public function add(array $data): array
    {
        $data=array_intersect_key($data,array_flip($this->columns));
        $names=array_keys($data);
        $sql=$names ? "INSERT INTO {$this->table} (".implode(',',$names).') VALUES (:'.implode(',:',$names).') RETURNING *'
                    : "INSERT INTO {$this->table} DEFAULT VALUES RETURNING *";
        $stmt=$this->db()->prepare($sql);$stmt->execute($data);
        return $stmt->fetch();
    }
    public function update(int $id,array $data): ?array
    {
        $data=array_intersect_key($data,array_flip($this->columns));
        if (!$data) return $this->find($id);
        $set=implode(',',array_map(fn($key)=>"$key=:$key",array_keys($data)));
        $stmt=$this->db()->prepare("UPDATE {$this->table} SET $set WHERE id=:id RETURNING *");
        $stmt->execute($data+['id'=>$id]);return $stmt->fetch() ?: null;
    }
    public function delete(int $id): bool
    {
        $stmt=$this->db()->prepare("DELETE FROM {$this->table} WHERE id=:id RETURNING id");
        $stmt->execute(['id'=>$id]);return $stmt->fetchColumn() !== false;
    }
    public function count(): int { return (int)$this->db()->query("SELECT COUNT(*) FROM {$this->table}")->fetchColumn(); }
}
