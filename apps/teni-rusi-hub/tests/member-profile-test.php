<?php
declare(strict_types=1);
// Temporary table only, no real participant data or changes.
require $argv[1];
require __DIR__.'/../../portal/admin/roster-profile.php';
$db=\TeniRusi\database(\TeniRusi\configuration());
$sql=file_get_contents(__DIR__.'/../private/migrations/2026-12-11-member-profiles.sql');
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql));
function check($a,$b):void{if($a!==$b)throw new RuntimeException('Profile assertion failed');}
$id='123';
check(roster_profile_read($db,$id)['full_name'],null);
$draft=['full_name'=>'Test Person','city'=>'Test City','occupation'=>'Engineer','about'=>'<script>test</script>','verification_status'=>'verified','verification_basis'=>'Injected'];
roster_profile_save($db,$id,$draft);
$r=roster_profile_read($db,$id);
check($r['full_name'],'Test Person');check($r['city'],'Test City');check(array_key_exists('verification_status',$r),false);
check($db->query("SELECT verification_status FROM trh_member_profiles WHERE telegram_user_id='123'")->fetchColumn(),'unknown');
$db->exec("UPDATE trh_member_profiles SET verification_status='verified',verification_basis='Historical',verification_recorded_at=123 WHERE telegram_user_id='123'");
$draft['city']='Other City';$draft['verification_status']='unverified';roster_profile_save($db,$id,$draft);
check($db->query("SELECT verification_status FROM trh_member_profiles WHERE telegram_user_id='123'")->fetchColumn(),'verified');
check($db->query("SELECT verification_basis FROM trh_member_profiles WHERE telegram_user_id='123'")->fetchColumn(),'Historical');
check(roster_profile_read($db,$id)['city'],'Other City');
echo "Member profile DB tests: OK (temporary table)\n";
