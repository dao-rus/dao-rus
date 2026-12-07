<?php
declare(strict_types=1);
require __DIR__.'/admin/lib.php';
require __DIR__.'/admin/media-lib.php';
ini_set('display_errors','0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
$localPull=PHP_SAPI==='cli' && ($argv[1]??'')==='--pull';
function respond(int $code,array $body): never {
    http_response_code($code);
    echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    exit(PHP_SAPI==='cli' && $code>=400 ? 1 : 0);
}
if (PHP_SAPI==='cli' && !$localPull) respond(403,['error'=>'CLI mode required']);
if (!$localPull) {
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') respond(403,['error'=>'HTTPS required']);
$key=$_SERVER['HTTP_X_PORTAL_KEY']??'';
$file=PRIVATE_DIR.'/publish-key.sha256';
$hash=is_file($file)?trim((string)file_get_contents($file)):'';
if (!preg_match('/^[a-f0-9]{64}$/D',$hash)||!is_string($key)||strlen($key)!==64||!hash_equals($hash,hash('sha256',$key))) respond(401,['error'=>'Unauthorized']);
if ($_SERVER['REQUEST_METHOD']!=='POST') respond(405,['error'=>'POST required']);
}
function strfield(array $a,string $k,int $max,string $default=''): string {
    $v=$a[$k]??$default;
    if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||mb_strlen($v)>$max) throw new InvalidArgumentException('Invalid '.$k);
    return trim($v);
}
function refid(PDO $db,string $table,mixed $v): ?int {
    if($v===null||$v==='') return null;
    if(!is_string($v)||strlen($v)>191) throw new InvalidArgumentException('Invalid reference');
    $q=$db->prepare('SELECT id FROM '.$table.' WHERE slug=?');$q->execute([$v]);
    $id=$q->fetchColumn();if(!$id)throw new InvalidArgumentException('Unknown '.$table.' slug');
    return (int)$id;
}
function article_info(array $r): array {
    return ['id'=>(int)$r['id'],'slug'=>$r['slug'],'status'=>$r['status'],'kind'=>$r['kind'],'date'=>$r['date'],
        'public_url'=>'https://dao.h1n.ru/?article='.rawurlencode($r['slug']),
        'admin_url'=>'https://dao.h1n.ru/admin/?section=articles&edit=1&id='.(int)$r['id']];
}
function get_article(PDO $db,string $slug,bool $lock=false): array {
    $q=$db->prepare('SELECT * FROM articles WHERE slug=?'.($lock?' FOR UPDATE':''));$q->execute([$slug]);
    $r=$q->fetch();if(!$r)throw new InvalidArgumentException('Article not found');
    return $r;
}
$db=null;$lock=null;
try {
    $multipart=str_starts_with($_SERVER['CONTENT_TYPE']??'','multipart/form-data');
    if($multipart){$a=$_POST;}
    else {
        $raw=file_get_contents($localPull?'php://stdin':'php://input',false,null,0,2000001);
        if(strlen($raw)>2000000)respond(413,['error'=>'Payload too large']);
        $a=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    }
    if(!is_array($a))throw new InvalidArgumentException('Object required');
    $action=strfield($a,'action',40);
    $db=db();
    if($action==='get_rubrics')respond(200,['items'=>$db->query('SELECT id,title,slug,parent_id FROM rubrics ORDER BY sort_order,id')->fetchAll()]);
    if($action==='get_authors')respond(200,['items'=>$db->query('SELECT id,name,slug FROM authors ORDER BY name,id')->fetchAll()]);
    if($action==='get_articles'){
        $q=$db->prepare('SELECT id,title,slug,status,kind,updated_at FROM articles WHERE title LIKE ? OR slug LIKE ? ORDER BY id DESC LIMIT 50');
        $s='%'.strfield($a,'q',255).'%';$q->execute([$s,$s]);respond(200,['items'=>$q->fetchAll()]);
    }
    $id=strfield($a,'operation_id',100);
    if(!preg_match('/^[a-z0-9][a-z0-9-]{7,99}$/D',$id))throw new InvalidArgumentException('Invalid operation_id');
    if($action==='get_operation'){
        $q=$db->prepare('SELECT response_json FROM portal_operations WHERE operation_id=?');$q->execute([$id]);$r=$q->fetchColumn();
        if(!$r)respond(404,['error'=>'Operation not found']);
        respond(200,json_decode($r,true,32,JSON_THROW_ON_ERROR));
    }
    if(!in_array($action,['create_article','update_article','publish_article','unpublish_article','upload_media'],true))throw new InvalidArgumentException('Unknown action');
    if($localPull && $action==='upload_media') {
        $image=$argv[2]??'';
        if(!is_file($image)||is_link($image)||filesize($image)>10*1024*1024)throw new InvalidArgumentException('Local image missing or too large');
        $_FILES['image']=['tmp_name'=>$image,'size'=>filesize($image),'error'=>UPLOAD_ERR_OK,'name'=>'image'];
        $multipart=true;
    }
    if($multipart!==($action==='upload_media'))throw new InvalidArgumentException('Wrong content type');
    if($action==='upload_media'){
        if(!isset($_FILES['image']['tmp_name'])||(!$localPull&&!is_uploaded_file($_FILES['image']['tmp_name'])))throw new InvalidArgumentException('Image required');
        $a['_image_sha256']=hash_file('sha256',$_FILES['image']['tmp_name']);
    }
    ksort($a);$digest=hash('sha256',json_encode($a,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $lock=media_lock();$db->beginTransaction();
    $q=$db->prepare('SELECT payload_hash,response_json FROM portal_operations WHERE operation_id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
    if($old){
        if(!hash_equals($old['payload_hash'],$digest)){ $db->rollBack();respond(409,['error'=>'operation_id already used for different payload']); }
        $db->commit();respond(200,json_decode($old['response_json'],true,32,JSON_THROW_ON_ERROR));
    }
    if($action==='upload_media'){
        $result=['media'=>media_upload($db,$_FILES['image'],strfield($a,'title',255),strfield($a,'alt',255),$localPull)];
    } else {
        $create=$action==='create_article';
        $slug=strfield($a,'slug',191);
        $r=$create?[]:get_article($db,$slug,true);
        $v=[];
        if($create||$action==='update_article'){
            if($create||array_key_exists('kind',$a)){
                $v['kind']=array_key_exists('kind',$a)?$a['kind']:'article';
                if(!in_array($v['kind'],['article','news'],true))throw new InvalidArgumentException('Invalid kind');
            }
            foreach(['title'=>255,'lead'=>16000,'content'=>1000000] as $k=>$max)if($create||array_key_exists($k,$a)){
                $v[$k]=strfield($a,$k,$max);
                if($k==='content'){
                    if(($a['content_format']??'html')==='text')$v[$k]=implode('',array_map(fn($p)=>'<p>'.nl2br(h($p),false).'</p>',preg_split('/\R{2,}/u',$v[$k])));
                    elseif(($a['content_format']??'html')!=='html')throw new InvalidArgumentException('Unknown content_format');
                    $v[$k]=clean_html($v[$k]);media_validate_content($db,$v[$k]);
                }
            }
            foreach(['rubric'=>'rubrics','author'=>'authors'] as $k=>$table)if($create||array_key_exists($k,$a))$v[$k==='rubric'?'rub_id':'author_id']=refid($db,$table,$a[$k]??null);
            if($create||array_key_exists('cover',$a))$v['cover']=media_select($db,$a['cover']??'');
            if($create||array_key_exists('show_cover',$a)){
                if(isset($a['show_cover'])&&!is_bool($a['show_cover']))throw new InvalidArgumentException('Invalid show_cover');
                $v['show_cover']=($a['show_cover']??true)?1:0;
            }
        }
        if($create){
            if($slug==='')$slug=(rtrim(substr(slugify($v['title']),0,145),'-')?:'article').'-'.substr(hash('sha256',$id),0,16);
            if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug))throw new InvalidArgumentException('Invalid slug');
            $v['slug']=$slug;$v['status']=$a['status']??'draft';
            if(!in_array($v['status'],['draft','published'],true))throw new InvalidArgumentException('Invalid status');
            $v['date']=$v['status']==='published'?gmdate('Y-m-d H:i:s'):null;
        }elseif($action==='publish_article'){$v['status']='published';$v['date']=$r['date']??gmdate('Y-m-d H:i:s');}
        elseif($action==='unpublish_article')$v['status']='draft';
        if($v){
            $cols=array_map(fn($k)=>chr(96).$k.chr(96),array_keys($v));
            if($create){$q=$db->prepare('INSERT INTO articles ('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')');$q->execute(array_values($v));}
            else{$q=$db->prepare('UPDATE articles SET '.implode('=?,',$cols).'=? WHERE id=?');$q->execute([...array_values($v),$r['id']]);}
        }
        $result=['article'=>article_info(get_article($db,$slug))];
    }
    $result=['operation_id'=>$id,'ok'=>true]+$result;
    $q=$db->prepare('INSERT INTO portal_operations (operation_id,payload_hash,response_json) VALUES (?,?,?)');
    $q->execute([$id,$digest,json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
    $db->commit();respond(200,$result);
} catch(InvalidArgumentException|JsonException $e){if($db&&$db->inTransaction())$db->rollBack();respond(400,['error'=>$e->getMessage()]);}
catch(Throwable $e){if($db&&$db->inTransaction())$db->rollBack();respond(500,['error'=>'Operation failed; check operation_id before retrying']);}
