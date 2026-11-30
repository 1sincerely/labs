<?php
declare(strict_types=1);
namespace App\Core;
final class Auth
{
    public static function issue(int $userId): array
    {
        $token=bin2hex(random_bytes(32));
        $expires=date(DATE_ATOM,time()+(int)config('token_ttl'));
        $s=Database::connection()->prepare('INSERT INTO auth_tokens (user_id,token_hash,expires_at) VALUES (:user_id,:hash,:expires)');
        $s->execute(['user_id'=>$userId,'hash'=>hash('sha256',$token),'expires'=>$expires]);
        return ['token'=>$token,'expires_at'=>$expires];
    }
    public static function user(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
        $s=Database::connection()->prepare('SELECT u.* FROM auth_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=:hash AND t.expires_at>CURRENT_TIMESTAMP AND u.active=TRUE');
        $s->execute(['hash'=>hash('sha256',$token)]);return $s->fetch() ?: null;
    }
    public static function revoke(string $token): void
    {
        $s=Database::connection()->prepare('DELETE FROM auth_tokens WHERE token_hash=:hash');
        $s->execute(['hash'=>hash('sha256',$token)]);
    }
}
