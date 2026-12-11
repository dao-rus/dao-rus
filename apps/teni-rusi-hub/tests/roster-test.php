<?php
declare(strict_types=1);
require __DIR__.'/../private/src/Telegram.php';
require __DIR__.'/../private/src/Hub.php';
require __DIR__.'/../private/src/Roster.php';
use TeniRusi\Roster;
function check($a,$b): void { if($a!==$b) throw new RuntimeException('Roster test failed'); }
$c=['chat_id'=>'-1001234567890','hub_id'=>'hub','extra_groups'=>[['key'=>'dao','chat_id'=>'-1001234567891','hub_id'=>'dao']]];
$u=['update_id'=>42,'chat_member'=>['chat'=>['id'=>-1001234567891],'date'=>100,'old_chat_member'=>['status'=>'left'],'new_chat_member'=>['status'=>'member','user'=>['id'=>123,'is_bot'=>false]]]];
check(Roster::event($c,$u),['dao','123',true,100,42,100,null]);
$u['chat_member']['old_chat_member']['status']='member'; $u['chat_member']['new_chat_member']['status']='left';
check(Roster::event($c,$u),['dao','123',false,100,42,null,100]);
$u['chat_member']['new_chat_member']['user']['is_bot']=true; check(Roster::event($c,$u),null);
$s=['chat'=>['id'=>'1234567890'],'observed_at'=>'2026-01-01T00:00:00Z','entries'=>[['telegram_user_id'=>'123','display_name'=>'Test','username'=>null,'is_bot'=>false],['telegram_user_id'=>'124','is_bot'=>true]]];
check(Roster::snapshot($c,$s),['hub',1767225600,[['123','Test',null,null]],1]);
$s['entries'][]=$s['entries'][0];$caught=false;try{Roster::snapshot($c,$s);}catch(InvalidArgumentException $e){$caught=true;}check($caught,true);
$s['entries']=[$s['entries'][0]];
$s['entries'][0]['joined_at']=1700000000;
check(Roster::snapshot($c,$s),['hub',1767225600,[['123','Test',null,1700000000]],0]);
$s['entries'][0]['joined_at']=2000000000;
$caught=false;try{Roster::snapshot($c,$s);}catch(InvalidArgumentException $e){$caught=true;}check($caught,true);
echo "Roster validation: OK\n";
