<?php
declare(strict_types=1);
// Only use the picture claim from a verified Telegram ID token.
function reader_avatar_url(mixed $value): ?string {
    if(!is_string($value)||strlen($value)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$value))return null;
    $u=parse_url($value);
    if(!is_array($u)||($u['scheme']??null)!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['port'])||isset($u['fragment']))return null;
    $host=strtolower($u['host']??'');$path=$u['path']??'';
    if(!(preg_match('/^cdn[0-9]{0,3}\.telesco\.pe$/D',$host)&&str_starts_with($path,'/file/'))
        &&!($host==='t.me'&&str_starts_with($path,'/i/userpic/')))return null;
    if(!preg_match('~^/[A-Za-z0-9_./%+=-]+$~D',$path))return null;
    return $value;
}
function reader_avatar_webp(string $bytes): ?string {
    if($bytes===''||strlen($bytes)>2097152)return null;
    $info=@getimagesizefromstring($bytes);
    if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true))return null;
    [$w,$h]=$info;
    if($w<1||$h<1||$w>2048||$h>2048||$w*$h>4194304)return null;
    $source=@imagecreatefromstring($bytes);
    if(!$source)return null;
    $side=min($w,$h);$size=min(256,$side);$target=imagecreatetruecolor($size,$size);
    if(!$target)return null;
    imagealphablending($target,false);imagesavealpha($target,true);
    imagecopyresampled($target,$source,0,0,intdiv($w-$side,2),intdiv($h-$side,2),$size,$size,$side,$side);
    ob_start();
    try{$ok=imagewebp($target,null,82);$out=ob_get_contents();}
    finally{ob_end_clean();imagedestroy($source);imagedestroy($target);}
    return $ok&&is_string($out)&&strlen($out)>0&&strlen($out)<=262144?$out:null;
}
function reader_avatar_download(string $url): ?string {
    $deadline=microtime(true)+6;
    for($hop=0;$hop<=2;$hop++){
        $url=reader_avatar_url($url);
        if($url===null)return null;
        $ms=(int)(($deadline-microtime(true))*1000);if($ms<100)return null;
        $ch=curl_init($url);$data='';
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT_MS=>min(2000,$ms),CURLOPT_TIMEOUT_MS=>$ms,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$data):int {
                if(strlen($data)+strlen($chunk)>2097152)return 0;
                $data.=$chunk;return strlen($chunk);
            }]);
        $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        $next=curl_getinfo($ch,CURLINFO_REDIRECT_URL);curl_close($ch);
        if(!$ok)return null;
        if($status===200)return reader_avatar_webp($data);
        if(!in_array($status,[301,302,303,307,308],true)||!is_string($next)||reader_avatar_url($next)===null)return null;
        $url=$next;
    }
    return null;
}
function reader_avatar_sync(PDO $db,array $p): string {
    // Preserve the last saved photo if Telegram fails or shares no photo.
    // Retry automatically on the next successful login.
    try{
        $picture=$p['picture']??null;
        if($picture===null||$picture==='')return 'missing';
        if(reader_avatar_url($picture)===null)return 'unsupported';
        if(($photo=reader_avatar_download($picture))===null)return 'download_failed';
        reader_avatar_store($db,$p['id'],$photo);
        return 'saved';
    }catch(Throwable $e){error_log('Reader avatar sync failed: '.get_class($e));return 'download_failed';}
}
function reader_avatar_store(PDO $db,string $id,string $photo): void {
    if(reader_avatar_read($db,$id)===$photo)return;
    $q=$db->prepare('INSERT INTO portal_reader_avatars(telegram_user_id,avatar_webp,updated_at) VALUES (?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE avatar_webp=VALUES(avatar_webp),updated_at=UTC_TIMESTAMP()');
    $q->execute([$id,$photo]);
}
function reader_avatar_remove(PDO $db,string $id): void {
    $q=$db->prepare('DELETE FROM portal_reader_avatars WHERE telegram_user_id=?');$q->execute([$id]);
}
function reader_avatar_exists(PDO $db,string $id): bool {
    $q=$db->prepare('SELECT 1 FROM portal_reader_avatars WHERE telegram_user_id=?');$q->execute([$id]);return (bool)$q->fetchColumn();
}
function reader_avatar_read(PDO $db,string $id): ?string {
    $q=$db->prepare('SELECT avatar_webp FROM portal_reader_avatars WHERE telegram_user_id=?');$q->execute([$id]);$v=$q->fetchColumn();
    return is_string($v)&&$v!==''?$v:null;
}
function reader_avatar_pending(mixed $value): ?array {
    if(!is_array($value)||!is_int($value['expires']??null)||$value['expires']<=time()
        ||!is_string($value['ticket']??null)||!preg_match('/^[a-f0-9]{64}$/D',$value['ticket'])
        ||!is_string($value['next']??null)||reader_avatar_url($value['url']??null)===null)return null;
    return $value;
}
