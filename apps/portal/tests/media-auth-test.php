<?php
declare(strict_types=1);
// Exercise admin entrypoint in isolated CLI session; never use production sessions.
if(PHP_SAPI!=='cli')exit(1);
$mode=$argv[1]??'';
$dir=sys_get_temp_dir().'/portal-media-auth-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
ini_set('session.save_path',$dir);
session_name('rus_admin');
session_start();
if($mode!=='anonymous')$_SESSION=['admin'=>true,'last'=>time(),'csrf'=>str_repeat('a',64)];
if($mode==='expired')$_SESSION['last']=time()-3601;
session_write_close();
register_shutdown_function(function()use($dir){foreach(glob($dir.'/*')?:[] as $f)unlink($f);rmdir($dir);});
$_SERVER['HTTPS']='on';
$_SERVER['REQUEST_METHOD']=in_array($mode,['anonymous','expired','token'],true)?'GET':'POST';
$_GET=['section'=>'media','api'=>'1'];
$_POST=[];
if($mode==='token')$_GET['csrf']='1';
if($mode==='oversize')$_SERVER['CONTENT_LENGTH']=PHP_INT_MAX;
if($mode==='csrf')$_POST['csrf']='bad';
require __DIR__.'/../admin/index.php';
