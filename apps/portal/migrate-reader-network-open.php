<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
require __DIR__.'/admin/reader-network.php';
// Backfill opaque IDs only. Existing privacy flags, tokens and trust edges are untouched.
$d=db();
if(in_array('--cities-only',$argv??[],true)){
    $d->beginTransaction();
    try{$count=rn_repair_city_ids($d);$d->commit();}catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}
    echo "READER_CITY_IDS_OK: ".$count."\n";exit;
}
$d->beginTransaction();
try{
    $d->exec("INSERT INTO portal_reader_network(telegram_user_id,public_id,updated_at) SELECT r.telegram_user_id,LOWER(HEX(RANDOM_BYTES(16))),UTC_TIMESTAMP() FROM portal_readers r LEFT JOIN portal_reader_network n ON n.telegram_user_id=r.telegram_user_id WHERE n.telegram_user_id IS NULL");
    $d->commit();
}catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}
if((int)$d->query('SELECT COUNT(*) FROM portal_readers r LEFT JOIN portal_reader_network n ON n.telegram_user_id=r.telegram_user_id WHERE n.telegram_user_id IS NULL')->fetchColumn()!==0)throw new RuntimeException('Missing network ID');
echo "READER_NETWORK_IDS_OK\n";
