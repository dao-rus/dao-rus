<?php
declare(strict_types=1);
// Connection-local temporary tables only; fake Telegram, no live messages.
require __DIR__.'/../private/src/Bootstrap.php';
use TeniRusi\Hub;
use TeniRusi\Bot;
$db=\TeniRusi\database(\TeniRusi\configuration());
$schema=file_get_contents(__DIR__.'/../private/schema.sql');
foreach(['trh_requests','trh_slots','trh_memberships','trh_people','trh_exclusions','trh_net','trh_reviews','trh_dialogs','trh_roster_membership','trh_broadcast_subscriptions'] as $table){
    if(!preg_match('/CREATE TABLE (?:IF NOT EXISTS )?'.preg_quote($table,'/').' \((.*?)\) ENGINE=InnoDB[^;]*;/s',$schema,$m))throw new RuntimeException('Missing schema: '.$table);
    $sql=preg_replace('/,\s*FOREIGN KEY[^\n]*/','',$m[1]);
    $db->exec('CREATE TEMPORARY TABLE '.$table.' ('.$sql.') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}
final class DaoFakeBot implements Bot{
    public array $calls=[];
    public array $membership=[];
    public function call(string $method,array $params):array{
        $this->calls[]=[$method,$params];
        if($method==='getChatMember'){
            $status=$this->membership[$params['user_id']]??'left';
            return $status==='unknown'?['ok'=>false,'error_code'=>500]:['ok'=>true,'result'=>['status'=>$status]];
        }
        return ['ok'=>true,'result'=>['message_id'=>42]];
    }
}
function eq($a,$b):void{if($a!==$b)throw new RuntimeException('Assertion failed: '.json_encode([$a,$b],JSON_UNESCAPED_UNICODE));}
$c=['hub_id'=>'test-hub','title'=>'Test hub','chat_id'=>'-1001234567890','operator_chat_id'=>999,'extra_groups'=>[['key'=>'dao','hub_id'=>'test-dao','chat_id'=>'-1001234567891','entrance_thread_id'=>42]]];
$bot=new DaoFakeBot();$now=time();$hub=new Hub($db,$bot,$c,static fn()=>$now);
$event=0;
$msg=static function(int $id,string $text)use($hub,$now,&$event):string{
    $event++;
    return $hub->receive(['update_id'=>$event,'message'=>['message_id'=>$event,'date'=>$now,'chat'=>['id'=>$id,'type'=>'private'],'from'=>['id'=>$id,'is_bot'=>false,'first_name'=>'Test','username'=>'test_user'],'text'=>$text]]);
};
$accept=static function(int $id,string $type='private')use($hub,&$event):string{
    return $hub->receive(['update_id'=>++$event,'callback_query'=>['id'=>'callback','from'=>['id'=>$id,'is_bot'=>false],'message'=>['chat'=>['type'=>$type,'id'=>$id]],'data'=>'trh:n:join:dao']]);
};
$last=static fn()=>end($bot->calls)[1];
$number=static fn(string $sql)=>(int)$db->query($sql)->fetchColumn();
$bot->membership[101]='member';
eq($msg(101,'/start dao'),'start_dao_member');eq($last()['text'],'Вы уже состоите в ДАО Русь.');
$bot->membership[102]='unknown';
eq($msg(102,'/start dao'),'start_dao_unknown');eq(isset($last()['reply_markup']),false);
eq($msg(103,'/start dao'),'start_dao');eq($last()['reply_markup']['inline_keyboard'][0][0]['callback_data'],'trh:n:join:dao');
eq($number('SELECT COUNT(*) FROM trh_net'),0);
eq($number('SELECT COUNT(*) FROM trh_broadcast_subscriptions'),0);
eq($accept(103,'group'),'net_denied');eq($number('SELECT COUNT(*) FROM trh_net'),0);
eq($accept(103),'net_joined');
eq($number("SELECT COUNT(*) FROM trh_broadcast_subscriptions WHERE telegram_user_id='103' AND opted_in=1"),1);
eq($db->query("SELECT state FROM trh_dialogs WHERE telegram_user_id='103'")->fetchColumn(),'intro:dao');
eq($msg(103,'/start dao'),'start_dao_story');
$bot->calls=[];
eq($msg(103,'Test story'),'intro_posted');
$forum=array_values(array_filter($bot->calls,static fn($r)=>$r[0]==='sendMessage'&&$r[1]['chat_id']==='-1001234567891'));
eq(count($forum),1);eq($forum[0][1]['message_thread_id'],42);
eq($number("SELECT dao_intro_posted_at FROM trh_net WHERE telegram_user_id='103'"),$now);
$bot->calls=[];
eq($msg(103,'/start dao'),'start_dao_submitted');
eq($accept(103),'start_dao_submitted');
eq(count(array_filter($bot->calls,static fn($r)=>$r[0]==='sendMessage'&&$r[1]['chat_id']==='-1001234567891')),0);
$bot->membership[103]='member';
eq($msg(103,'/start dao'),'start_dao_member');
eq($db->query("SELECT dao_intro_posted_at FROM trh_net WHERE telegram_user_id='103'")->fetchColumn(),null);
$bot->membership[103]='left';
eq($msg(103,'/start dao'),'start_dao');
$db->exec("INSERT INTO trh_net(hub_id,telegram_user_id,accepted_at,code_version) VALUES ('test-hub','104',1,'0.1')");
eq($msg(104,'/start dao'),'start_dao');
$db->exec("INSERT INTO trh_exclusions(hub_id,telegram_user_id,excluded_at) VALUES ('test-hub','105',1)");
eq($msg(105,'/start dao'),'start_dao_denied');
// The activation link is visible before approval, even when Telegram later closes the temporary chat.
$offer=(new ReflectionMethod($hub,'offerMessage'))->invoke($hub,['id'=>str_repeat('a',32),'telegram_user_id'=>'106','offer_target'=>'106']);
eq($offer['reply_markup']['inline_keyboard'][1][0],\TeniRusi\Broadcast::contactButton());
eq($offer['reply_markup']['inline_keyboard'][0][0]['text'],'Принимаю');
eq($offer['reply_markup']['inline_keyboard'][0][1]['text'],'Не принимаю');
$network=(new ReflectionProperty($hub,'network'))->getValue($hub);
$bot->calls=[];
$network->greeting('106');
eq(count($bot->calls),2);
eq(isset($bot->calls[0][1]['reply_markup']['keyboard']),true);
eq($bot->calls[1][1]['reply_markup']['inline_keyboard'][0][0],\TeniRusi\Broadcast::contactButton());
echo "DAO admission link and hub activation tests: OK (fake bot; no live messages)\n";
