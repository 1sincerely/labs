<?php
declare(strict_types=1);
namespace App\Core;
use PDO;
final class Database
{
    private static ?PDO $pdo = null;
    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            $db = config('db');
            try {
                self::$pdo = new MeasuredPdo(
                    "pgsql:host={$db['host']};port={$db['port']};dbname={$db['name']};connect_timeout=3",
                    $db['user'], $db['password'],
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                     PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                     PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_STATEMENT_CLASS => [MeasuredStatement::class, []]]
                );
                self::$pdo->exec('SET search_path TO restaurant_lab8, public');
            } catch (\PDOException $e) {
                throw new DatabaseUnavailable('База данных недоступна', 0, $e);
            }
        }
        return self::$pdo;
    }
}
