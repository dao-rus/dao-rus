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
// A second, server-side transport avoids the Telegram CDN and browser CORS.
// The URL is built exclusively from the private bot token and validated Bot API file path.
function reader_avatar_bot_request(string $token,string $operation,array $params,int $ms): ?string {
    if(!preg_match('/^[1-9][0-9]*:[A-Za-z0-9_-]+$/D',$token)||$ms<100)return null;
    $download=$operation==='file';
    if($download){
        $path=$params['file_path']??null;
        if(!is_string($path)||!preg_match('~^photos/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp)$~Di',$path))return null;
        $url='https://api.telegram.org/file/bot'.$token.'/'.$path;
    }else{
        if(!in_array($operation,['getUserProfilePhotos','getFile'],true))return null;
        $url='https://api.telegram.org/bot'.$token.'/'.$operation;
    }
    $limit=$download?2097152:65536;
    $ch=curl_init($url);$data='';
    $options=[CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT_MS=>min(2000,$ms),CURLOPT_TIMEOUT_MS=>$ms,
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$data,$limit):int {
            if(strlen($data)+strlen($chunk)>$limit)return 0;
            $data.=$chunk;return strlen($chunk);
        }];
    if(!$download)$options += [CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_POSTFIELDS=>json_encode($params,JSON_THROW_ON_ERROR)];
    curl_setopt_array($ch,$options);
    $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    return $ok&&$status===200?$data:null;
}
function reader_avatar_bot_photo(string $id,?callable $request=null): ?string {
    if(!preg_match('/^[1-9][0-9]{0,15}$/D',$id)||(int)$id>4503599627370495)return null;
    if($request===null){
        if(!defined('PRIVATE_DIR'))return null;
        $root=dirname(PRIVATE_DIR,2).'/teni-rusi-hub-private';
        if(!is_file($root.'/src/Bootstrap.php'))return null;
        require_once $root.'/src/Bootstrap.php';
        $token=\TeniRusi\configuration()['bot_token']??null;
        if(!is_string($token))return null;
        $request=static fn($op,$args,$ms)=>reader_avatar_bot_request($token,$op,$args,$ms);
    }
    $deadline=microtime(true)+6;
    $call=static function(string $op,array $args)use($request,$deadline): ?string {
        $ms=(int)(($deadline-microtime(true))*1000);
        return $ms>=100?$request($op,$args,$ms):null;
    };
    $json=static function(?string $raw): array {
        if($raw===null)return [];
        $r=json_decode($raw,true,32);
        return is_array($r)&&($r['ok']??false)===true&&is_array($r['result']??null)?$r['result']:[];
    };
    $r=$json($call('getUserProfilePhotos',['user_id'=>(int)$id,'limit'=>1]));
    $sizes=$r['photos'][0]??null;
    if(!is_array($sizes))return null;
    // Prefer the smallest photo at least 256 px, otherwise the largest available.
    $best=null;$rank=PHP_INT_MAX;
    foreach($sizes as $p){
        if(!is_array($p)||!is_string($p['file_id']??null)||strlen($p['file_id'])>512
            ||!is_int($p['width']??null)||!is_int($p['height']??null))continue;
        $side=min($p['width'],$p['height']);
        if($side<1||$side>2048||max($p['width'],$p['height'])>2048||($p['file_size']??0)>2097152)continue;
        $n=$side>=256?$side:10000-$side;
        if($n<$rank){$rank=$n;$best=$p['file_id'];}
    }
    if($best===null)return null;
    $r=$json($call('getFile',['file_id'=>$best]));
    $path=$r['file_path']??null;
    if(!is_string($path)||!preg_match('~^photos/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp)$~Di',$path)||($r['file_size']??0)>2097152)return null;
    $raw=$call('file',['file_path'=>$path]);
    return $raw!==null?reader_avatar_webp($raw):null;
}
function reader_avatar_sync(PDO $db,array $p,?callable $botPhoto=null,?callable $oidcPhoto=null): string {
    // Only the verified current account is supplied by the login callback.
    // Keep an existing photo on failure; never alter network visibility.
    $picture=$p['picture']??null;
    $url=reader_avatar_url($picture);
    $status=$picture===null||$picture===''?'missing':($url===null?'unsupported':'download_failed');
    try{
        $photo=$url!==null?($oidcPhoto??'reader_avatar_download')($url):null;
        if($photo===null)$photo=($botPhoto??'reader_avatar_bot_photo')($p['id']);
        if($photo===null)return $status;
        reader_avatar_store($db,$p['id'],$photo);
        return 'saved';
    }catch(Throwable $e){error_log('Reader avatar sync failed: '.get_class($e));return $status;}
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
