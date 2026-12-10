<?php
namespace App\Models;
final class UserRepository extends PgRepository
{
    protected string $table='users';
    protected array $columns=['email','password_hash','role','name','login','active'];
    public function byEmail(string $email): ?array
    {
        $s=$this->db()->prepare('SELECT * FROM users WHERE email=:email');
        $s->execute(['email'=>$email]);return $s->fetch() ?: null;
    }
}
