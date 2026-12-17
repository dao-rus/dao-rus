<?php
declare(strict_types=1);
// 1) Loads first DAO chat join dates (scripts/extract-dao-joins.py) into portal_reader_dao_joins,
//    keeping the earliest known date per person.
// 2) Fills missing portal_readers.username from the hub's people registry (trh_people), where the
//    hub saw exactly one username for the Telegram ID. A later Telegram login refreshes it anyway.
//
//   PORTAL_ADMIN_DIR=<webroot>/admin php recover-reader-dao-joins.php joins.json            dry run
//   PORTAL_ADMIN_DIR=<webroot>/admin php recover-reader-dao-joins.php joins.json --apply    write
// Run from a private directory, never from the webroot. Prints counts only.
if(PHP_SAPI!=='cli')exit(1);
$admin=getenv('PORTAL_ADMIN_DIR')?:__DIR__.'/admin';
require $admin.'/lib.php';

$file=$argv[1]??null;$apply=in_array('--apply',$argv,true);
if(!is_string($file)||!is_file($file)){fwrite(STDERR,"Usage: php recover-reader-dao-joins.php joins.json [--apply]\n");exit(2);}
$rows=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
if(!is_array($rows))exit(2);

$db=db();$db->beginTransaction();
$joins=['inserted'=>0,'earlier'=>0,'unchanged'=>0,'invalid'=>0];
$q=$db->prepare("INSERT INTO portal_reader_dao_joins(telegram_user_id,joined_at,exact,source) VALUES (?,?,?,'chat-archive')
 ON DUPLICATE KEY UPDATE exact=IF(VALUES(joined_at)<joined_at,VALUES(exact),exact),source=IF(VALUES(joined_at)<joined_at,VALUES(source),source),joined_at=LEAST(joined_at,VALUES(joined_at))");
foreach($rows as $r){
    $id=$r['telegram_user_id']??null;$ts=$r['joined_unix']??null;$exact=$r['exact']??null;
    if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,15}$/D',$id)||!is_int($ts)||$ts<1300000000||$ts>time()||!is_bool($exact)){$joins['invalid']++;continue;}
    $q->execute([$id,gmdate('Y-m-d H:i:s',$ts),(int)$exact]);
    $joins[[0=>'unchanged',1=>'inserted',2=>'earlier'][$q->rowCount()]??'unchanged']++;
}

$names=['filled'=>0,'ambiguous'=>0,'unknown'=>0];
$missing=$db->query('SELECT telegram_user_id FROM portal_readers WHERE username IS NULL')->fetchAll(PDO::FETCH_COLUMN);
if($missing){
    require_once dirname(PRIVATE_DIR,2).'/teni-rusi-hub-private/src/Bootstrap.php';
    $hub=\TeniRusi\database(\TeniRusi\configuration());
    $find=$hub->prepare('SELECT DISTINCT username FROM trh_people WHERE telegram_user_id=? AND username IS NOT NULL');
    $set=$db->prepare('UPDATE portal_readers SET username=? WHERE telegram_user_id=? AND username IS NULL');
    foreach($missing as $id){
        $find->execute([$id]);$found=$find->fetchAll(PDO::FETCH_COLUMN);
        if(!$found){$names['unknown']++;continue;}
        if(count($found)!==1||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',(string)$found[0])){$names['ambiguous']++;continue;}
        $set->execute([$found[0],$id]);$names['filled']+=$set->rowCount();
    }
}
$apply?$db->commit():$db->rollBack();
echo ($apply?'APPLIED':'DRY RUN, rolled back'),' joins=',json_encode($joins),' usernames=',json_encode($names),"\n";
