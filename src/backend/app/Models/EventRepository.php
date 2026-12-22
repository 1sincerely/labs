<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Database;
final class EventRepository
{
    public function search(array $filters): array
    {
        $where=[]; $params=[];
        foreach (['type','user_id','category','request_id'] as $field) {
            if (isset($filters[$field])) {
                $where[]='e.'.$field.'=:'.$field;
                $params[$field]=$filters[$field];
            }
        }
        if (isset($filters['from'])) {
            $where[]="e.occurred_at>=(CAST(:from_date AS date)::timestamp AT TIME ZONE 'UTC')";
            $params['from_date']=$filters['from'];
        }
        if (isset($filters['to'])) {
            $where[]="e.occurred_at<((CAST(:to_date AS date)+1)::timestamp AT TIME ZONE 'UTC')";
            $params['to_date']=$filters['to'];
        }
        $sql=$where ? ' WHERE '.implode(' AND ',$where) : '';
        $pdo=Database::connection();
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM events e'.$sql);
        $stmt->execute($params); $total=(int)$stmt->fetchColumn();
        $direction=($filters['sort'] ?? '-time')==='time' ? 'ASC' : 'DESC';
        $stmt=$pdo->prepare('SELECT e.*,u.name AS user_name FROM events e LEFT JOIN users u ON u.id=e.user_id'.$sql.
            ' ORDER BY e.occurred_at '.$direction.',e.id '.$direction.
            ' LIMIT '.(int)($filters['limit'] ?? 50).' OFFSET '.(int)($filters['offset'] ?? 0));
        $stmt->execute($params); $events=$stmt->fetchAll();
        foreach ($events as &$event) {
            $event['details']=json_decode($event['details'], false, 512, JSON_THROW_ON_ERROR);
        }
        return ['items'=>$events, 'total'=>$total];
    }
}
