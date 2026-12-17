<?php
declare(strict_types=1);
// Restores DAO applicants lost with the Beget VPS (2 Oct 2026) from the reviewed archive of the
// «Приёмная» Telegram thread (scripts/extract-reception-archive.py → human review → this file).
//
//   php recover-reader-admissions.php /private/path/reviewed.json            dry run: each applicant's
//                                                                            transaction is rolled back
//   php recover-reader-admissions.php /private/path/reviewed.json --apply    write
//
// For every applicant: registers a portal account by Telegram ID if none exists (oidc_subject NULL;
// reader_register() binds it on the first Telegram login, so the person lands in this account),
// marks the application as submitted and fills only EMPTY profile fields: nothing the person
// already wrote is overwritten. Visibility stays private. Applicants known only by @username are
// matched to an existing account, never created. A receipt in portal_reader_admission_imports
// makes reruns no-ops. Output contains Telegram IDs and statuses only, no names or texts.
if(PHP_SAPI!=='cli')exit(1);
// Run from a private directory, never from the webroot: PORTAL_ADMIN_DIR names the deployed admin/
// (on HostiMan PORTAL_PRIVATE_DIR must then name the private config directory, see README).
$admin=getenv('PORTAL_ADMIN_DIR')?:__DIR__.'/admin';
require $admin.'/lib.php';
require_once $admin.'/reader-profile.php';
require_once $admin.'/reader-network.php';

const RA_ARCHIVE_PREFIX='reception-archive:';

function ra_archive_clean(string $v,bool $multi): string {
    $v=preg_replace($multi?'/(?![\r\n\t])\p{Cc}/u':'/[\p{Cc}\p{Cf}]/u','',$v)??'';
    return trim($multi?$v:(preg_replace('/\s+/u',' ',$v)??''));
}
function ra_archive_cut(string $v,int $max): string {
    return mb_strlen($v)<=$max?$v:rtrim(mb_substr($v,0,$max-1)).'…';
}
function ra_archive_bio(array $p): string {
    $date=implode('.',array_reverse(explode('-',substr((string)$p['first_at'],0,10))));// export's local (Moscow) date
    $texts=[];
    foreach($p['messages'] as $m)if(is_string($m['text']??null)&&($t=ra_archive_clean($m['text'],true))!=='')$texts[]=$t;
    return $texts?ra_archive_cut("Из заявки в Приёмную ДАО Русь, $date:\n\n".implode("\n\n",$texts),2000):'';
}

/** @return string status for the report */
function ra_archive_restore(PDO $db,array $p,bool $apply): string {
    $id=$p['telegram_user_id']??null;$username=$p['username']??null;
    if($username!==null&&(!is_string($username)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username)))$username=null;
    if($id===null){
        if($username===null)return 'skip_no_identity';
        $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE LOWER(username)=LOWER(?)');$q->execute([$username]);
        $ids=$q->fetchAll(PDO::FETCH_COLUMN);
        if(count($ids)!==1)return 'skip_username_unresolved';
        $id=(string)$ids[0];
    }
    if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,15}$/D',$id)||(int)$id>4503599627370495)return 'skip_bad_id';
    $receipt=md5(RA_ARCHIVE_PREFIX.$id);
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT 1 FROM portal_reader_admission_imports WHERE draft_id=?');$q->execute([$receipt]);
        if($q->fetchColumn()){$db->rollBack();return 'already_restored';}
        $name=ra_archive_cut(ra_archive_clean((string)($p['telegram_name']??''),false),255);
        if($name==='')$name=$username?'@'.$username:'Telegram';
        $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE telegram_user_id=? FOR UPDATE');$q->execute([$id]);
        $isNew=$q->fetchColumn()===false;
        if($isNew){
            // created_at = date of the application in the archive (UTC), login fields stay empty.
            $q=$db->prepare('INSERT INTO portal_readers(telegram_user_id,oidc_subject,display_name,username,created_at,last_login_at) VALUES (?,NULL,?,?,?,NULL)');
            $q->execute([$id,$name,$username,gmdate('Y-m-d H:i:s',(int)$p['first_at_unix'])]);
        }
        $q=$db->prepare("UPDATE portal_readers SET dao_application_state='submitted' WHERE telegram_user_id=? AND (dao_application_state IS NULL OR dao_application_state='contact')");
        $q->execute([$id]);

        $current=rp_load($db,$id);$merged=$current;$filled=[];
        $want=(array)($p['profile']??[]);$want['bio']=ra_archive_bio($p);
        foreach(['display_name'=>255,'residence_name'=>200,'occupation'=>255,'bio'=>2000,'age'=>0] as $field=>$max){
            $value=$want[$field]??null;
            if($value===null||$value==='')continue;
            if($current[$field]!==null&&$current[$field]!=='')continue;
            if($field==='age'){
                if(!empty($current['birth_date'])||!is_int($value)||$value<1||$value>120)continue;
            }else{
                if(!is_string($value))continue;
                $value=ra_archive_cut(ra_archive_clean($value,$field==='bio'),$max);
                if($value==='')continue;
            }
            $merged[$field]=$value;$filled[]=$field;
        }
        if($filled){
            $post=[];
            foreach(array_keys(rp_defaults()) as $field)$post[$field]=(string)($merged[$field]??'');
            rp_apply($db,$id,'save_profile',$post);
        }
        if(($merged['residence_name']??'')!=='')rn_ensure_id($db,$id);
        $q=$db->prepare('INSERT INTO portal_reader_admission_imports(draft_id,telegram_user_id,imported_at) VALUES (?,?,UTC_TIMESTAMP())');
        $q->execute([$receipt,$id]);
        $apply?$db->commit():$db->rollBack();
        return ($isNew?'registered':'existing').($filled?' filled='.implode(',',$filled):' filled=none');
    }catch(Throwable $e){
        if($db->inTransaction())$db->rollBack();
        return 'error '.get_class($e).': '.$e->getMessage();
    }
}

$file=$argv[1]??null;$apply=in_array('--apply',$argv,true);
if(!is_string($file)||!is_file($file)){fwrite(STDERR,"Usage: php recover-reader-admissions.php reviewed.json [--apply]\n");exit(2);}
$people=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
if(!is_array($people))exit(2);
$db=db();$totals=[];
foreach($people as $p){
    if(!is_array($p)||!empty($p['exclude']))continue;
    $result=ra_archive_restore($db,$p,$apply);
    $kind=strtok($result,' ');$totals[$kind]=($totals[$kind]??0)+1;
    echo ($p['telegram_user_id']??'@'.($p['username']??'?')),"\t",$result,"\n";
}
echo ($apply?'APPLIED':'DRY RUN, every change rolled back')," ",json_encode($totals),"\n";
