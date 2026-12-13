<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require __DIR__.'/../admin/reader-code.php';
require __DIR__.'/../admin/reader-code-ui.php';
ini_set('display_errors','0');reader_headers();
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!reader_canonical()){if($method!=='GET'){http_response_code(400);exit;}reader_redirect('/auth/code.php');}
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');http_response_code(405);exit;}
try{
    $a=reader_current();$csrf=$a?$_SESSION['csrf']:'';$db=db();$error='';$status=200;
    if($method==='POST'){
        if(!$a||!rp_csrf($_POST['csrf']??null,$csrf)){http_response_code(403);exit;}
        try{cd_change($db,$a['id'],$_POST);session_write_close();reader_redirect(cd_url($_POST['section']));}
        catch(InvalidArgumentException $e){$error=$e->getMessage();$status=422;}
    }
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    $open=$method==='POST'?($_POST['section']??null):($_GET['section']??null);
    if(cd_section($db,$open)===null)$open=null;
    $sort=($_GET['sort']??null)==='top'?'top':'latest';
    $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000]])?:1;
    $unread=$a?cd_unread($db,$a['id']):[];
    $html='<p class="lead">Нормативное основание ДАО Русь. Канонический текст отделён от комментариев и рекомендаций.</p>';
    if($error!=='')$html.='<p class="rp-error" role="alert">'.h($error).'</p>';
    $html.='<section class="cd-tier"><h2>1-я ступень. Основные правила</h2><p class="rp-muted">Канон · версия 0.1</p><ol class="cd-rules">';
    foreach(cd_canon() as $key=>$body)$html.='<li id="'.h($key).'"><p class="cd-rule">'.h($body).'</p>'.cd_discussion($db,$a,$csrf,$key,1,$open,$sort,$page,$unread).'</li>';
    $html.='</ol><section id="dao-code-all"><h3>Кодекс в целом</h3><p>Толкования и практика применения — отдельный живой слой. Популярность комментария не изменяет канонический текст.</p>'.cd_discussion($db,$a,$csrf,'dao-code-all',1,$open,$sort,$page,$unread).'</section></section>';
    $html.='<section class="cd-tier"><h2>2-я ступень. Рекомендации</h2><p>Рекомендательные правила жизни, политики и других сфер. Они не имеют статуса основных правил Кодекса.</p>';
    $rows=cd_recommendations($db);
    if(!$rows)$html.='<p class="rp-muted">Рекомендации пока не опубликованы.</p>';
    $groups=[];foreach($rows as $r)$groups[$r['category']][]=$r;
    foreach($groups as $category=>$items){
        $html.='<section class="cd-category"><h3>'.h($category).'</h3>';
        foreach($items as $r){
            $key='rec-'.$r['id'];$html.='<article class="cd-recommendation" id="'.h($key).'"><h4>'.h($r['title']).'</h4><p class="rp-muted">Рекомендация · редакция '.h($r['version']).'</p><p class="cd-text">'.h($r['body']).'</p>';
            if($r['decision_ref']!=='')$html.='<p class="rp-muted">Основание: '.h($r['decision_ref']).'</p>';
            $html.=cd_discussion($db,$a,$csrf,$key,(int)$r['version'],$open,$sort,$page,$unread).'</article>';
        }
        $html.='</section>';
    }
    $html.='</section>';
    reader_page('Кодекс ДАО Русь',$html,$status,$a?'code':null);
}catch(Throwable $e){error_log('Reader code: '.get_class($e));reader_page('Кодекс недоступен','<p>Попробуйте позже.</p>',503);}
