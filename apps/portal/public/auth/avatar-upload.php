<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require __DIR__.'/../admin/reader-profile.php';
ini_set('display_errors','0');
reader_headers();
if(!reader_canonical()||($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
$json=($_POST['format']??null)==='json';
function ra_result(string $result,int $status,bool $json): never {
    $_SESSION['avatar_notice']=$result;
    if($result==='saved'||$result==='removed')unset($_SESSION['avatar_source']);
    session_write_close();
    if($json){header('Content-Type: application/json; charset=UTF-8');http_response_code($status);echo json_encode(['ok'=>$status===200,'result'=>$result]);exit;}
    reader_redirect('/auth/profile.php');
}
try{
    $a=reader_current();
    if(!$a||!rp_csrf($_POST['csrf']??null,$_SESSION['csrf']??null)){http_response_code(403);exit;}
    if(($_POST['action']??null)==='remove'){
        reader_avatar_remove(db(),$a['id']);ra_result('removed',200,$json);
    }
    if(($_POST['action']??null)!=='upload'){http_response_code(400);exit;}
    $f=$_FILES['avatar']??null;
    if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_int($f['size']??null)||$f['size']<1||$f['size']>2097152||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name']))ra_result('invalid_file',422,$json);
    $bytes=file_get_contents($f['tmp_name'],false,null,0,2097153);
    $photo=is_string($bytes)?reader_avatar_webp($bytes):null;
    if($photo===null)ra_result('invalid_file',422,$json);
    reader_avatar_store(db(),$a['id'],$photo);ra_result('saved',200,$json);
}catch(Throwable $e){error_log('Reader avatar upload: '.get_class($e));if(session_status()===PHP_SESSION_ACTIVE)ra_result('upload_failed',503,$json);http_response_code(503);}
