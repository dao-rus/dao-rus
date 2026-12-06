<?php
declare(strict_types=1);
// Invoked only after admin authentication and CSRF validation.
function media_route(PDO $db,string $method): never {
    $action=$_POST['action']??'';
    $api=isset($_GET['api']);
    if($api){
        header('Content-Type: application/json; charset=UTF-8');
        try{
            if($method==='POST'&&$action==='upload'){
                echo json_encode(media_upload($db,$_FILES['image']??[],(string)($_POST['title']??''),(string)($_POST['alt']??'')),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            }elseif($method==='GET'){
                echo json_encode(media_page($db,(string)($_GET['q']??''),(int)($_GET['page']??1)),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            }else{http_response_code(405);echo '{}';}
        }catch(InvalidArgumentException $e){http_response_code(400);echo json_encode(['error'=>$e->getMessage()]);}
        catch(Throwable $e){http_response_code(500);echo json_encode(['error'=>'Не удалось обработать изображение.']);}
        exit;
    }
    $error='';
    try{
        if($method==='POST'&&$action==='upload'){
            media_upload($db,$_FILES['image']??[],(string)($_POST['title']??''),(string)($_POST['alt']??''));
            header('Location: ?section=media');exit;
        }
        if($method==='POST'&&$action==='delete-media'){
            media_delete($db,(int)($_POST['id']??0));
            header('Location: ?section=media&deleted=1');exit;
        }
        if($method==='POST'&&$action==='update-media'){
            $q=$db->prepare('UPDATE media SET title=?,alt=? WHERE id=?');
            $q->execute([media_meta($_POST['title']??''),media_meta($_POST['alt']??''),(int)($_POST['id']??0)]);
            header('Location: ?section=media&id='.(int)($_POST['id']??0));exit;
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    catch(Throwable $e){$error='Не удалось сохранить изображение.';}
    page_top('Медиа');
    if($error)echo '<p class="error">'.h($error).'</p>'; elseif(isset($_GET['deleted']))echo '<p role="status">Изображение удалено.</p>';
    $token='<input type="hidden" name="csrf" value="'.h(csrf()).'">';
    $id=(int)($_GET['id']??0);
    if($id){
        $q=$db->prepare('SELECT * FROM media WHERE id=?');$q->execute([$id]);$r=$q->fetch();
        if($r){
            echo '<a href="?section=media">← Медиатека</a><form method="post" class="panel">'.$token.'<input type="hidden" name="id" value="'.h($id).'"><img class="thumb" src="'.h($r['path']).'" alt="'.h($r['alt']).'"><label>Название<input name="title" maxlength="255" value="'.h($r['title']).'"></label><label>ALT<input name="alt" maxlength="255" value="'.h($r['alt']).'"></label><button name="action" value="update-media">Сохранить</button></form>';
            $usage=media_usage($db,$r['path']);echo '<h2>Использование</h2>';
            foreach($usage['articles'] as $a)echo '<p><a href="?section=articles&edit=1&id='.h($a['id']).'">'.h($a['title']).'</a></p>';
            foreach($usage['authors'] as $a)echo '<p><a href="?section=authors&edit=1&id='.h($a['id']).'">'.h($a['name']).'</a></p>';
            if(!$usage['articles']&&!$usage['authors']){
                echo '<p>Пока не используется.</p><form method="post" class="delete-form">'.$token.'<input type="hidden" name="id" value="'.h($id).'"><button class="danger" name="action" value="delete-media">Удалить изображение</button></form>';
            }else echo '<p>Для удаления сначала уберите изображение из перечисленных материалов.</p>';
        }else echo '<p>Изображение не найдено.</p>';
    }else{
        echo '<form method="post" enctype="multipart/form-data" class="panel">'.$token.'<label>Файл<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label><label>Название<input name="title" maxlength="255"></label><label>ALT<input name="alt" maxlength="255"></label><button name="action" value="upload">Загрузить</button></form>';
        $search=(string)($_GET['q']??'');$page=max(1,(int)($_GET['page']??1));$data=media_page($db,$search,$page);
        echo '<form class="filters" method="get"><input type="hidden" name="section" value="media"><input name="q" value="'.h($search).'" placeholder="Поиск"><button>Найти</button></form><div class="media-grid">';
        foreach($data['items'] as $r)echo '<a href="?section=media&id='.h($r['id']).'"><img loading="lazy" src="'.h($r['thumb']).'" alt="'.h($r['alt']).'"><span>'.h($r['title']).'</span></a>';
        echo '</div>';
        if($page>1)echo '<a class="page" href="?'.h(http_build_query(['section'=>'media','q'=>$search,'page'=>$page-1])).'">← Назад</a>';
        if($data['more'])echo '<a class="page" href="?'.h(http_build_query(['section'=>'media','q'=>$search,'page'=>$page+1])).'">Далее →</a>';
    }
    bottom();exit;
}
