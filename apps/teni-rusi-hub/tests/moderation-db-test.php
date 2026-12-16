<?php
declare(strict_types=1);
// Temporary tables and fake Telegram only. No live chat messages.
require $argv[1]??(__DIR__.'/../private/src/Bootstrap.php');
require_once __DIR__.'/../private/src/Moderation.php';
use TeniRusi\Moderation;
use TeniRusi\Bot;
$db=\TeniRusi\database(\TeniRusi\configuration());
$sql=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',file_get_contents(__DIR__.'/../private/migrations/2026-12-12-moderation.sql'));
foreach(array_filter(array_map('trim',explode(';',$sql))) as $stmt)$db->exec($stmt);
function eq($a,$b):void{if($a!==$b)throw new RuntimeException('Moderation DB assertion failed: '.json_encode([$a,$b]));}
final class FakeModerationBot implements Bot{
    public array $calls=[];
    public function call(string $method,array $params):array{$this->calls[]=[$method,$params];return ['ok'=>true];}
}
$c=['hub_id'=>'test_hub','chat_id'=>'-1001234567890','extra_groups'=>[['key'=>'dao','hub_id'=>'test_dao','chat_id'=>'-1001234567891'],['key'=>'other','chat_id'=>'-1001234567892']]];
$bot=new FakeModerationBot();$now=time();
$send=function(int $id,int $chat,string $text,array $extra=[])use($db,$bot,$c,$now){
    $m=array_replace(['message_id'=>$id,'date'=>$now,'chat'=>['id'=>$chat,'type'=>'supergroup'],'from'=>['id'=>100,'is_bot'=>false],'text'=>$text],$extra);
    Moderation::handle($db,$bot,$c,['message'=>$m],$now);
};
$hub=-1001234567890;$dao=-1001234567891;
$send(1,$hub,'Страхуйте друг друга');eq(count($bot->calls),0);
$send(2,$hub,'Блядь! Пиздец!');$send(2,$hub,'Блядь! Пиздец!');eq(count($bot->calls),1);
$warnings=Moderation::warningList(Moderation::WARNINGS);
eq($bot->calls[0],['sendMessage',['chat_id'=>(string)$hub,'text'=>$warnings[0],'disable_notification'=>true,'reply_parameters'=>['message_id'=>2,'allow_sending_without_reply'=>false]]]);
$send(3,$dao,'Нахуй',['from'=>['id'=>100,'is_bot'=>false,'username'=>'test_user'],'is_topic_message'=>true,'message_thread_id'=>42]);eq($bot->calls[1][1]['text'],'@test_user — '.$warnings[0]);eq($bot->calls[1][1]['message_thread_id'],42);
for($i=0;$i<7;$i++)$send(4+$i,$hub,'Пиздец');
eq(array_column(array_column(array_slice($bot->calls,2),1),'text'),array_merge(array_slice($warnings,1),[$warnings[0]]));
$before=count($bot->calls);
$send(20,$hub,'Пиздец',['from'=>['id'=>101,'is_bot'=>true]]);
$send(21,$hub,'Пиздец',['forward_origin'=>['type'=>'user']]);
$send(22,$hub,'Пиздец',['date'=>$now-601]);
$send(23,-1001234567892,'Пиздец');
$send(24,$hub,'Пиздец',['chat'=>['id'=>$hub,'type'=>'private']]);
eq(count($bot->calls),$before);
$send(25,$hub,'',['text'=>null,'caption'=>'Пиздец']);eq(count($bot->calls),$before+1);
Moderation::save($db,['hub_enabled'=>'1','dictionary'=>'матное','warnings'=>"Первое\nВторое"]);
$before=count($bot->calls);
$send(26,$dao,'матное');$send(27,$hub,'Пиздец');eq(count($bot->calls),$before);
$send(28,$hub,'Матное');eq(count($bot->calls),$before+1);
echo "Moderation DB tests: OK (fake bot; no live messages)\n";
