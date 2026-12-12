<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require __DIR__.'/../admin/reader-profile.php';
ini_set('display_errors','0');
reader_headers();
header('Content-Type: application/json; charset=UTF-8');
if(!reader_canonical()||($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
function ra_result(int $status): never {
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    http_response_code($status);
    echo json_encode(['ok'=>$status===200]);exit;
}
try{
    $a=reader_current();
    $pending=reader_avatar_pending($_SESSION['avatar_source']??null);
    if(!$a||!$pending||!rp_csrf($_POST['csrf']??null,$_SESSION['csrf']??null)||!rp_csrf($_POST['ticket']??null,$pending['ticket']))ra_result(403);
    // One import attempt for this successful login. No general upload/delete API.
    unset($_SESSION['avatar_source']);
    $f=$_FILES['avatar']??null;
    if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_int($f['size']??null)||$f['size']<1||$f['size']>2097152||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name']))ra_result(422);
    $bytes=file_get_contents($f['tmp_name'],false,null,0,2097153);
    $photo=is_string($bytes)?reader_avatar_webp($bytes):null;
    if($photo===null)ra_result(422);
    reader_avatar_store(db(),$a['id'],$photo);ra_result(200);
}catch(Throwable $e){error_log('Reader avatar import: '.get_class($e));ra_result(503);}
