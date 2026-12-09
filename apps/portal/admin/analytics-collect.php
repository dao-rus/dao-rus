<?php
declare(strict_types=1);
require __DIR__.'/lib.php';
require __DIR__.'/analytics-lib.php';
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
function analytics_finish(int $code): never {http_response_code($code);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')analytics_finish(405);
$host=strtolower($_SERVER['HTTP_HOST']??'');
if(!in_array($host,['dao.h1n.ru','www.dao.h1n.ru','daorus.org','www.daorus.org'],true)||empty($_SERVER['HTTPS'])||$_SERVER['HTTPS']==='off'||($_SERVER['HTTP_ORIGIN']??'')!=='https://'.$host)analytics_finish(403);
if(isset($_SERVER['HTTP_SEC_FETCH_SITE'])&&$_SERVER['HTTP_SEC_FETCH_SITE']!=='same-origin')analytics_finish(403);
if(isset($_COOKIE['rus_admin'])||($_SERVER['HTTP_DNT']??'')==='1'||($_SERVER['HTTP_SEC_GPC']??'')==='1')analytics_finish(204);
if(!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json'))analytics_finish(415);
if((int)($_SERVER['CONTENT_LENGTH']??0)>2048)analytics_finish(413);
$ua=$_SERVER['HTTP_USER_AGENT']??'';
if(analytics_bot($ua))analytics_finish(204);
try{
    $raw=file_get_contents('php://input',false,null,0,2049);
    if(strlen($raw)>2048)analytics_finish(413);
    $d=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if(!is_array($d)||!is_string($d['event']??null)||!is_string($d['page']??null)||!in_array($d['event'],['view','entrance'],true)||strlen($d['page'])>40||($d['event']==='entrance'&&$d['page']!=='join'))analytics_finish(400);
    if(!analytics_page_valid($d['page']))analytics_finish(400);
    $ok=analytics_record(analytics_open(),analytics_day(),$_SERVER['REMOTE_ADDR']??'',$ua,$d['event'],$d['page'],analytics_source($d['source']??null),analytics_country($_SERVER),$d['referrer']??null,$d['utm']??null);
    analytics_finish($ok?200:204);
}catch(JsonException $e){analytics_finish(400);}
catch(Throwable $e){error_log('Portal analytics collection failed: '.get_class($e));analytics_finish(503);}
