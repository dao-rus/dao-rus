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
$db->exec("CREATE TEMPORARY TABLE trh_people (hub_id VARCHAR(64) NOT NULL, telegram_user_id VARCHAR(20) NOT NULL, first_name VARCHAR(255) NOT NULL DEFAULT '',last_name VARCHAR(255) NULL, username VARCHAR(64) NULL, updated_at BIGINT UNSIGNED NOT NULL, private_contact_at BIGINT UNSIGNED NULL, guardian_link_status ENUM('connected','declined') NULL, guardian_link_event BIGINT UNSIGNED NULL, PRIMARY KEY(hub_id,telegram_user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->exec('ALTER TABLE trh_broadcast_deliveries ADD COLUMN error_detail VARCHAR(512) NULL');
$db->exec('ALTER TABLE trh_broadcast_deliveries ADD COLUMN retry_count INT UNSIGNED NOT NULL DEFAULT 0');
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
$sub=function(int $id,string $text,int $event)use($db,$bot){return Broadcast::subscription($db,$bot,['update_id'=>$event,'message'=>['chat'=>['id'=>$id,'type'=>'private'],'from'=>['id'=>$id,'is_bot'=>false],'date'=>time(),'text'=>$text]]);};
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
// Explicit activation does not change subscription state; opt-outs still require a new confirmation.
eq($sub(103,'/start connect',61),'broadcast_contact_active');
eq(isset(end($bot->calls)[1]['reply_markup']),false);
eq((int)$db->query("SELECT opted_in FROM trh_broadcast_subscriptions WHERE telegram_user_id='103'")->fetchColumn(),0);
eq($sub(104,'/start connect',62),'broadcast_contact_active');
eq(isset(end($bot->calls)[1]['reply_markup']),false);
eq((int)$db->query("SELECT COUNT(*) FROM trh_broadcast_subscriptions WHERE telegram_user_id='104'")->fetchColumn(),0);
eq($sub(102,'/start connect',63),'broadcast_contact_active');
eq((int)$db->query("SELECT opted_in FROM trh_broadcast_subscriptions WHERE telegram_user_id='102'")->fetchColumn(),1);
eq(Broadcast::contactButton(),['text'=>'Активировать личную связь с Хранителем','url'=>'https://t.me/Daorus_bot?start=connect']);

eq(Broadcast::counts($db,$c,'all'),['members'=>3,'subscribed'=>2]);
eq(Broadcast::members($db,$c,'hub-only'),['101']);
eq(Broadcast::members($db,$c,'dao-only',false),['103']);
eq(Broadcast::members($db,$c,'dao-only'),[]);
eq(Broadcast::members($db,$c,'both'),['102']);
$d=['audience'=>'all','body'=>'Test message','button_label'=>'Open','button_url'=>'https://example.com/'];
eq(Broadcast::draft($d),$d);
$bad=$d;$bad['button_url']='javascript:alert(1)';$caught=false;try{Broadcast::draft($bad);}catch(InvalidArgumentException $e){$caught=true;}eq($caught,true);
$key=str_repeat('a',32);Broadcast::enqueue($db,$c,$d,$key);Broadcast::enqueue($db,$c,$d,$key);
eq((int)$db->query('SELECT COUNT(*) FROM trh_broadcast_deliveries')->fetchColumn(),2);
$sub(101,'/unsubscribe',7);$bot->calls=[];
Broadcast::tick($db,$bot,$c,5,12*3600-10800);
eq(count($bot->calls),1);eq($bot->calls[0][1]['chat_id'],'102');
eq($bot->calls[0][1]['text'],$d['body']);
eq($db->query("SELECT status FROM trh_broadcast_deliveries WHERE telegram_user_id='101'")->fetchColumn(),'skipped');
eq($db->query("SELECT status FROM trh_broadcast_deliveries WHERE telegram_user_id='102'")->fetchColumn(),'sent');
$test=str_repeat('b',32);Broadcast::enqueue($db,$c,$d,$test,true);$bot->results=[['ok'=>false,'error_code'=>0]];Broadcast::tick($db,$bot,$c,5,12*3600-10800);
eq($db->query("SELECT status FROM trh_broadcast_deliveries WHERE campaign_id='$test'")->fetchColumn(),'unknown');
$cancel=str_repeat('c',32);Broadcast::enqueue($db,$c,$d,$cancel,true);Broadcast::cancel($db,$cancel);
eq($db->query("SELECT status FROM trh_broadcast_deliveries WHERE campaign_id='$cancel'")->fetchColumn(),'cancelled');
$retry=str_repeat('d',32);Broadcast::enqueue($db,$c,$d,$retry,true);$bot->results=[['ok'=>false,'error_code'=>429,'parameters'=>['retry_after'=>60]]];Broadcast::tick($db,$bot,$c,5,12*3600-10800);
$r=$db->query("SELECT status,error_code,not_before FROM trh_broadcast_deliveries WHERE campaign_id='$retry'")->fetch();
eq($r['status'],'pending');eq((int)$r['error_code'],429);eq((int)$r['not_before']>=time()+58,true);
// Group 0: known private contact outside both chats with active consent.
$community=new \TeniRusi\Community($db,$bot,$c,static fn()=>time());
$private=function(int $id)use($community){$community->remember(['message'=>['chat'=>['id'=>$id,'type'=>'private'],'from'=>['id'=>$id,'is_bot'=>false],'date'=>time(),'text'=>'/start notifications']]);};
$private(201);$private(202);$private(101);
$community->rememberUser(['id'=>203,'is_bot'=>false,'first_name'=>'Observed']);
eq(Broadcast::counts($db,$c,'zero'),['members'=>0,'subscribed'=>0]);
$allow(201,50);
eq(Broadcast::members($db,$c,'zero'),['201']);
eq(Broadcast::counts($db,$c,'zero'),['members'=>1,'subscribed'=>1]);
eq(Broadcast::counts($db,$c,'network'),['members'=>4,'subscribed'=>2]);
$z=$d;$z['audience']='zero';$zk=str_repeat('e',32);
Broadcast::enqueue($db,$c,$z,$zk);
$q=$db->prepare('INSERT INTO trh_roster_membership(hub_id,telegram_user_id,is_member,observed_at) VALUES (?,?,1,?)');
$q->execute(['test_dao','201',$now]);
eq(Broadcast::counts($db,$c,'zero'),['members'=>0,'subscribed'=>0]);
eq(Broadcast::counts($db,$c,'network'),['members'=>4,'subscribed'=>2]);
$db->exec("UPDATE trh_broadcast_deliveries SET status='cancelled' WHERE error_code=429 AND status='pending'");
$bot->calls=[];
Broadcast::tick($db,$bot,$c,5,12*3600-10800);
eq(count($bot->calls),0);
eq($db->query("SELECT status FROM trh_broadcast_deliveries WHERE campaign_id='$zk'")->fetchColumn(),'skipped');
$db->exec("UPDATE trh_roster_membership SET is_member=0 WHERE telegram_user_id='201'");
eq(Broadcast::members($db,$c,'zero'),['201']);
$sub(201,'/unsubscribe',51);eq(Broadcast::counts($db,$c,'zero'),['members'=>0,'subscribed'=>0]);
eq(Broadcast::counts($db,$c,'network'),['members'=>3,'subscribed'=>1]);
$err=str_repeat('f',32);Broadcast::enqueue($db,$c,$d,$err);
$bot->results=[['ok'=>false,'error_code'=>400,'description'=>'Bad Request: chat not found']];
Broadcast::tick($db,$bot,$c,5,12*3600-10800);
$q=$db->prepare("SELECT status,error_detail,retry_count FROM trh_broadcast_deliveries WHERE campaign_id=? AND telegram_user_id='102'");$q->execute([$err]);$r=$q->fetch();
eq($r['status'],'failed');eq($r['error_detail'],'Bad Request: chat not found');
Broadcast::retryDelivery($db,$c,$err,'102',0);
$caught=false;try{Broadcast::retryDelivery($db,$c,$err,'102',0);}catch(InvalidArgumentException $e){$caught=true;}eq($caught,true);
$bot->calls=[];Broadcast::tick($db,$bot,$c,5,12*3600-10800);
eq(count($bot->calls),1);eq($bot->calls[0][1]['chat_id'],'102');
$q->execute([$err]);$r=$q->fetch();eq($r['status'],'sent');eq((int)$r['retry_count'],1);eq($r['error_detail'],null);
$caught=false;try{Broadcast::retryDelivery($db,$c,$err,'102',1);}catch(InvalidArgumentException $e){$caught=true;}eq($caught,true);
$caught=false;try{Broadcast::retryDelivery($db,$c,$test,'999',0);}catch(InvalidArgumentException $e){$caught=true;}eq($caught,true);
echo "Broadcast and group-zero DB tests: OK (fake bot; no live messages)\n";
