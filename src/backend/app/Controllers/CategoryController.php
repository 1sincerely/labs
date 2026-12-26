<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Database;
use App\Core\Events;
use App\Jobs\Jobs;
final class CategoryController
{
    public function index(): void
    {
        json(Database::connection()->query('SELECT id,name FROM categories ORDER BY id')->fetchAll());
    }
    public function update(string $id): void
    {
        require_role('admin');$id=resourceId($id);$pdo=Database::connection();
        $s=$pdo->prepare('SELECT id,name FROM categories WHERE id=:id');$s->execute(['id'=>$id]);$before=$s->fetch();
        if(!$before)notFound('Категория не найдена');
        $data=body();$name=is_string($data['name']??null)?trim($data['name']):'';
        if(mb_strlen($name)<2||mb_strlen($name)>100)validationError(['name'=>'Название от 2 до 100 символов']);
        if($name!==$before['name']){
            $pdo->prepare('UPDATE categories SET name=:name WHERE id=:id')->execute(['name'=>$name,'id'=>$id]);
            if(config('search')['enabled'])Jobs::dispatch(Jobs::make('search_index',['category_id'=>$id]));
            Events::log('category_updated','Изменена категория №'.$id,['changed'=>['name'],'name'=>[$before['name'],$name]],['entity_type'=>'category','entity_id'=>$id]);
        }
        json(['id'=>$id,'name'=>$name]);
    }
}
