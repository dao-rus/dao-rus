<?php
declare(strict_types=1);
require_once __DIR__.'/reader-profile.php';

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
