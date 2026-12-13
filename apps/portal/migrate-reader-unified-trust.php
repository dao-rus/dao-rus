<?php
declare(strict_types=1);
// Run privately as CLI with the founder's currently verified Telegram username
// as an explicit cross-check, not as the identity key.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
require __DIR__.'/admin/reader-trust.php';
require_once dirname(PRIVATE_DIR,2).'/teni-rusi-hub-private/src/Bootstrap.php';
$c=\TeniRusi\configuration();$hub=\TeniRusi\database($c);$d=db();
$founder=(string)($c['operator_chat_id']??'');$username=$argv[1]??'';
if(!preg_match('/^[1-9][0-9]{0,15}$/D',$founder)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username))throw new RuntimeException('Founder cross-check required');
$q=$d->prepare('SELECT COUNT(*) FROM portal_readers WHERE telegram_user_id=? AND username=?');
$q->execute([$founder,$username]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Founder identity mismatch');
$roots=$d->query('SELECT telegram_user_id FROM portal_trust_roots')->fetchAll(PDO::FETCH_COLUMN);
if($roots&&(count($roots)!==1||(string)$roots[0]!==$founder))throw new RuntimeException('Conflicting roots; review before migration');
if(!$roots){
    $q=$hub->prepare("SELECT COUNT(*) FROM trh_member_profiles WHERE verification_status='verified' AND telegram_user_id=?");
    $q->execute([$founder]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Founder historical confirmation missing');
    if((int)$hub->query("SELECT COUNT(*) FROM trh_member_profiles WHERE verification_status='verified'")->fetchColumn()!==1)throw new RuntimeException('Other historical confirmations need review');
    if((int)$d->query('SELECT COUNT(*) FROM portal_trust_edges')->fetchColumn()!==0)throw new RuntimeException('Existing graph needs review');
}
$q=$d->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='portal_trust_edges' AND COLUMN_NAME='subject_id' AND REFERENCED_TABLE_NAME='portal_readers'");
foreach($q->fetchAll(PDO::FETCH_COLUMN) as $fk){
    if(!preg_match('/^[A-Za-z0-9_]+$/D',$fk))throw new RuntimeException('Unexpected foreign key');
    $d->exec('ALTER TABLE portal_trust_edges DROP FOREIGN KEY '.$fk);
}
$q=$d->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='portal_trust_roots' AND COLUMN_NAME='singleton'");
if(!(int)$q->fetchColumn())$d->exec('ALTER TABLE portal_trust_roots ADD COLUMN singleton TINYINT GENERATED ALWAYS AS (1) STORED UNIQUE');
rt_bootstrap_founder($d,$founder);
$g=rt_graph($d);if(count($g['roots'])!==1||!isset($g['verified'][$founder]))throw new RuntimeException('Founder verification failed');
echo "UNIFIED_TRUST_SCHEMA_OK\n";
