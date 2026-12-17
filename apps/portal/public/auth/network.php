<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require __DIR__.'/../admin/reader-profile.php';
require_once __DIR__.'/../admin/reader-network.php';
require __DIR__.'/../admin/reader-signals.php';
require __DIR__.'/../admin/reader-trust.php';
require_once __DIR__.'/../admin/reader-karma.php';
ini_set('display_errors','0');
reader_headers();
if(!reader_canonical()){reader_redirect('/auth/network.php');}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
try{
    $a=reader_current();
    if(!$a)reader_redirect('/auth/start.php?next=%2Fauth%2Fprofile.php');
    $csrf=$_SESSION['csrf'];session_write_close();$db=db();
    $section=($_GET['view']??null)==='cells'||isset($_GET['city'])?'cells':'network';
    $html='';
    if(isset($_GET['person'])){
        $person=$_GET['person'];
        $p=rn_public_id($person)?rn_person($db,$person):null;
        if(!$p)reader_page('Профиль не найден','<p>Профиль недоступен.</p>',404,'network');
        $photo=rn_photo($p['name'],!empty($p['has_avatar'])?'/auth/network-avatar.php?person='.$p['public_id']:null);
        $html='<div class="rp-identity">'.$photo.'<div><h2>'.h($p['name']).'</h2>';
        if($p['username']!==null&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$p['username']))$html.='<p><a href="https://t.me/'.h($p['username']).'" rel="noreferrer">@'.h($p['username']).'</a></p>';
        $html.='</div></div>';
        $joined=rn_dao_joined_text(rn_dao_joined($db,$p['public_id'],static fn(string $id)=>reader_roster($id)['dao_joined_at']??null));
        if($joined!==null)$html.='<p><strong>В ДАО:</strong> '.h($joined).'</p>';
        if($p['bio']!==' '&&!empty($p['bio']))$html.='<section class="rp-section"><h2>О себе</h2><p class="rn-bio">'.h($p['bio']).'</p></section>';
        if($p['city'])$html.='<p><strong>Сота:</strong> <a href="'.h(rn_link(['city'=>$p['city']])).'">'.h($p['city']).'</a></p>';
        if($p['occupation'])$html.='<p><strong>Род занятий:</strong> '.h($p['occupation']).'</p>';
        if($p['interests']){
            $html.='<section class="rp-section"><h2>Интересы</h2><div class="rn-tags">';
            foreach($p['interests'] as $label)$html.='<a href="'.h(rn_link(['interest'=>$label])).'">'.h($label).'</a>';
            $html.='</div></section>';
        }
        if($p['resources']){
            $html.='<section class="rp-section"><h2>Ресурсы в сети</h2><ul class="rn-resources">';
            foreach($p['resources'] as $url)$html.='<li><a href="'.h($url).'" rel="noreferrer">'.h($url).'</a></li>';
            $html.='</ul></section>';
        }
        $html.=rt_other_ui($db,$a['id'],$p['public_id'],$csrf);
        $html.=rk_other_ui($db,$a['id'],$p['public_id'],$csrf);
        $signals=rs_person($db,$p['public_id']);
        if($signals){$html.='<section class="rp-section"><h2>Записи</h2>';foreach($signals as $s)$html.=rs_card($s);$html.='</section>';}
        reader_page('Профиль участника',$html,200,'network');
    }
    if(in_array($_GET['view']??null,['cells','interests'],true)&&!isset($_GET['city'])&&!isset($_GET['interest'])){
        $cities=$_GET['view']==='cells';$groups=rn_groups($db,$cities,$a['id']);
        $html='<p class="rp-muted">'.($cities?'Соты формируются по месту жительства.':'Сообщества формируются по общим интересам.').' Число рядом с названием — количество участников.</p>';
        if(!$groups)$html.='<p>Пока нет доступных сообществ. <a href="/auth/profile.php">Заполнить профиль</a>.</p>';
        else{
            $html.='<ul class="rn-groups">';
            foreach($groups as $g)$html.='<li><a href="'.h(rn_link([$cities?'city':'interest'=>$g['label']])).'">'.h($g['label']).'</a>'.(!empty($g['mine'])?' <small class="rp-muted">Ваше сообщество</small>':'').'<span>'.h($g['total']).'</span></li>';
            $html.='</ul>';
        }
        reader_page($cities?'Соты':'Сообщества интересов',$html,200,$cities?'cells':'network');
    }
    $filters=rn_filters($_GET);$page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000]])?:1;
    $title=isset($filters['city'])?'Сота: '.$filters['city']:(isset($filters['interest'])?'Интерес: '.$filters['interest']:'Сеть');
    $html='<p><a href="/auth/network.php">Все участники</a> · <a href="/auth/network.php?view=interests">Сообщества интересов</a> · <a href="/auth/network.php?view=cells">Соты</a></p><form class="rn-search" method="get" action="/auth/network.php">';
    foreach(['city','interest'] as $k)if(isset($filters[$k]))$html.='<input type="hidden" name="'.$k.'" value="'.h($filters[$k]).'">';
    $html.='<input name="q" maxlength="100" aria-label="Имя или Telegram" placeholder="Имя или Telegram" value="'.h($filters['q']??'').'"><button type="submit">Найти</button></form>';
    $own=rn_own_group($db,$a['id'],$filters);
    if($own!==null){
        $name=rp_name($db,$a['id'],$a['name']);$photo=rn_photo($name,reader_avatar_exists($db,$a['id'])?'/auth/avatar.php':null);
        $html.='<article class="rn-person"><a href="/auth/profile.php" aria-label="Мой профиль">'.$photo.'</a><div><h3><a href="/auth/profile.php">'.h($name).'</a> (вы)</h3></div></article>';
    }
    $rows=rn_list($db,$filters,$page,$own!==null?$a['id']:null);$more=count($rows)>50;$rows=array_slice($rows,0,50);
    if(!$rows)$html.=$own!==null?'<p>Других участников пока нет.</p>':'<p>Участники не найдены. <a href="/auth/profile.php">Настроить свой профиль</a>.</p>';
    foreach($rows as $p){
        $href=rn_link(['person'=>$p['public_id']]);$photo=rn_photo($p['name'],!empty($p['has_avatar'])?'/auth/network-avatar.php?person='.$p['public_id']:null);
        $html.='<article class="rn-person"><a href="'.h($href).'" aria-label="Открыть профиль">'. $photo.'</a><div><h3><a href="'.h($href).'">'.h($p['name']).'</a></h3>';
        if($p['username'])$html.='<p>@'.h($p['username']).'</p>';
        if($p['city'])$html.='<p><a href="'.h(rn_link(['city'=>$p['city']])).'">'.h($p['city']).'</a></p>';
        if($p['occupation'])$html.='<p>'.h($p['occupation']).'</p>';
        $html.='</div></article>';
    }
    if($page>1||$more){
        $html.='<p class="rn-pagination">';
        if($page>1)$html.='<a href="'.h(rn_link($filters+['page'=>$page-1])).'">← Назад</a> ';
        if($more&&$page<1000)$html.='<a href="'.h(rn_link($filters+['page'=>$page+1])).'">Далее →</a>';
        $html.='</p>';
    }
    reader_page($title,$html,200,$section);
}catch(InvalidArgumentException $e){reader_page('Сеть','<p>'.h($e->getMessage()).'</p><p><a href="/auth/network.php">В сеть</a></p>',400,'network');}
catch(Throwable $e){error_log('Reader network: '.get_class($e));reader_page('Сеть недоступна','<p>Попробуйте позже.</p>',503);}
