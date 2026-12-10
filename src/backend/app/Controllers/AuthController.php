<?php
namespace App\Controllers;
use App\Core\Auth;
use App\Core\Events;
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
        if (!$user || !password_verify($password,$user['password_hash'])) {
            Events::log('login_failed','Неудачный вход',[
                'email'=>strtolower(trim($email)), 'reason'=>$user ? 'wrong_password' : 'unknown_email',
            ], ['user_id'=>$user['id'] ?? null]);
            json(['error'=>'Неверный email или пароль'],401);
        }
        if (!$user['active']) {
            Events::log('login_failed','Вход неактивного пользователя',['email'=>$user['email'],'reason'=>'inactive'],['user_id'=>$user['id']]);
            json(['error'=>'Пользователь неактивен'],403);
        }
        $result=Auth::issue((int)$user['id'])+['user'=>public_user($user)];
        Events::log('login','Вход в систему',['email'=>$user['email'],'role'=>$user['role']],['user_id'=>$user['id']]);
        json($result);
    }
    public function me(): void { json(public_user(require_auth())); }
    public function logout(): void {
        Events::log('logout','Выход из системы');
        Auth::revoke($GLOBALS['current_token']);http_response_code(204);exit;
    }
}
