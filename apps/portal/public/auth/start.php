<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
ini_set('display_errors','0');
reader_headers();
if(!reader_canonical())reader_redirect('/auth/start.php?next='.rawurlencode(reader_return($_GET['next']??null)));
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
try {
    reader_session();
    $state=reader_b64(random_bytes(32));$verifier=reader_b64(random_bytes(64));
    $_SESSION['flow']=['state'=>$state,'verifier'=>$verifier,'expires'=>time()+600,'return'=>reader_return($_GET['next']??null)];
    session_write_close();
    header('Location: '.reader_login_url($state,$verifier),true,303);exit;
}catch(Throwable $e){error_log('Reader login start: '.get_class($e));reader_page('Вход недоступен','<p>Попробуйте позже.</p>',503);}
