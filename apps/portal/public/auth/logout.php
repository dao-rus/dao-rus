<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
ini_set('display_errors','0');
reader_headers();
if(!reader_canonical()){http_response_code(400);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);exit;}
try {
    $a=reader_current();$csrf=$_POST['csrf']??null;
    if(!$a||!is_string($csrf)||!is_string($_SESSION['csrf']??null)||!hash_equals($_SESSION['csrf'],$csrf)){http_response_code(403);exit;}
    $_SESSION=[];
    session_destroy();
    setcookie(READER_COOKIE,'',['expires'=>time()-3600,'path'=>'/','domain'=>'','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    reader_redirect('/');
}catch(Throwable $e){reader_page('Не удалось выйти','<p>Попробуйте позже.</p>',503);}
