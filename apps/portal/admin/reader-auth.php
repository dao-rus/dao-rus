<?php
declare(strict_types=1);
// Reader accounts are deliberately separate from CMS administrators and DAO rights.
require_once __DIR__.'/reader-avatar.php';
require_once __DIR__.'/reader-core-nav.php';
const READER_ORIGIN = 'https://daorus.org';
const READER_CLIENT_ID = '8669261777';
const READER_REDIRECT = READER_ORIGIN.'/auth/callback.php';
const READER_ISSUER = 'https://oauth.telegram.org';
const READER_COOKIE = '__Host-rus_reader';
const READER_TTL = 2592000;
function reader_canonical(): bool {
    return strtolower($_SERVER['HTTP_HOST']??'')==='daorus.org' && !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off';
}
function reader_b64(string $v): string {return rtrim(strtr(base64_encode($v),'+/','-_'),'=');}
function reader_session(): void {
    if(session_status()===PHP_SESSION_ACTIVE) {
        if(session_name()!==READER_COOKIE)throw new RuntimeException('Wrong session namespace');
        return;
    }
    if(!reader_canonical())throw new RuntimeException('Canonical HTTPS required');
    $dir=PRIVATE_DIR.'/reader-sessions';
    if(!is_dir($dir))throw new RuntimeException('Reader sessions not installed');
    session_name(READER_COOKIE);
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    ini_set('session.use_trans_sid','0');
    ini_set('session.gc_maxlifetime',(string)READER_TTL);
    session_save_path($dir);
    session_set_cookie_params(['lifetime'=>READER_TTL,'path'=>'/','domain'=>'','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    if(!session_start())throw new RuntimeException('Reader session failed');
}
function reader_current(): ?array {
    if(!reader_canonical()||!isset($_COOKIE[READER_COOKIE]))return null;
    reader_session();
    $a=$_SESSION['reader']??null;
    if(!is_array($a)||!is_int($a['expires']??null)||$a['expires']<=time()){
        unset($_SESSION['reader']);
        return null;
    }
    return $a;
}
function reader_return(mixed $v): string {
    if(in_array($v,['/auth/profile.php','/auth/exchange.php','/auth/tokens.php','/auth/code.php'],true))return $v;
    if(!is_string($v)||strlen($v)>512||!preg_match('~^/(?:\?[^#]*)?$~D',$v))return '/';
    $query=parse_url($v,PHP_URL_QUERY);
    if(!is_string($query))return '/';
    parse_str($query,$params);
    $out=[];
    foreach(['page','article','rubric','author'] as $k){
        if(!array_key_exists($k,$params))continue;
        if(!is_string($params[$k])||!preg_match('/^[a-z0-9][a-z0-9_-]{0,199}$/D',$params[$k]))return '/';
        if($k==='page'&&$params[$k]!=='join')return '/';
        $out[$k]=$params[$k];break;
    }
    if(in_array($params['feed']??null,['articles','news'],true))$out['feed']=$params['feed'];
    return '/'.($out?'?'.http_build_query($out,'','&',PHP_QUERY_RFC3986):'');
}
function reader_login_url(string $state,string $verifier): string {
    return READER_ISSUER.'/auth?'.http_build_query([
        'client_id'=>READER_CLIENT_ID,'redirect_uri'=>READER_REDIRECT,
        'response_type'=>'code','scope'=>'openid profile','state'=>$state,
        'code_challenge'=>reader_b64(hash('sha256',$verifier,true)),'code_challenge_method'=>'S256'
    ],'','&',PHP_QUERY_RFC3986);
}
function reader_fetch_json(string $endpoint,?array $form=null): array {
    if(!in_array($endpoint,['/token','/.well-known/jwks.json'],true))throw new RuntimeException('Invalid provider endpoint');
    $ch=curl_init(READER_ISSUER.$endpoint);
    $data='';
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$data):int {
            if(strlen($data)+strlen($chunk)>262144)return 0;
            $data.=$chunk;return strlen($chunk);
        }]);
    if($form!==null){
        $secret=trim((string)file_get_contents(PRIVATE_DIR.'/telegram-oidc-secret.txt'));
        if($secret===''||strlen($secret)>1024||preg_match('/[\x00-\x20\x7f]/',$secret))throw new RuntimeException('Invalid Telegram credentials');
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($form,'','&',PHP_QUERY_RFC3986),
            CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_USERPWD=>READER_CLIENT_ID.':'.$secret,
            CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded','Accept: application/json']]);
    }
    $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    if(!$ok||$status!==200)throw new RuntimeException('Telegram endpoint failed: '.$status);
    $json=json_decode($data,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($json))throw new RuntimeException('Invalid provider response');
    return $json;
}
function reader_claims(string $jwt,array $jwks,?int $now=null): array {
    if(strlen($jwt)>16384)throw new RuntimeException('Oversize token');
    require_once PRIVATE_DIR.'/reader-auth-deps/vendor/autoload.php';
    // Trust only RSA signing keys delivered by Telegram over verified HTTPS.
    $keys=array_values(array_filter($jwks['keys']??[],static fn($k)=>is_array($k)&&($k['kty']??null)==='RSA'&&($k['alg']??null)==='RS256'&&($k['use']??'sig')==='sig'&&is_string($k['kid']??null)));
    if(!$keys)throw new RuntimeException('No supported Telegram keys');
    \Firebase\JWT\JWT::$leeway=30;
    $claims=(array)\Firebase\JWT\JWT::decode($jwt,\Firebase\JWT\JWK::parseKeySet(['keys'=>$keys],'RS256'));
    $now??=time();
    $aud=$claims['aud']??null;
    if(($claims['iss']??null)!==READER_ISSUER||!($aud===READER_CLIENT_ID||$aud===[READER_CLIENT_ID])
        ||!is_int($claims['iat']??null)||!is_int($claims['exp']??null)||$claims['iat']>$now+30
        ||$claims['iat']<$now-600||$claims['exp']<=$now||$claims['exp']<=$claims['iat'])throw new RuntimeException('Invalid ID token claims');
    $sub=$claims['sub']??null;$id=$claims['id']??null;
    // OIDC subject is NOT the Telegram numeric user ID. Never substitute one for the other.
    if(!is_string($sub)||!preg_match('/^[A-Za-z0-9._~-]{1,255}$/D',$sub)
        ||(!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]{0,15}$/D',(string)$id)
        ||(int)$id>4503599627370495)throw new RuntimeException('Missing or invalid Telegram identity');
    $name=$claims['name']??'';
    $name=is_string($name)&&mb_check_encoding($name,'UTF-8')?trim(preg_replace('/[\p{Cc}\p{Cf}]/u','',$name)??''):'';
    $name=mb_substr($name,0,255);
    $username=$claims['preferred_username']??null;
    if(!is_string($username)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username))$username=null;
    return ['id'=>(string)$id,'subject'=>$sub,'name'=>$name!==''?$name:($username?'@'.$username:'Telegram'),'username'=>$username,'picture'=>$claims['picture']??null];
}
function reader_exchange(string $code,string $verifier): array {
    $result=reader_fetch_json('/token',['grant_type'=>'authorization_code','code'=>$code,
        'redirect_uri'=>READER_REDIRECT,'client_id'=>READER_CLIENT_ID,'code_verifier'=>$verifier]);
    if(!is_string($result['id_token']??null))throw new RuntimeException('Missing ID token');
    return reader_claims($result['id_token'],reader_fetch_json('/.well-known/jwks.json'));
}
function reader_register(PDO $db,array $p): void {
    $db->beginTransaction();
    try {
        $q=$db->prepare('INSERT INTO portal_readers(telegram_user_id,oidc_subject,display_name,username,created_at,last_login_at) VALUES (?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE telegram_user_id=telegram_user_id');
        $q->execute([$p['id'],$p['subject'],$p['name'],$p['username']]);
        $q=$db->prepare('SELECT oidc_subject,bot_contact_at FROM portal_readers WHERE telegram_user_id=? FOR UPDATE');
        $q->execute([$p['id']]);$row=$q->fetch();$sub=$row['oidc_subject']??null;
        if(!$row||($sub!==null&&(!is_string($sub)||!hash_equals($sub,$p['subject']))))throw new RuntimeException('Reader identity conflict');
        $q=$db->prepare('UPDATE portal_readers SET oidc_subject=?,display_name=?,username=?,last_login_at=UTC_TIMESTAMP() WHERE telegram_user_id=?');
        $q->execute([$p['subject'],$p['name'],$p['username'],$p['id']]);
        $q=$db->prepare('SELECT public_id FROM portal_reader_network WHERE telegram_user_id=?');
        $q->execute([$p['id']]);
        if(!$q->fetchColumn()){
            $q=$db->prepare('INSERT INTO portal_reader_network(telegram_user_id,public_id,catalog_visible,updated_at) VALUES (?,?,?,UTC_TIMESTAMP())');
            $q->execute([$p['id'],bin2hex(random_bytes(16)),(int)($row['bot_contact_at']===null)]);
        }
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function reader_roster(string $id): ?array {
    try {
        $root=dirname(PRIVATE_DIR,2).'/teni-rusi-hub-private';
        require_once $root.'/src/Bootstrap.php';
        $c=\TeniRusi\configuration();$db=\TeniRusi\database($c);
        $hub=$c['hub_id'];$dao=null;
        foreach($c['extra_groups']??[] as $g)if(($g['key']??null)==='dao')$dao=$g['hub_id'];
        if(!$dao||$dao===$hub)return null;
        $q=$db->prepare('SELECT hub_id,is_member FROM trh_roster_membership WHERE telegram_user_id=? AND hub_id IN (?,?)');
        $q->execute([$id,$hub,$dao]);$out=['dao'=>null,'hub'=>null];
        foreach($q as $r)$out[$r['hub_id']===$dao?'dao':'hub']=(bool)$r['is_member'];
        return $out;
    }catch(Throwable $e){error_log('Reader roster unavailable: '.get_class($e));return null;}
}
function reader_headers(bool $avatarBrowser=false): void {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'".($avatarBrowser?"; script-src 'self'; connect-src 'self' https://*.telesco.pe https://t.me":''));
}
function reader_redirect(string $path): never {
    header('Location: '.READER_ORIGIN.$path,true,303);exit;
}
function reader_page(string $title,string $html,int $status=200,?string $section=null): never {
    http_response_code($status);
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' — Русь</title><link rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/reader-auth.css?v=8"></head><body><main class="wrap reader-page"><a href="/"><img src="/rus-logo.svg?v=4" width="172" height="52" alt="Русь"></a><h1>'.h($title).'</h1>'.($section!==null?reader_core_nav($section):'').$html.'<p><a href="/">На главную</a></p></main></body></html>';exit;
}
