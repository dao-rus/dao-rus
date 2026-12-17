<?php
declare(strict_types=1);
require_once __DIR__.'/reader-profile.php';
require_once __DIR__.'/reader-network.php';

// Server-side only. The caller must have authenticated a private Telegram update.
function reader_bot_register(PDO $db,string $id,string $name,?string $username): bool {
    if(!preg_match('/^[1-9][0-9]{0,15}$/D',$id)||(int)$id>4503599627370495)throw new InvalidArgumentException('Invalid Telegram ID');
    $name=mb_substr(trim(preg_replace('/[\p{Cc}\p{Cf}]/u','',$name)??''),0,255);
    if($username!==null&&!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username))$username=null;
    if($name==='')$name=$username?'@'.$username:'Telegram';
    $db->beginTransaction();
    try{
        $q=$db->prepare("INSERT INTO portal_readers(telegram_user_id,oidc_subject,display_name,username,created_at,last_login_at) VALUES (?,NULL,?,?,UTC_TIMESTAMP(),NULL) ON DUPLICATE KEY UPDATE telegram_user_id=telegram_user_id");
        $q->execute([$id,$name,$username]);
        $q=$db->prepare('SELECT bot_contact_at FROM portal_readers WHERE telegram_user_id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
        if(!$old)throw new RuntimeException('Account not found');
        $first=$old['bot_contact_at']===null;
        $q=$db->prepare("UPDATE portal_readers SET bot_contact_at=COALESCE(bot_contact_at,UTC_TIMESTAMP()),dao_application_state=COALESCE(dao_application_state,'contact'),display_name=?,username=? WHERE telegram_user_id=?");
        $q->execute([$name,$username,$id]);
        if($first){
            $q=$db->prepare("INSERT INTO portal_reader_profiles(telegram_user_id,bio,updated_at) VALUES (?,'',UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE telegram_user_id=telegram_user_id");
            $q->execute([$id]);
        }
        $db->commit();return $first;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function reader_bot_admission_state(PDO $db,string $id,string $state): void {
    if(!in_array($state,['questionnaire','submitted','declined','deferred'],true))throw new InvalidArgumentException('Invalid application state');
    // An already submitted application is not cancelled by a stale welcome button.
    $q=$db->prepare("UPDATE portal_readers SET dao_application_state=? WHERE telegram_user_id=? AND bot_contact_at IS NOT NULL AND (dao_application_state<>'submitted' OR ?='questionnaire')");
    $q->execute([$state,$id,$state]);
}
function reader_bot_answer(PDO $db,string $id,string $field,mixed $value,bool $application=true): void {
    if(!in_array($field,['display_name','residence_name','age','occupation','bio'],true))throw new InvalidArgumentException('Invalid field');
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE telegram_user_id=? AND bot_contact_at IS NOT NULL FOR UPDATE');$q->execute([$id]);
        if(!$q->fetchColumn())throw new RuntimeException('Unknown bot contact');
        if($application)reader_bot_admission_state($db,$id,'questionnaire');
        $current=rp_load($db,$id);
        if((string)($current[$field]??'')!==(string)$value){
            $current[$field]=$value;$post=[];
            foreach(array_keys(rp_defaults()) as $k)$post[$k]=(string)($current[$k]??'');
            rp_apply($db,$id,'save_profile',$post);
            ra_event($db,$id,'save_profile');
        }
        if($field==='residence_name'&&rp_text((string)$value,200)!=='')rn_ensure_id($db,$id);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

function reader_admission_import(PDO $db,string $owner,array $draft): bool {
    $id=$draft['id']??null;
    if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)||($draft['telegram_user_id']??null)!==$owner||($draft['state']??null)!=='confirmed')return false;
    $data=json_decode($draft['data_json'],true,512,JSON_THROW_ON_ERROR);
    if(!is_array($data))throw new InvalidArgumentException('Некорректная анкета.');
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE telegram_user_id=? FOR UPDATE');$q->execute([$owner]);
        if(!$q->fetchColumn()){$db->rollBack();return false;}
        $q=$db->prepare('SELECT telegram_user_id FROM portal_reader_admission_imports WHERE draft_id=?');$q->execute([$id]);$receipt=$q->fetchColumn();
        if($receipt!==false){if($receipt!==$owner)throw new RuntimeException('Admission identity conflict');$db->commit();return true;}
        $current=rp_load($db,$owner);$merged=$current;$changed=false;
        foreach(['display_name','residence_name','occupation','bio','age'] as $field){
            if(!isset($data[$field])||$data[$field]===''||($current[$field]!==null&&$current[$field]!=='')
                ||($field==='age'&&!empty($current['birth_date'])))continue;
            if($field==='age'&&!is_int($data[$field]))throw new InvalidArgumentException('Некорректный возраст.');
            if($field!=='age'&&!is_string($data[$field]))throw new InvalidArgumentException('Некорректное поле.');
            $merged[$field]=$data[$field];$changed=true;
        }
        if($changed){
            $post=[];
            foreach(array_keys(rp_defaults()) as $field)$post[$field]=(string)($merged[$field]??'');
            rp_apply($db,$owner,'save_profile',$post);
            ra_event($db,$owner,'save_profile');
        }
        $q=$db->prepare('INSERT INTO portal_reader_admission_imports(draft_id,telegram_user_id,imported_at) VALUES (?,?,UTC_TIMESTAMP())');$q->execute([$id,$owner]);
        $db->commit();return true;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** Called only after verified Telegram login or from the owner's authenticated profile. */
function reader_admission_sync(PDO $db,string $owner): void {
    try{
        $root=dirname(PRIVATE_DIR,2).'/teni-rusi-hub-private';
        require_once $root.'/src/Bootstrap.php';
        $c=\TeniRusi\configuration();$hub=\TeniRusi\database($c);
        $q=$hub->prepare("SELECT id,telegram_user_id,state,data_json FROM trh_admission_profiles WHERE hub_id=? AND telegram_user_id=? AND state='confirmed' ORDER BY confirmed_at DESC,id DESC LIMIT 20");
        $q->execute([$c['hub_id'],$owner]);$rows=$q->fetchAll();
        foreach($rows as $draft){
            if(reader_admission_import($db,$owner,$draft)){
                // Only after the portal transaction: remove the transient copy. Receipt prevents replay if this fails.
                $del=$hub->prepare("DELETE FROM trh_admission_profiles WHERE id=? AND hub_id=? AND telegram_user_id=? AND state='confirmed'");
                $del->execute([$draft['id'],$c['hub_id'],$owner]);
            }
        }
    }catch(Throwable $e){error_log('Reader admission import unavailable: '.get_class($e));}
}
