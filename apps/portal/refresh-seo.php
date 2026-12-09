<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
require __DIR__.'/admin/seo.php';
$root=realpath($argv[1]??'');
if(!$root||!is_file($root.'/index.php')||!is_file($root.'/admin/lib.php'))throw new RuntimeException('Invalid portal root');
function seo_write(string $path,string $data): void {
    if(is_file($path)&&file_get_contents($path)===$data)return;
    $tmp=tempnam(dirname($path),'.seo-');
    if($tmp===false)throw new RuntimeException('Cannot stage SEO file');
    try{
        if(file_put_contents($tmp,$data)!==strlen($data)||!chmod($tmp,0644)||!rename($tmp,$path))throw new RuntimeException('Cannot publish SEO file');
    }finally{if(is_file($tmp))unlink($tmp);}
}
$lock=fopen(PRIVATE_DIR.'/seo-refresh.lock','c');
if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit(0);
$origin=seo_origin();
$xml=seo_sitemap(db(),$origin);
seo_write($root.'/sitemap.xml',$xml);
seo_write($root.'/robots.txt',seo_robots($origin));
