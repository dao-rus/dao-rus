<?php
declare(strict_types=1);
// Uses temporary tables in a real MySQL session and a fake Telegram adapter. No live messages.
require $argv[1]??(__DIR__.'/../private/src/Bootstrap.php');
require_once __DIR__.'/../private/src/Broadcast.php';
use TeniRusi\Broadcast;
use TeniRusi\Bot;
$db=\TeniRusi\database(\TeniRusi\configuration());
foreach (['roster','broadcast'] as $name) {
    $sql=file_get_contents(__DIR__.'/../private/migrations/2026-12-11-'.$name.'.sql');
    $sql=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql);
    foreach(array_filter(array_map('trim',explode(';',$sql))) as $stmt)$db->exec($stmt);
}
function eq($a,$b):void{if($a!==$b)throw new RuntimeException('Assertion failed: '.json_encode([$a,$b]));}
final class FakeBroadcastBot implements Bot{
    public array $calls=[];public array $results=[];
    public function call(string $method,array $params):array{
        $this->calls[]=[$method,$params];return array_shift($this->results)??['ok'=>true,'result'=>['message_id'=>42]];
    }
}
$c=['hub_id'=>'test_hub','chat_id'=>'-1001234567890','operator_chat_id'=>999,'extra_groups'=>[['key'=>'dao','hub_id'=>'test_dao','chat_id'=>'-1001234567891']]];
$bot=new FakeBroadcastBot();
$now=time();
$q=$db->prepare('INSERT INTO trh_roster_membership(hub_id,telegram_user_id,is_member,observed_at) VALUES (?,?,1,?)');
foreach([['test_hub','101'],['test_hub','102'],['test_dao','102'],['test_dao','103']] as [$g,$id])$q->execute([$g,$id,$now]);
$sub=function(int $id,string $text,int $event)use($db,$bot,$now){return Broadcast::subscription($db,$bot,['update_id'=>$event,'message'=>['chat'=>['id'=>$id,'type'=>'private'],'from'=>['id'=>$id,'is_bot'=>false],'date'=>$now,'text'=>$text]]);};
eq($sub(101,'/start notifications',1),'broadcast_notice_prompt');
eq(Broadcast::counts($db,$c,'all'),['members'=>3,'subscribed'=>0]);
$allow=function(int $id,int $event)use($db,$bot){
    return Broadcast::subscription($db,$bot,['update_id'=>$event,'callback_query'=>['id'=>'callback','from'=>['id'=>$id,'is_bot'=>false],'message'=>['chat'=>['id'=>$id,'type'=>'private']],'data'=>'trh:notice:allow:v1']]);
};
eq($allow(101,2),'broadcast_subscription');
Broadcast::admissionConsent($db,'102',$now,3);
Broadcast::admissionConsent($db,'103',$now,3);
$sub(103,'/unsubscribe',4);
Broadcast::admissionConsent($db,'103',$now,5);
eq($sub(103,'/subscribe',6),'broadcast_notice_prompt');

eq(Broadcast::counts($db,$c,'all'),['members'=>3,'subscribed'=>2]);
eq(Broadcast::members($db,$c,'hub-only'),['101']);
eq(Broadcast::members($db,$c,'both'),['102']);
$d=['audience'=>'all','body'=>'Test message','button_label'=>'Open','button_url'=>'https://example.com/'];
eq(Broadcast::draft($d),$d);
$bad=$d;$bad['button_url']='javascript:alert(1)';$caught=false;try{Broadcast::draft($bad);}catch(InvalidArgumentException $e){$caught=true;}eq($caught,true);
$key=str_repeat('a',32);Broadcast::enqueue($db,$c,$d,$key);Broadcast::enqueue($db,$c,$d,$key);
eq((int)$db->query('SELECT COUNT(*) FROM trh_broadcast_deliveries')->fetchColumn(),2);
$sub(101,'/unsubscribe',7);$bot->calls=[];
Broadcast::tick($db,$bot,$c,5,12*3600-10800);
eq(count($bot->calls),1);eq($bot->calls[0][1]['chat_id'],'102');
eq($db->query("SELECT status FROM trh_broadcast_deliveries WHERE telegram_user_id='101'")->fetchColumn(),'skipped');
eq($db->query("SELECT status FROM trh_broadcast_deliveries WHERE telegram_user_id='102'")->fetchColumn(),'sent');
$test=str_repeat('b',32);Broadcast::enqueue($db,$c,$d,$test,true);$bot->results=[['ok'=>false,'error_code'=>0]];Broadcast::tick($db,$bot,$c,5,12*3600-10800);
eq($db->query("SELECT status FROM trh_broadcast_deliveries WHERE campaign_id='$test'")->fetchColumn(),'unknown');
$cancel=str_repeat('c',32);Broadcast::enqueue($db,$c,$d,$cancel,true);Broadcast::cancel($db,$cancel);
eq($db->query("SELECT status FROM trh_broadcast_deliveries WHERE campaign_id='$cancel'")->fetchColumn(),'cancelled');
$retry=str_repeat('d',32);Broadcast::enqueue($db,$c,$d,$retry,true);$bot->results=[['ok'=>false,'error_code'=>429,'parameters'=>['retry_after'=>60]]];Broadcast::tick($db,$bot,$c,5,12*3600-10800);
$r=$db->query("SELECT status,error_code,not_before FROM trh_broadcast_deliveries WHERE campaign_id='$retry'")->fetch();
eq($r['status'],'pending');eq((int)$r['error_code'],429);eq((int)$r['not_before']>=time()+58,true);
echo "Broadcast DB tests: OK (fake bot; no live messages)\n";
