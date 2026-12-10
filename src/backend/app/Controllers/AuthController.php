<?php
namespace App\Controllers;
use App\Core\Auth;
use App\Models\UserRepository;
final class AuthController
{
    public function login(): void
    {
        $data=body();$email=$data['email']??null;$password=$data['password']??null;$errors=[];
        if (!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)) $errors['email']='Введите корректный email';
        if (!is_string($password)||$password==='') $errors['password']='Введите пароль';
        if ($errors) validationError($errors);
        $user=(new UserRepository())->byEmail(strtolower(trim($email)));
        if (!$user || !password_verify($password,$user['password_hash'])) json(['error'=>'Неверный email или пароль'],401);
        if (!$user['active']) json(['error'=>'Пользователь неактивен'],403);
        json(Auth::issue((int)$user['id'])+['user'=>public_user($user)]);
    }
    public function me(): void { json(public_user(require_auth())); }
    public function logout(): void { Auth::revoke($GLOBALS['current_token']);http_response_code(204);exit; }
}
