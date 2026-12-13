<?php
declare(strict_types=1);
require __DIR__.'/lib.php';
require __DIR__.'/site-settings.php';
require __DIR__.'/join-page.php';
require __DIR__.'/rubric-links.php';
require __DIR__.'/analytics-lib.php';
require __DIR__.'/analytics-ui.php';
require __DIR__.'/media-lib.php';
require __DIR__.'/media-ui.php';
ini_set('display_errors','0');
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') { http_response_code(403); exit('HTTPS required'); }
session_name('rus_admin');
session_set_cookie_params(['path'=>'/admin/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
ini_set('session.use_strict_mode','1');
session_start();
if (isset($_SESSION['last']) && time()-$_SESSION['last']>3600) { $_SESSION=[]; session_regenerate_id(true); }
$authFile=PRIVATE_DIR.'/admin.php';
$auth=is_file($authFile)?require $authFile:[];
$error=''; $method=$_SERVER['REQUEST_METHOD'];
function media_api_error(int $status,string $code,string $message): never {
    header('Content-Type: application/json; charset=UTF-8');
    http_response_code($status);
    echo json_encode(['code'=>$code,'error'=>$message],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    exit;
}
$mediaApi=($_GET['section']??'')==='media' && isset($_GET['api']);
if ($mediaApi) {
    if (empty($_SESSION['admin'])) media_api_error(401,'session_expired','Сеанс редактора истёк. Войдите в админку в другой вкладке и повторите загрузку, не закрывая статью.');
    if ($method==='POST') {
        $limit=ini_parse_quantity((string)ini_get('post_max_size'));
        if ($limit>0 && (int)($_SERVER['CONTENT_LENGTH']??0)>$limit) media_api_error(413,'too_large','Файл превышает лимит загрузки сервера.');
        if (!is_string($_POST['csrf']??null) || !hash_equals(csrf(),$_POST['csrf'])) media_api_error(403,'csrf','Защитный код устарел. Повторите загрузку.');
    }
    $_SESSION['last']=time();
    if ($method==='GET' && isset($_GET['csrf'])) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['csrf'=>csrf()],JSON_THROW_ON_ERROR);
        exit;
    }
}
if ($method==='POST' && !$mediaApi) check_csrf();
if ($method==='POST' && ($_POST['action']??'')==='logout') {
    $_SESSION=[]; session_regenerate_id(true); header('Location: /admin/'); exit;
}
if ($method==='POST' && ($_POST['action']??'')==='login' && empty($_SESSION['admin'])) {
    $guard=fopen(PRIVATE_DIR.'/login-limit.json','c+');
    if (!$guard || !flock($guard,LOCK_EX)) { http_response_code(503); exit('Login unavailable'); }
    $state=json_decode(stream_get_contents($guard),true)?:['until'=>0,'count'=>0];
    if ($state['until']<=time()) $state=['until'=>time()+300,'count'=>0];
    if ($state['count']>=10) $error='Слишком много попыток. Повторите через пять минут.';
    else {
        $state['count']++;
        if (isset($auth['hash']) && is_string($_POST['password']??null) && password_verify($_POST['password'],$auth['hash'])) {
            session_regenerate_id(true); $_SESSION=['admin'=>true,'last'=>time()]; $state=['until'=>0,'count'=>0];
        } else $error='Неверный пароль.';
    }
    rewind($guard); ftruncate($guard,0); fwrite($guard,json_encode($state)); fflush($guard); flock($guard,LOCK_UN); fclose($guard);
    if (!empty($_SESSION['admin'])) { header('Location: /admin/'); exit; }
}
function page_top(string $title): void {
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' — Русь</title><link rel="stylesheet" href="style.css?v=analytics1"><script defer src="editor.js?v=media-auth2"></script></head><body><header><strong>РУСЬ · Редакция</strong>';
    if (!empty($_SESSION['admin'])) echo '<nav><a href="?section=rubrics">Рубрики</a><a href="?section=authors">Авторы</a><a href="?section=articles">Материалы</a><a href="?section=media">Медиа</a><a href="?section=join">Вступить в ДАО</a><a href="?section=analytics">Статистика</a><a href="?section=roster">Участники</a><a href="?section=trust">Ядро доверия</a><a href="?section=darus">DARUS</a><a href="?section=code">Кодекс</a><a href="?section=broadcast">Оповещения</a><a href="?section=moderation">Модерация</a><a href="?section=settings">Настройки сайта</a><form method="post"><input type="hidden" name="csrf" value="'.h(csrf()).'"><button name="action" value="logout">Выйти</button></form></nav>';
    echo '</header><main><h1>'.h($title).'</h1>';
}
function bottom(): void { echo '</main><footer>Децентрализованная автономная организация Русь</footer></body></html>'; }
if (empty($_SESSION['admin'])) {
    page_top('Вход');
    if (!isset($auth['hash'])) echo '<p>Администратор ещё не настроен.</p>';
    else echo '<form method="post" class="panel"><input type="hidden" name="csrf" value="'.h(csrf()).'"><label>Пароль<input required type="password" name="password" autocomplete="current-password"></label><button name="action" value="login">Войти</button></form>';
    if ($error) echo '<p class="error">'.h($error).'</p>';
    bottom(); exit;
}
$_SESSION['last']=time();
$section=$_GET['section']??'articles';
if ($section==='analytics') analytics_admin();
if ($section==='roster') { require __DIR__.'/roster-ui.php'; roster_admin(); }
if ($section==='trust') { require __DIR__.'/trust-ui.php'; trust_admin(); }
if ($section==='darus') { require __DIR__.'/darus-ui.php'; darus_admin(); }
if ($section==='code') { require __DIR__.'/code-ui.php'; code_admin(); }
if ($section==='broadcast') { require __DIR__.'/broadcast-ui.php'; broadcast_admin(); }
if ($section==='moderation') { require __DIR__.'/moderation-ui.php'; moderation_admin(); }
if ($section==='media') {
    try { $db=db(); } catch(Throwable $e) { if($mediaApi)media_api_error(503,'db_unavailable','База данных недоступна.'); http_response_code(503); exit('База данных недоступна.'); }
    media_route($db,$method);
}
if ($section==='join') {
    $values=['title'=>'Вступить в ДАО','body'=>'']; $error='';
    try{
        $values=join_page();
        if($method==='POST' && ($_POST['action']??'')==='save-join'){
            foreach(['title','body'] as $k)if(is_string($_POST[$k]??null))$values[$k]=$_POST[$k];
            save_join_page($_POST);
            header('Location: ?section=join&saved=1');exit;
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    catch(Throwable $e){$error='Не удалось прочитать или сохранить страницу.';}
    page_top('Страница вступления в ДАО');
    if($error)echo '<p class="error">'.h($error).'</p>';
    elseif(isset($_GET['saved']))echo '<p role="status">Страница сохранена.</p>';
    echo '<p><a href="/?page=join" target="_blank" rel="noopener">Открыть страницу на сайте</a></p>';
    echo '<form method="post" class="panel"><input type="hidden" name="csrf" value="'.h(csrf()).'"><label>Заголовок<input name="title" maxlength="255" required value="'.h($values['title']).'"></label><label>Текст<textarea name="body" rows="20" maxlength="50000">'.h($values['body']).'</textarea></label><p>Разделяйте абзацы пустой строкой. Подзаголовок: ## Название. Ссылки: обычный URL или [текст ссылки](https://...). Сохранение сразу обновляет публичную страницу.</p><button name="action" value="save-join">Сохранить</button></form>';
    bottom();exit;
}
if ($section==='settings') {
    $values=['slogan'=>'','subtitle'=>'']; $error='';
    try {
        $values=site_settings();
        if ($method==='POST' && ($_POST['action']??'')==='save-settings') {
            save_site_settings($_POST);
            header('Location: ?section=settings&saved=1'); exit;
        }
    } catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { $error='Не удалось прочитать или сохранить настройки.'; }
    page_top('Настройки сайта');
    if ($error) echo '<p class="error">'.h($error).'</p>';
    elseif (isset($_GET['saved'])) echo '<p role="status">Настройки сохранены.</p>';
    echo '<form method="post" class="panel"><input type="hidden" name="csrf" value="'.h(csrf()).'"><h2>Главная страница</h2>';
    echo '<label>Слоган<textarea name="slogan" maxlength="200">'.h($values['slogan']).'</textarea></label>';
    echo '<label>Подзаголовок<textarea name="subtitle" maxlength="600">'.h($values['subtitle']).'</textarea></label>';
    echo '<p>Пустые поля не выводятся. Переносы строк сохраняются.</p><button name="action" value="save-settings">Сохранить</button></form>';
    bottom(); exit;
}
$sections=['rubrics'=>'Рубрики','authors'=>'Авторы','articles'=>'Материалы'];
if (!isset($sections[$section])) { http_response_code(404); exit; }
$fields=['rubrics'=>['title','parent_id','sort_order','slug','description','link_block_title','link_block'],'authors'=>['name','slug','bio','avatar'],'articles'=>['title','lead','rub_id','author_id','content','date','slug','cover','status','show_cover','kind']];
function one(PDO $db,string $section,int $id): array {
    $q=$db->prepare('SELECT * FROM '.$section.' WHERE id=?'); $q->execute([$id]); $r=$q->fetch();
    if (!$r) throw new InvalidArgumentException('Запись не найдена.');
    return $r;
}
function redirect_list(string $s): never { header('Location: ?section='.$s); exit; }
try { $db=db(); } catch(Throwable $e) { http_response_code(503); exit('База данных недоступна.'); }
$id=max(0,(int)($_GET['id']??0)); $editing=isset($_GET['edit']);
$row=[];
try {
    if ($id) $row=one($db,$section,$id);
    if ($method==='POST') {
        $action=$_POST['action']??'';

        if ($action==='delete' && $id) {
            $q=$db->prepare('DELETE FROM '.$section.' WHERE id=?'); $q->execute([$id]); redirect_list($section);
        }
        if ($action==='save') {
            $editing=true;
            if(in_array($section,['articles','authors'],true)) $mediaLock=media_lock();
            $values=[];
            foreach ($fields[$section] as $f) $values[$f]=trim((string)($_POST[$f]??''));
            $name=$section==='authors'?'name':'title';
            if (($section!=='articles' && $values[$name]==='') || mb_strlen($values[$name])>255) throw new InvalidArgumentException('Название должно содержать не более 255 символов; для автора и рубрики оно обязательно.');
            if ($values['slug']==='') {
                $values['slug']=$row['slug']??slugify($values[$name]);
                if ($section==='articles' && !$id) {
                    $base=substr($values['slug'],0,160);
                    $base=rtrim($base,'-');
                    if($base==='') $base='article';
                    $q=$db->prepare('SELECT id FROM articles WHERE slug=?');
                    $q->execute([$base]);
                    $values['slug']=($q->fetchColumn()||$values['slug']==='')?$base.'-'.bin2hex(random_bytes(6)):$base;
                }
            }
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$values['slug']) || strlen($values['slug'])>191) throw new InvalidArgumentException('ЧПУ: латинские буквы, цифры и дефисы.');
            if ($id && $row['slug']!==$values['slug'] && ($section!=='articles'||$row['date']!==null)) throw new InvalidArgumentException('ЧПУ существующей страницы зафиксирован; изменение с редиректом появится позже.');
            if ($section==='rubrics') {
                $values['parent_id']=$values['parent_id']===''?null:(int)$values['parent_id'];
                $values['sort_order']=(int)$values['sort_order'];
                if (!parent_ok($db,$id,$values['parent_id'])) throw new InvalidArgumentException('Недопустимая родительская рубрика.');
                rubric_links_validate($values);
            }
            if ($section==='articles') {
                $values['kind']=$_POST['kind']??($row['kind']??'article');
                if (!in_array($values['kind'],['article','news'],true)) throw new InvalidArgumentException('Недопустимый тип материала.');
                $values['rub_id']=$values['rub_id']===''?null:(int)$values['rub_id']; $values['author_id']=$values['author_id']===''?null:(int)$values['author_id'];
                if (!in_array($values['status'],['draft','published'],true)) throw new InvalidArgumentException('Недопустимый статус.');
                $values['content']=clean_html($values['content']);
                media_validate_content($db,$values['content']);
                $values['show_cover']=isset($_POST['show_cover'])?1:0;
                $date=$values['date'];
                if ($date!=='') {
                    $dt=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i',$date,new DateTimeZone('UTC'));
                    if (!$dt || $dt->format('Y-m-d\\TH:i')!==$date) throw new InvalidArgumentException('Некорректная дата.');
                    $values['date']=$dt->format('Y-m-d H:i:s');
                } else $values['date']=$row['date']??($values['status']==='published'?gmdate('Y-m-d H:i:s'):null);
            }
            foreach (['avatar','cover'] as $image) if (array_key_exists($image,$values)) {
                $values[$image]=media_select($db,$_POST[$image]??($row[$image]??''));
            }
            $row=array_merge($row,$values);
            $cols=array_map(fn($v)=>'`'.$v.'`',array_keys($values));
            if ($id) { $q=$db->prepare('UPDATE '.$section.' SET '.implode('=?,',$cols).'=? WHERE id=?'); $q->execute([...array_values($values),$id]); }
            else { $q=$db->prepare('INSERT INTO '.$section.' ('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')'); $q->execute(array_values($values)); }
            redirect_list($section);
        }
    }
} catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
catch (PDOException $e) { $error=match($e->errorInfo[1]??0){1062=>'Такой ЧПУ уже используется.',1451=>'Запись используется другими материалами.',1452=>'Связанная запись не найдена.',default=>'Не удалось сохранить данные.'}; }
catch(Throwable $e) { $error='Не удалось выполнить операцию.'; }
// On any failed save render the submitted form, not the previously stored row.
if ($error!=='' && $method==='POST' && ($_POST['action']??'')==='save') {
    $editing=true;
    $row=restore_submitted($row,$fields[$section],$_POST,$section==='articles');
}
if(isset($mediaLock)){flock($mediaLock,LOCK_UN);fclose($mediaLock);}
page_top($sections[$section]);
if ($error) echo '<p class="error">'.h($error).' Введённые данные сохранены в форме.</p>';
function input_field(string $label,string $name,mixed $v='',string $type='text'): void { echo '<label>'.h($label).'<input type="'.h($type).'" name="'.h($name).'" value="'.h($v).'"></label>'; }
function area(string $label,string $name,mixed $v): void { echo '<label>'.h($label).'<textarea name="'.h($name).'">'.h($v).'</textarea></label>'; }
function options(string $label,string $name,array $items,mixed $selected): void {
    echo '<label>'.h($label).'<select name="'.h($name).'">';
    foreach($items as $k=>$v) echo '<option value="'.h($k).'"'.((string)$k===(string)$selected?' selected':'').'>'.h($v).'</option>';
    echo '</select></label>';
}
function image_field(string $label,string $name,array $r): void {
    $path=$r[$name]??''; if(!media_path($path))$path='';
    echo '<div class="image-field"><label>'.h($label).'</label><input type="hidden" name="'.h($name).'" value="'.h($path).'"><img class="thumb" '.($path!==''?'src="'.h($path).'"':'hidden').' alt=""><div><button type="button" data-media-field>Выбрать / загрузить</button> <button type="button" data-clear-media>Убрать</button></div></div>';
}
if ($editing) {
    $r=$row; echo '<a href="?section='.h($section).'">← К списку</a><form class="panel" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="'.h(csrf()).'">';
    if ($section==='authors') {
        input_field('Имя','name',$r['name']??''); input_field('ЧПУ (автоматически, если пусто)','slug',$r['slug']??'');
        area('Об авторе','bio',$r['bio']??''); image_field('Аватар','avatar',$r);
    } elseif ($section==='rubrics') {
        input_field('Название','title',$r['title']??''); input_field('ЧПУ (автоматически, если пусто)','slug',$r['slug']??'');
        $parents=[''=>'Верхний уровень']; foreach($db->query('SELECT id,title FROM rubrics ORDER BY sort_order,title') as $v) if((int)$v['id']!==$id) $parents[$v['id']]=$v['title'];
        options('Родитель','parent_id',$parents,$r['parent_id']??''); input_field('Порядок','sort_order',$r['sort_order']??0,'number'); area('Описание','description',$r['description']??'');
        input_field('Заголовок блока ссылок','link_block_title',$r['link_block_title']??'');
        area('Публичные ссылки (одна строка: имя или псевдоним | https://адрес)','link_block',$r['link_block']??'');
        echo '<p>Добавляйте только ссылки, согласованные для публикации. Пустой заголовок и пустой список скрывают блок.</p>';
    } else {
        options('Тип материала','kind',['article'=>'Статья','news'=>'Новость'],$r['kind']??'article');
        input_field('Заголовок','title',$r['title']??''); area('Лид','lead',$r['lead']??'');
        $rub=[''=>'—']; foreach($db->query('SELECT id,title FROM rubrics ORDER BY sort_order,title') as $v) $rub[$v['id']]=$v['title'];
        $au=[''=>'—']; foreach($db->query('SELECT id,name FROM authors ORDER BY name') as $v) $au[$v['id']]=$v['name'];
        options('Рубрика','rub_id',$rub,$r['rub_id']??''); options('Автор','author_id',$au,$r['author_id']??'');
        input_field('ЧПУ (автоматически, если пусто)','slug',$r['slug']??'');
        image_field('Главное изображение','cover',$r);
        echo '<label><input type="checkbox" name="show_cover" value="1"'.((int)($r['show_cover']??1)===1?' checked':'').'> Показывать обложку в начале статьи</label>';
        echo '<label>Текст материала</label><div class="toolbar"><button type="button" data-cmd="bold">Ж</button><button type="button" data-cmd="italic">К</button><button type="button" data-cmd="heading">H2</button><button type="button" data-cmd="insertUnorderedList">Список</button><button type="button" data-cmd="link">Ссылка</button><button type="button" id="insert-image">Изображение</button><button type="button" id="preview">Предпросмотр</button></div><div id="editor" contenteditable="true">'.clean_html($r['content']??'').'</div><textarea name="content" id="source" hidden>'.h($r['content']??'').'</textarea>';
        input_field('Дата публикации (UTC; пусто — автоматически)','date',isset($r['date'])?str_replace(' ','T',substr($r['date'],0,16)):'','datetime-local');
        options('Статус','status',['draft'=>'Черновик','published'=>'Опубликовано'],$r['status']??'draft');
    }
    echo '<button name="action" value="save">Сохранить</button></form>';
    if ($id) echo '<form method="post" class="delete-form"><input type="hidden" name="csrf" value="'.h(csrf()).'"><button class="danger" name="action" value="delete">Удалить запись</button></form>';
} else {
    $search=trim((string)($_GET['q']??'')); $where=[]; $params=[];
    $name=$section==='authors'?'name':'title';
    if ($search!=='') { $where[]='`'.$name.'` LIKE ?'; $params[]='%'.$search.'%'; }
    $filterRub=(int)($_GET['rub']??0); $filterStatus=$_GET['status']??''; $filterKind=$_GET['kind']??'';
    echo '<div class="actions"><a class="button" href="?section='.h($section).'&edit=1">Добавить</a><form method="get" class="filters"><input type="hidden" name="section" value="'.h($section).'"><input name="q" placeholder="Поиск" value="'.h($search).'">';
    if ($section==='articles') {
        $opts=[0=>'Все рубрики']; foreach($db->query('SELECT id,title FROM rubrics ORDER BY title') as $v) $opts[$v['id']]=$v['title'];
        options('Рубрика','rub',$opts,$filterRub); options('Статус','status',[''=>'Все','draft'=>'Черновики','published'=>'Опубликовано'],$filterStatus);
        options('Тип','kind',[''=>'Все','article'=>'Статьи','news'=>'Новости'],$filterKind);
        if (in_array($filterKind,['article','news'],true)) { $where[]='kind=?'; $params[]=$filterKind; }
        if ($filterRub) { $where[]='rub_id=?'; $params[]=$filterRub; }
        if (in_array($filterStatus,['draft','published'],true)) { $where[]='status=?'; $params[]=$filterStatus; }
    }
    echo '<button>Найти</button></form></div>';
    $page=max(1,min(100000,(int)($_GET['page']??1))); $offset=($page-1)*50;
    $order=match($section){'rubrics'=>'sort_order,id','authors'=>'name,id',default=>'id DESC'};
    $q=$db->prepare('SELECT * FROM '.$section.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY '.$order.' LIMIT 51 OFFSET '.$offset); $q->execute($params); $rows=$q->fetchAll();
    echo '<div class="table-wrap"><table><thead><tr><th>ID</th><th>'.($section==='authors'?'Имя':'Название').'</th><th>ЧПУ</th>';
    if($section==='articles') echo '<th>Тип</th><th>Статус</th><th>Дата</th>';
    if($section==='rubrics') echo '<th>Родитель</th><th>Порядок</th>';
    echo '</tr></thead><tbody>';
    foreach(array_slice($rows,0,50) as $v) {
        echo '<tr><td>'.h($v['id']).'</td><td><a href="?section='.h($section).'&edit=1&id='.h($v['id']).'">'.h($v[$name]!==''?$v[$name]:'Без заголовка').'</a></td><td>'.h($v['slug']).'</td>';
        if($section==='articles') echo '<td>'.($v['kind']==='news'?'Новость':'Статья').'</td><td>'.h($v['status']).'</td><td>'.h($v['date']).'</td>';
        if($section==='rubrics') echo '<td>'.h($v['parent_id']??'—').'</td><td>'.h($v['sort_order']).'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>'; if (!$rows) echo '<p>Записей пока нет.</p>';
    foreach ([$page-1=>'← Назад',$page+1=>'Далее →'] as $n=>$label) if ($n>=1 && ($n<$page||count($rows)>50)) echo '<a class="page" href="?'.h(http_build_query(['section'=>$section,'q'=>$search,'rub'=>$filterRub,'status'=>$filterStatus,'kind'=>$filterKind,'page'=>$n])).'">'.h($label).'</a>';
}
bottom();
