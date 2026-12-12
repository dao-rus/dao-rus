<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
ini_set('display_errors','0');
reader_headers();
if(!reader_canonical()){http_response_code(404);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
try {
    $a=reader_current();
    if(!$a){http_response_code(404);exit;}
    session_write_close();
    $photo=reader_avatar_read(db(),$a['id']);
    if($photo===null){http_response_code(404);exit;}
    header('Content-Type: image/webp');
    header('Content-Length: '.strlen($photo));
    echo $photo;
}catch(Throwable $e){error_log('Reader avatar read failed: '.get_class($e));http_response_code(503);}
