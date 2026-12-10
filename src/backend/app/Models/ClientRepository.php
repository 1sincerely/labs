<?php
namespace App\Models;
final class ClientRepository extends PgRepository
{
    protected string $table='clients';
    protected array $columns=['name','phone','email'];
}
