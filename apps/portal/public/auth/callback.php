<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
ini_set('display_errors','0');
reader_headers();
if(!reader_canonical()){http_response_code(400);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
try {
    reader_session();
    $flow=$_SESSION['flow']??null;
    $state=$_GET['state']??null;$code=$_GET['code']??null;
    if(!is_array($flow)||($flow['expires']??0)<time()||!is_string($state)||!hash_equals($flow['state'],$state)){
        reader_page('Вход не завершён','<p>Срок авторизации истёк или запрос недействителен.</p><p><a href="/auth/start.php">Повторить вход</a></p>',400);
    }
    unset($_SESSION['flow']);
    if(isset($_GET['error']))reader_page('Вход отменён','<p><a href="/auth/start.php">Повторить вход</a></p>');
    if(!is_string($code)||strlen($code)>4096||$code===''||preg_match('/[\x00-\x20\x7f]/',$code))throw new RuntimeException('Invalid code');
    // Keep the flow session locked until code exchange is complete to prevent replay.
    $p=reader_exchange($code,$flow['verifier']);
    $db=db();reader_register($db,$p);
    require_once __DIR__.'/../admin/reader-economy.php';
    try{ra_event($db,$p['id'],'login');}catch(Throwable $e){error_log('Reader activity: '.get_class($e));}
    $avatarResult=reader_avatar_sync($db,$p);
    $avatarSource=$avatarResult==='download_failed'?reader_avatar_url($p['picture']??null):null;
    require_once __DIR__.'/../admin/reader-profile.php';
    $name=rp_name($db,$p['id'],$p['name']);
    if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
    $_SESSION=['reader'=>['id'=>$p['id'],'name'=>$name,'username'=>$p['username'],'expires'=>time()+READER_TTL],'csrf'=>reader_b64(random_bytes(32))];
    $next=reader_return($flow['return']);
    if($avatarSource!==null)$_SESSION['avatar_source']=['url'=>$avatarSource,'expires'=>time()+120,'ticket'=>bin2hex(random_bytes(32)),'next'=>$next];
    session_write_close();
    reader_redirect($avatarSource!==null?'/auth/avatar-sync.php':$next);
}catch(Throwable $e){
    error_log('Reader login callback: '.get_class($e));
    reader_page('Не удалось войти','<p>Попробуйте авторизоваться ещё раз.</p><p><a href="/auth/start.php">Войти через Telegram</a></p>',502);
}
