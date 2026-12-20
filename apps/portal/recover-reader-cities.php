<?php
declare(strict_types=1);
// Restores places of residence that members named in the «Соты» thread of the DAO chat
// (the list of cities kept there and members' own replies), after review by a person.
// Input: [{telegram_user_id, username|null, telegram_name, city, seen_unix}].
//
//   PORTAL_ADMIN_DIR=<webroot>/admin php recover-reader-cities.php cities.json            dry run
//   PORTAL_ADMIN_DIR=<webroot>/admin php recover-reader-cities.php cities.json --apply    write
//
// Registers a missing account by Telegram ID (oidc_subject NULL, bound on the first Telegram
// login), writes the city only into an EMPTY residence field and puts the person into the city
// cell. A city the person entered differently is never overwritten. Reruns are no-ops.
// Run from a private directory, never from the webroot. Prints Telegram IDs and statuses only.
if(PHP_SAPI!=='cli')exit(1);
$admin=getenv('PORTAL_ADMIN_DIR')?:__DIR__.'/admin';
require $admin.'/lib.php';
require_once $admin.'/reader-profile.php';
require_once $admin.'/reader-network.php';

function rc_restore(PDO $db,array $p,bool $apply): string {
    $id=$p['telegram_user_id']??null;$city=$p['city']??null;$username=$p['username']??null;
    if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,15}$/D',$id)||(int)$id>4503599627370495)return 'skip_bad_id';
    if(!is_string($city)||($city=rp_text($city,200))==='')return 'skip_no_city';
    if(!is_string($username)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username))$username=null;
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE telegram_user_id=? FOR UPDATE');$q->execute([$id]);
        $isNew=$q->fetchColumn()===false;
        if($isNew){
            $name=mb_substr(trim(preg_replace('/[\p{Cc}\p{Cf}]/u','',(string)($p['telegram_name']??''))??''),0,255);
            if($name==='')$name=$username?'@'.$username:'Telegram';
            $ts=$p['seen_unix']??null;
            $q=$db->prepare('INSERT INTO portal_readers(telegram_user_id,oidc_subject,display_name,username,created_at,last_login_at) VALUES (?,NULL,?,?,?,NULL)');
            $q->execute([$id,$name,$username,is_int($ts)&&$ts>0&&$ts<=time()?gmdate('Y-m-d H:i:s',$ts):gmdate('Y-m-d H:i:s')]);
        }
        $current=rp_load($db,$id);$old=(string)($current['residence_name']??'');
        if($old!==''){
            $db->rollBack();
            return rp_key($old)===rp_key($city)?'existing same_city':'existing other_city_kept';
        }
        $post=[];
        foreach(array_keys(rp_defaults()) as $field)$post[$field]=(string)($current[$field]??'');
        $post['residence_name']=$city;
        rp_apply($db,$id,'save_profile',$post);
        rn_ensure_id($db,$id);
        $apply?$db->commit():$db->rollBack();
        return ($isNew?'registered':'existing').' city_set';
    }catch(Throwable $e){
        if($db->inTransaction())$db->rollBack();
        return 'error '.get_class($e).': '.$e->getMessage();
    }
}

$file=$argv[1]??null;$apply=in_array('--apply',$argv,true);
if(!is_string($file)||!is_file($file)){fwrite(STDERR,"Usage: php recover-reader-cities.php cities.json [--apply]\n");exit(2);}
$people=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
if(!is_array($people))exit(2);
$db=db();$totals=[];
foreach($people as $p){
    if(!is_array($p))continue;
    $result=rc_restore($db,$p,$apply);
    $totals[$result]=($totals[$result]??0)+1;
    echo $p['telegram_user_id']??'?',"\t",$result,"\n";
}
echo ($apply?'APPLIED':'DRY RUN, every change rolled back')," ",json_encode($totals),"\n";
