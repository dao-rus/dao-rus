<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require_once __DIR__.'/../admin/reader-network.php';
ini_set('display_errors','0');
reader_headers();
if(!reader_canonical()||($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(404);exit;}
try{
    $a=reader_current();if(!$a){http_response_code(404);exit;}
    session_write_close();$id=$_GET['person']??null;
    $data=rn_public_id($id)?rn_avatar(db(),$id):null;
    if($data===null){http_response_code(404);exit;}
    header('Content-Type: image/webp');header('Content-Length: '.strlen($data));echo $data;
}catch(Throwable $e){error_log('Network avatar: '.get_class($e));http_response_code(503);}
