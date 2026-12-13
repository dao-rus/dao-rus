<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
require __DIR__.'/admin/reader-economy.php';
// Only evidence retained by the rebuilt portal, never guessed balances from the lost Core.
$d=db();$count=0;
function recover_claim(PDO $db,string $id,string $kind,string $key='once',?string $edge=null): bool {
    $db->beginTransaction();
    try{$result=rd_credit($db,$id,$kind,$key,'recovered',$edge);$db->commit();return $result;}
    catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
$queries=[
    'residence_first_filled'=>"SELECT telegram_user_id FROM portal_reader_profiles WHERE residence_name IS NOT NULL AND residence_name<>''",
    'interest_first_added'=>'SELECT DISTINCT telegram_user_id FROM portal_reader_interests',
    'need_first_created'=>"SELECT DISTINCT telegram_user_id FROM portal_reader_signals WHERE kind='need'",
    'have_first_created'=>"SELECT DISTINCT telegram_user_id FROM portal_reader_signals WHERE kind='have'",
];
foreach($queries as $kind=>$sql)foreach($d->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $id)
    if(recover_claim($d,(string)$id,$kind))$count++;
foreach($d->query('SELECT id,verifier_id,subject_id FROM portal_trust_edges ORDER BY created_at,id')->fetchAll() as $row)
    if(recover_claim($d,$row['verifier_id'],'verification_created',$row['subject_id'],$row['id']))$count++;
echo "READER_ECONOMY_RECOVERY_OK claims=".$count."\n";
