<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require __DIR__.'/../admin/reader-profile.php';
require __DIR__.'/../admin/reader-karma.php';
ini_set('display_errors','0');reader_headers();
if(!reader_canonical()||($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
try{
    $a=reader_current();
    if(!$a||!rp_csrf($_POST['csrf']??null,$_SESSION['csrf']??null)){http_response_code(403);exit;}
    $db=db();$action=$_POST['action']??null;
    if(in_array($action,['positive','negative'],true)&&is_string($_POST['person']??null)){
        rk_set($db,$a['id'],$_POST['person'],$action==='positive'?1:-1);
        session_write_close();reader_redirect('/auth/network.php?person='.rawurlencode($_POST['person']));
    }
    if($action==='revoke'&&is_string($_POST['rating']??null)){
        rk_revoke($db,$a['id'],$_POST['rating']);
        session_write_close();reader_redirect('/auth/profile.php');
    }
    throw new InvalidArgumentException('Недействительный запрос.');
}catch(InvalidArgumentException $e){reader_page('Карма','<p>'.h($e->getMessage()).'</p><p><a href="/auth/profile.php">Личный кабинет</a></p>',422,'profile');}
catch(Throwable $e){error_log('Reader karma: '.get_class($e));reader_page('Карма недоступна','<p>Попробуйте позже.</p>',503);}
