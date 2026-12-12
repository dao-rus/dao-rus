<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
ini_set('display_errors','0');
reader_headers(true);
if(!reader_canonical())reader_redirect('/');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
try{
    $a=reader_current();
    if(!$a)reader_redirect('/');
    $pending=reader_avatar_pending($_SESSION['avatar_source']??null);
    if(!$pending){unset($_SESSION['avatar_source']);session_write_close();reader_redirect('/');}
    $next=reader_return($pending['next']);$csrf=$_SESSION['csrf'];
    session_write_close();
    // No controls in the cabinet. This is a bounded, automatic login step.
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="refresh" content="12;url='.h($next).'"><title>Вход выполнен — Русь</title><link rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/reader-auth.css?v=7"><script defer src="/reader-avatar.js?v=2"></script></head><body><main class="wrap reader-page"><p>Вход выполнен.</p><div hidden id="reader-avatar-sync" data-source="'.h($pending['url']).'" data-ticket="'.h($pending['ticket']).'" data-csrf="'.h($csrf).'" data-next="'.h($next).'"></div></main></body></html>';
}catch(Throwable $e){error_log('Reader avatar transition: '.get_class($e));reader_redirect('/');}
