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
check(roster_profile_read($db,$id)['verification_status'],'unknown');
$draft=['full_name'=>'Test Person','city'=>'Test City','occupation'=>'Engineer','about'=>'<script>test</script>','verification_status'=>'verified','verification_basis'=>'Previously confirmed'];
roster_profile_save($db,$id,$draft);
$r=roster_profile_read($db,$id);
check($r['full_name'],'Test Person');check($r['city'],'Test City');check($r['verification_status'],'verified');check($r['verification_basis'],'Previously confirmed');
$at=$r['verification_recorded_at'];check((int)$at>0,true);
$draft['city']='Other City';roster_profile_save($db,$id,$draft);
check(roster_profile_read($db,$id)['verification_recorded_at'],$at);
$bad=$draft;$bad['verification_basis']='';$caught=false;try{roster_profile_save($db,$id,$bad);}catch(InvalidArgumentException $e){$caught=true;}check($caught,true);
check(roster_profile_read($db,$id)['verification_status'],'verified');
$draft['verification_status']='unknown';$draft['full_name']='';roster_profile_save($db,$id,$draft);
$r=roster_profile_read($db,$id);check($r['full_name'],null);check($r['verification_recorded_at'],null);check($r['verification_basis'],null);
echo "Member profile DB tests: OK (temporary table)\n";
