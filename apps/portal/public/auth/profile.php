<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require_once __DIR__.'/../admin/reader-profile.php';
require_once __DIR__.'/../admin/reader-profile-ui.php';
require_once __DIR__.'/../admin/reader-network.php';
require_once __DIR__.'/../admin/reader-signals.php';
require_once __DIR__.'/../admin/reader-trust.php';
require_once __DIR__.'/../admin/reader-karma.php';
require_once __DIR__.'/../admin/reader-code.php';
ini_set('display_errors','0');
reader_headers();
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!reader_canonical()){if($method!=='GET'){http_response_code(400);exit;}reader_redirect('/auth/profile.php');}
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');http_response_code(405);exit;}
try {
    $a=reader_current();
    if(!$a){if($method==='POST'){http_response_code(403);exit;}reader_redirect('/auth/start.php?next=%2Fauth%2Fprofile.php');}
    $csrf=$_SESSION['csrf'];$db=db();$error='';$draft=[];$statusCode=200;
    if($method==='GET'){require_once __DIR__.'/../admin/reader-admission.php';reader_admission_sync($db,$a['id']);}
    if($method==='POST'){
        if(!rp_csrf($_POST['csrf']??null,$csrf)){http_response_code(403);exit;}
        try{
            if(($_POST['action']??null)==='network_settings'){
                $db->beginTransaction();try{rn_save($db,$a['id'],$_POST);ra_event($db,$a['id'],'network_settings');$db->commit();}
                catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
            }
            else rp_change($db,$a['id'],$_POST);
            $_SESSION['reader']['name']=rp_name($db,$a['id'],$a['name']);
            session_write_close();reader_redirect('/auth/profile.php?saved=1');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();$draft=$_POST;$statusCode=422;}
        catch(PDOException $e){error_log('Reader profile write failed: '.get_class($e));$error='Не удалось сохранить. Повторите попытку.';$draft=$_POST;$statusCode=503;}
    }
    $p=rp_load($db,$a['id']);$name=rp_name($db,$a['id'],$a['name']);
    $_SESSION['reader']['name']=$name;
    unset($_SESSION['avatar_notice'],$_SESSION['avatar_source']);
    session_write_close();
    $roster=reader_roster($a['id']);$photo=rn_photo($name);$n=rn_settings($db,$a['id']);
    try{if(reader_avatar_exists($db,$a['id'])){$photo=rn_photo($name,'/auth/avatar.php');}}catch(Throwable $e){error_log('Reader avatar status unavailable: '.get_class($e));}
    $html='<div class="rp-identity">'.$photo.'<div><h2>'.h($name).'</h2><p>'.($a['username']?'@'.h($a['username']):'Вы вошли через Telegram').'</p></div></div><section class="rp-section"><h2>Членство в группах</h2>';
    foreach(['dao'=>'ДАО Русь','hub'=>'Тени Руси'] as $k=>$label){
        $status=$roster[$k]??null;
        $html.='<p>'.h($label).': '.($status===true?'Участник':($status===false?'Не участник':'Нет данных')).'</p>';
    }
    $html.='<p class="rp-muted">Вход на портал не означает вступления в ДАО, принятия Кодекса или получения права голоса.</p></section>';
    if($error!=='')$html.='<p class="rp-error" role="alert">'.h($error).'</p>';
    elseif(($_GET['saved']??null)==='1')$html.='<p class="rp-notice" role="status">Изменения сохранены.</p>';
    $html.=cd_notice($db,$a['id']);
    $html.=rt_self_ui($db,$a['id'],$csrf);
    $html.=rk_self_ui($db,$a['id'],$csrf);
    $html.=rc_self_ui($a['id']);
    $html.=rd_self_ui($db,$a['id']);
    if(!empty($p['residence_name']))$html.='<p><strong>Моя сота:</strong> <a href="'.h(rn_link(['city'=>$p['residence_name']])).'">'.h($p['residence_name']).'</a></p>';
    $html.=rp_form($p,$csrf,$draft,$n);
    $html.=rs_matrix(rs_own($db,$a['id']));
    $html.=ra_self_ui($db,$a['id']);
    $html.='<form method="post" action="/auth/logout.php"><input type="hidden" name="csrf" value="'.h($csrf).'"><button type="submit" class="rp-secondary">Выйти</button></form>';
    reader_page('Личный кабинет',$html,$statusCode,'profile');
}catch(Throwable $e){error_log('Reader profile: '.get_class($e));reader_page('Личный кабинет недоступен','<p>Попробуйте позже.</p>',503);}
