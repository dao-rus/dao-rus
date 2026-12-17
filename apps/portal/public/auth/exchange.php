<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require __DIR__.'/../admin/reader-profile.php';
require_once __DIR__.'/../admin/reader-network.php';
require __DIR__.'/../admin/reader-signals.php';
ini_set('display_errors','0');
reader_headers();
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!reader_canonical()){if($method!=='GET'){http_response_code(400);exit;}reader_redirect('/auth/exchange.php');}
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');http_response_code(405);exit;}
function rs_form(array $entry,string $csrf): string {
    $kind=rs_kind($entry['kind']);$t=rs_types()[$kind];$id=$entry['id']??'';
    $out='<p><a href="/auth/exchange.php?view=mine">← Мои записи</a></p><section class="rp-section"><h2>'.h($t[0].' '.$t[1]).'</h2><p>'.h($t[3]).'</p><form method="post" action="/auth/exchange.php"><input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="action" value="save"><input type="hidden" name="kind" value="'.h($kind).'"><input type="hidden" name="id" value="'.h($id).'"><label class="rp-field"><span>Заголовок</span><input name="label" required maxlength="120" value="'.h($entry['label']??'').'"></label><label class="rp-field"><span>Описание</span><textarea name="description" rows="7" maxlength="10000">'.h($entry['description']??'').'</textarea></label><label class="rp-field"><span>Кому видно</span><select name="visibility">';
    foreach(rs_visibility_options($kind) as $vis)$out.='<option value="'.$vis.'"'.($vis===($entry['visibility']??'private')?' selected':'').'>'.h(rs_visibility_labels()[$vis]).'</option>';
    $out.='</select></label><p class="rp-muted">Именные записи с видимостью «Вошедшим на портал» видны другим участникам. Анонимные записи не содержат ссылки на автора; не раскрывайте личность в тексте. Анонимный диалог, круг и поиск совпадений пока не подключены.</p><button type="submit">Сохранить</button></form></section>';
    return $out;
}
function rs_action_form(string $csrf,string $action,string $id,string $label): string {
    return '<form method="post" action="/auth/exchange.php"><input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="action" value="'.h($action).'"><input type="hidden" name="id" value="'.h($id).'"><button type="submit" class="rp-secondary">'.h($label).'</button></form>';
}
try{
    $a=reader_current();
    if(!$a){if($method==='POST'){http_response_code(403);exit;}reader_redirect('/auth/start.php?next=%2Fauth%2Fexchange.php');}
    $csrf=$_SESSION['csrf'];session_write_close();$db=db();$error='';$draft=null;$status=200;
    if($method==='POST'){
        if(!rp_csrf($_POST['csrf']??null,$csrf)){http_response_code(403);exit;}
        try{rs_change($db,$a['id'],$_POST);reader_redirect('/auth/exchange.php?view=mine&saved=1');}
        catch(InvalidArgumentException $e){$error=$e->getMessage();$status=422;}
        catch(PDOException $e){error_log('Reader signal write failed: '.get_class($e));$error='Не удалось сохранить. Повторите попытку.';$status=503;}
        if(($_POST['action']??null)==='save'){
            $draft=[];
            foreach(['id','kind','label','description','visibility'] as $k)$draft[$k]=is_string($_POST[$k]??null)?$_POST[$k]:'';
        }
    }
    $html='<div class="rs-links"><a href="/auth/exchange.php">Общий обмен</a> · <a href="/auth/exchange.php?view=mine">Мои записи</a> · <a href="/auth/exchange.php?view=archive">Архив</a></div>';
    if($error!=='')$html.='<p class="rp-error" role="alert">'.h($error).'</p>';
    elseif(($_GET['saved']??null)==='1')$html.='<p class="rp-notice" role="status">Изменения сохранены.</p>';
    if($draft!==null||isset($_GET['new'])||isset($_GET['edit'])){
        if($draft!==null)$entry=$draft;
        elseif(isset($_GET['edit'])){
            $id=$_GET['edit'];$entry=rs_id($id)?rs_own_item($db,$a['id'],$id):null;
            if(!$entry||$entry['status']!=='active')reader_page('Запись недоступна','<p>Запись не найдена или находится в архиве.</p>',404,'exchange');
        }else $entry=['kind'=>rs_kind($_GET['new']),'visibility'=>'private'];
        reader_page('Запись',$html.rs_form($entry,$csrf),$status,'exchange');
    }
    $view=($_GET['view']??null)==='archive'?'archive':((($_GET['view']??null)==='mine'||$method==='POST')?'mine':'network');
    $kind=isset($_GET['kind'])?rs_kind($_GET['kind']):null;
    $html.='<div class="rs-tabs"><a href="'.h(rs_href($view==='network'?[]:['view'=>$view])).'"'.($kind===null?' aria-current="page"':'').'>Все</a>';
    foreach(rs_types() as $key=>$t)$html.='<a href="'.h(rs_href(($view==='network'?[]:['view'=>$view])+['kind'=>$key])).'"'.($key===$kind?' aria-current="page"':'').'>'.h($t[0].' '.$t[1]).'</a>';
    $html.='</div>';
    if($kind!==null)$html.='<p>'.h(rs_types()[$kind][3]).'</p>';
    if($view==='mine'||$view==='archive'){
        $all=rs_own($db,$a['id']);
        if($view==='mine'){
            if($kind===null)$html.=rs_matrix($all);
            else $html.='<p><a class="rs-add" href="'.h(rs_href(['new'=>$kind])).'">Добавить запись</a></p>';
        }
        $rows=array_filter($all,static fn($s)=>($kind===null||$s['kind']===$kind)&&$s['status']===($view==='archive'?'archived':'active'));
        if(!$rows)$html.='<p class="rp-muted">Здесь пока нет записей.</p>';
        foreach($rows as $s){
            $html.=rs_card($s).'<div class="rs-actions"><span class="rp-muted">'.h(rs_visibility_labels()[$s['visibility']]).'</span>';
            if($view==='mine')$html.='<a href="'.h(rs_href(['edit'=>$s['id']])).'">Изменить</a>'.rs_action_form($csrf,'archive',$s['id'],'В архив');
            else $html.=rs_action_form($csrf,'restore',$s['id'],'Восстановить');
            $html.='</div>';
        }
        reader_page($view==='archive'?'Архив записей':'Мои записи',$html,$status,'exchange');
    }
    $search=rp_text($_GET['q']??'',120);$page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000]])?:1;
    $html.='<form class="rn-search" method="get" action="/auth/exchange.php">'.($kind===null?'':'<input type="hidden" name="kind" value="'.h($kind).'">').'<input name="q" maxlength="120" placeholder="Поиск по записям" aria-label="Поиск по записям" value="'.h($search).'"><button type="submit">Найти</button></form><p><a href="'.h(rs_href($kind!==null?['new'=>$kind]:['view'=>'mine'])).'">Добавить свою запись →</a></p>';
    $rows=rs_network($db,$kind,$search,$page);$more=count($rows)>50;$rows=array_slice($rows,0,50);
    if(!$rows)$html.='<p class="rp-muted">'.($kind==='dating'?'Записи «Ближе» не публикуются в общем обмене.':'Пока нет доступных записей.').'</p>';
    foreach($rows as $s)$html.=rs_card($s,true);
    $params=($kind!==null?['kind'=>$kind]:[])+($search!==''?['q'=>$search]:[]);
    if($page>1)$html.='<a href="'.h(rs_href($params+['page'=>$page-1])).'">← Назад</a> ';
    if($more&&$page<1000)$html.='<a href="'.h(rs_href($params+['page'=>$page+1])).'">Далее →</a>';
    reader_page('Обмен',$html,$status,'exchange');
}catch(InvalidArgumentException $e){reader_page('Обмен','<p>'.h($e->getMessage()).'</p><p><a href="/auth/exchange.php">Вернуться</a></p>',400,'exchange');}
catch(Throwable $e){error_log('Reader exchange: '.get_class($e));reader_page('Обмен недоступен','<p>Попробуйте позже.</p>',503);}
