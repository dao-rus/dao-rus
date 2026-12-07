<?php
declare(strict_types=1);
function media_path(string $p): bool { return preg_match('~^/uploads/[a-f0-9]{32}\\.webp$~D',$p)===1; }
function media_dir(): string { return dirname(__DIR__).'/uploads'; }
function media_thumb(string $p): string { return substr($p,0,-5).'-thumb.webp'; }
function media_resize(GdImage $im,int $max): GdImage {
    $w=imagesx($im); $h=imagesy($im); $scale=min(1,$max/max($w,$h));
    $nw=max(1,(int)round($w*$scale)); $nh=max(1,(int)round($h*$scale));
    $out=imagecreatetruecolor($nw,$nh);
    imagealphablending($out,false); imagesavealpha($out,true);
    imagefill($out,0,0,imagecolorallocatealpha($out,0,0,0,127));
    if(!imagecopyresampled($out,$im,0,0,0,0,$nw,$nh,$w,$h)) throw new RuntimeException('Resize failed');
    return $out;
}
function media_decode(string $file): GdImage {
    $info=@getimagesize($file);
    if(!$info || $info[0]*$info[1]>20000000 || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true))
        throw new InvalidArgumentException('Допустимы JPEG, PNG, WebP до 20 мегапикселей.');
    $im=match($info[2]){IMAGETYPE_JPEG=>@imagecreatefromjpeg($file),IMAGETYPE_PNG=>@imagecreatefrompng($file),IMAGETYPE_WEBP=>@imagecreatefromwebp($file)};
    if(!$im) throw new InvalidArgumentException('Не удалось прочитать изображение.');
    return $im;
}
function media_write(GdImage $im,string $path,int $max): void {
    $scaled=media_resize($im,$max);
    if(!imagewebp($scaled,$path,85)||!is_file($path)||!filesize($path)) throw new RuntimeException('Image write failed');
}
function media_meta(mixed $v): string {
    if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||mb_strlen($v)>255) throw new InvalidArgumentException('Название и ALT — до 255 символов.');
    return trim($v);
}
function media_upload(PDO $db,array $f,string $title='',string $alt='',bool $trustedLocal=false): array {
    $title=media_meta($title); $alt=media_meta($alt);
    if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||(!(PHP_SAPI==='cli'&&$trustedLocal&&is_file($f['tmp_name'])&&!is_link($f['tmp_name']))&&!is_uploaded_file($f['tmp_name']))||$f['size']>10*1024*1024) throw new InvalidArgumentException('Изображение не загружено или превышает 10 МБ.');
    if($title==='') $title=mb_substr(pathinfo(basename($f['name']),PATHINFO_FILENAME),0,255);
    $im=media_decode($f['tmp_name']); $dir=media_dir();
    if(!is_dir($dir)&&!mkdir($dir,0755,true)) throw new RuntimeException('Upload directory');
    $name=bin2hex(random_bytes(16)).'.webp'; $p='/uploads/'.$name;
    $full=$dir.'/'.$name; $thumb=$dir.'/'.basename(media_thumb($p));
    try {
        media_write($im,$full,1920); media_write($im,$thumb,320);
        $q=$db->prepare('INSERT INTO media (path,title,alt) VALUES (?,?,?)'); $q->execute([$p,$title,$alt]);
    } catch(Throwable $e){if(is_file($full))unlink($full);if(is_file($thumb))unlink($thumb);throw $e;}
    return ['id'=>(int)$db->lastInsertId(),'path'=>$p,'thumb'=>media_thumb($p),'title'=>$title,'alt'=>$alt];
}
function media_select(PDO $db,mixed $path): ?string {
    if($path==='')return null;
    if(!is_string($path)||!media_path($path))throw new InvalidArgumentException('Недопустимое изображение.');
    $q=$db->prepare('SELECT id FROM media WHERE path=?');$q->execute([$path]);
    if(!$q->fetchColumn()||!is_file(media_dir().'/'.basename($path)))throw new InvalidArgumentException('Изображение не найдено.');
    return $path;
}
function media_page(PDO $db,string $search,int $page): array {
    $offset=(max(1,min(100000,$page))-1)*30;
    $q=$db->prepare('SELECT id,path,title,alt,`date` FROM media WHERE title LIKE ? OR alt LIKE ? ORDER BY id DESC LIMIT 31 OFFSET '.$offset);
    $q->execute(['%'.$search.'%','%'.$search.'%']);$rows=$q->fetchAll();
    foreach($rows as &$r)$r['thumb']=media_thumb($r['path']);unset($r);
    return ['items'=>array_slice($rows,0,30),'more'=>count($rows)>30];
}
function media_usage(PDO $db,string $path): array {
    $q=$db->prepare('SELECT id,title FROM articles WHERE cover=? OR content LIKE ? ORDER BY id');$q->execute([$path,'%'.$path.'%']);$articles=$q->fetchAll();
    $q=$db->prepare('SELECT id,name FROM authors WHERE avatar=? ORDER BY id');$q->execute([$path]);
    return ['articles'=>$articles,'authors'=>$q->fetchAll()];
}

/** Serialize reference changes and media deletion across admin sessions. */
function media_lock(): mixed {
    $lock=fopen(PRIVATE_DIR.'/media.lock','c');
    if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('Media lock failed');
    return $lock;
}
function media_validate_content(PDO $db,string $html): void {
    preg_match_all('~<img\\b[^>]*\\bsrc="(/uploads/[a-f0-9]{32}\\.webp)"~i',$html,$matches);
    foreach(array_unique($matches[1]) as $path)media_select($db,$path);
}
function media_delete(PDO $db,int $id,?string $dir=null): void {
    $dir??=media_dir();
    $lock=media_lock();
    $moved=[];$committed=false;
    try{
        $db->beginTransaction();
        $q=$db->prepare('SELECT path FROM media WHERE id=? FOR UPDATE');$q->execute([$id]);$path=$q->fetchColumn();
        if(!is_string($path)||!media_path($path))throw new InvalidArgumentException('Изображение не найдено.');
        $usage=media_usage($db,$path);
        if($usage['articles']||$usage['authors'])throw new InvalidArgumentException('Изображение используется. Сначала уберите его из статей и профилей авторов.');
        foreach([$path,media_thumb($path)] as $p){
            $file=$dir.'/'.basename($p);
            if(!file_exists($file))continue;
            $tmp=PRIVATE_DIR.'/deleted-media-'.bin2hex(random_bytes(16));
            if(!rename($file,$tmp))throw new RuntimeException('Cannot move image');
            $moved[$file]=$tmp;
        }
        $q=$db->prepare('DELETE FROM media WHERE id=?');$q->execute([$id]);
        $db->commit();$committed=true;
    }finally{
        if(!$committed){
            if($db->inTransaction())$db->rollBack();
            foreach($moved as $file=>$tmp)if(!rename($tmp,$file))error_log('Media rollback failed: '.$tmp);
        }else{
            foreach($moved as $tmp)if(!unlink($tmp))error_log('Media cleanup failed: '.$tmp);
        }
        flock($lock,LOCK_UN);fclose($lock);
    }
}
