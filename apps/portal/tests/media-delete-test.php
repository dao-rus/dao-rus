<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/media-lib.php';
$db=db();$key=bin2hex(random_bytes(16));$path='/uploads/'.$key.'.webp';
$dir=PRIVATE_DIR.'/test-media-'.$key;$id=0;$author=0;$article=0;
function check_delete(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS: ".$label.PHP_EOL;}
mkdir($dir,0700);
try{
    $im=imagecreatetruecolor(8,8);
    foreach([$path,media_thumb($path)] as $p)media_write($im,$dir.'/'.basename($p),8);
    $q=$db->prepare('INSERT INTO media (path,title,alt) VALUES (?,?,?)');$q->execute([$path,'Test '.$key,'']);$id=(int)$db->lastInsertId();
    $q=$db->prepare("INSERT INTO authors (name,slug,bio,avatar) VALUES (?,?,?,?)");$q->execute(['Test '.$key,'test-'.$key,'',$path]);$author=(int)$db->lastInsertId();
    try{media_delete($db,$id,$dir);throw new RuntimeException('Used avatar deleted');}catch(InvalidArgumentException $e){check_delete(is_file($dir.'/'.basename($path)),'Referenced avatar protected');}
    $q=$db->prepare('DELETE FROM authors WHERE id=?');$q->execute([$author]);$author=0;
    $q=$db->prepare("INSERT INTO articles (title,`lead`,rub_id,author_id,content,slug,status,show_cover) VALUES ('Test','',NULL,NULL,?,?,'draft',0)");$q->execute(['<p><img src="'.$path.'"></p>','test-'.$key]);$article=(int)$db->lastInsertId();
    try{media_delete($db,$id,$dir);throw new RuntimeException('Draft image deleted');}catch(InvalidArgumentException $e){check_delete(is_file($dir.'/'.basename($path)),'Draft inline image protected');}
    $q=$db->prepare('DELETE FROM articles WHERE id=?');$q->execute([$article]);$article=0;
    media_delete($db,$id,$dir);
    $q=$db->prepare('SELECT COUNT(*) FROM media WHERE id=?');$q->execute([$id]);
    check_delete((int)$q->fetchColumn()===0,'Media database record removed');
    check_delete(!file_exists($dir.'/'.basename($path))&&!file_exists($dir.'/'.basename(media_thumb($path))),'Image and thumbnail removed');
    $id=0;echo "MEDIA_DELETE_OK\n";
}finally{
    foreach(['articles'=>$article,'authors'=>$author,'media'=>$id] as $t=>$i)if($i){$q=$db->prepare('DELETE FROM '.$t.' WHERE id=?');$q->execute([$i]);}
    foreach(glob($dir.'/*')?:[] as $f)unlink($f);rmdir($dir);
}
