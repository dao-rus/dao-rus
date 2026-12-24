<?php
declare(strict_types=1);
// Connection-local temporary tables only; fake Telegram, no live messages.
require __DIR__.'/../private/src/Bootstrap.php';
use TeniRusi\Hub;
use TeniRusi\Bot;
$db=\TeniRusi\database(\TeniRusi\configuration());
$schema=file_get_contents(__DIR__.'/../private/schema.sql');
foreach(['trh_relays','trh_requests','trh_consents','trh_slots','trh_memberships','trh_people','trh_exclusions','trh_net','trh_reviews','trh_dialogs','trh_roster_membership','trh_broadcast_subscriptions','trh_admission_profiles','trh_entrance_posts','trh_entrance_notes','trh_group_messages','trh_signals','trh_links','trh_departures','trh_reactions','trh_rep_alerts','trh_rep_news','trh_rep_posts','trh_votes','trh_vote_rolls','trh_vote_ballots','trh_voters','trh_moderation_settings','trh_moderation_rotation','trh_moderation_claims'] as $table){
    if(!preg_match('/CREATE TABLE (?:IF NOT EXISTS )?'.preg_quote($table,'/').' \((.*?)\) ENGINE=InnoDB[^;]*;/s',$schema,$m))throw new RuntimeException('Missing schema: '.$table);
    $sql=preg_replace('/,\s*FOREIGN KEY[^\n]*/','',$m[1]);
    $db->exec('CREATE TEMPORARY TABLE '.$table.' ('.$sql.') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}
final class DaoFakeBot implements Bot{
    public array $calls=[];
    public array $membership=[];
    public bool $failPrompt=false;
    public bool $failEntrance=false;
    public bool $noInviteRight=false;
    public array $closed=[]; // private chats closed by the person
    private int $nextMessage=1000;
    public function call(string $method,array $params):array{
        $this->calls[]=[$method,$params];
        if($method==='getChatMember'){
            $status=$this->membership[$params['user_id']]??'left';
            return $status==='unknown'?['ok'=>false,'error_code'=>500]:['ok'=>true,'result'=>['status'=>$status]+($params['user_id']===779?['is_anonymous'=>true]:[])];
        }
        if($method==='createChatInviteLink')return $this->noInviteRight?['ok'=>false,'error_code'=>400]:['ok'=>true,'result'=>['invite_link'=>'https://t.me/+test'.count($this->calls)]];
        if(in_array($params['chat_id']??null,$this->closed,true))return ['ok'=>false,'error_code'=>403];
        if($this->failPrompt&&$method==='sendMessage'&&str_contains($params['text']??'','Правила приняты.'))return ['ok'=>false,'error_code'=>403];
        if($this->failEntrance&&$method==='sendMessage'&&($params['chat_id']??null)==='-1001234567891')return ['ok'=>false,'error_code'=>400,'description'=>'test delivery failure'];
        return ['ok'=>true,'result'=>['message_id'=>++$this->nextMessage]];
    }
}
function eq($a,$b):void{if($a!==$b)throw new RuntimeException('Assertion failed: '.json_encode([$a,$b],JSON_UNESCAPED_UNICODE));}
$c=['hub_id'=>'test-hub','title'=>'Test hub','response_seconds'=>0,'chat_id'=>'-1001234567890','operator_chat_id'=>999,'extra_groups'=>[['key'=>'dao','hub_id'=>'test-dao','chat_id'=>'-1001234567891','entrance_thread_id'=>42]]];
$portal=null;
{ // Profile persistence is now a required invariant; always use temporary portal tables.
    $root=dirname(__DIR__,2).'/portal';
    require $root.'/admin/lib.php';require_once $root.'/admin/reader-admission.php';require_once $root.'/admin/reader-auth.php';
    $portal=db();
    require $root.'/tests/reader-economy-fixture.php';economy_temp_fixture($portal);
    foreach(['reader-schema.sql','reader-profile-schema.sql','reader-network-schema.sql'] as $file){
        foreach(explode(';',file_get_contents($root.'/'.$file)) as $sql){
            $sql=trim($sql);if($sql==='')continue;
            $sql=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql);
            $sql=preg_replace('/,\s*FOREIGN KEY \([^)]+\) REFERENCES [a-z_]+\([^)]+\) ON DELETE (?:CASCADE|RESTRICT)/i','',$sql);
            $portal->exec($sql);
        }
    }
    $portal->exec('CREATE TEMPORARY TABLE portal_reader_avatars (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,avatar_webp MEDIUMBLOB) ENGINE=InnoDB');
    $profileAvailable=true;
    $c['portal_profile_db']=static function()use($portal,&$profileAvailable){return $profileAvailable?$portal:null;};
}
$bot=new DaoFakeBot();$now=time();$hub=new Hub($db,$bot,$c,static function()use(&$now){return $now;});
$event=0;
$msg=static function(int $id,string $text,bool $reply=false)use($hub,&$now,&$event):string{
    $event++;
    return $hub->receive(['update_id'=>$event,'message'=>['message_id'=>$event,'date'=>$now,'chat'=>['id'=>$id,'type'=>'private'],'from'=>['id'=>$id,'is_bot'=>false,'first_name'=>'Test','username'=>'test_user'],'text'=>$text]+($reply?['reply_to_message'=>['message_id'=>1]]:[])]);
};
$accept=static function(int $id,string $type='private')use($hub,&$event):string{
    return $hub->receive(['update_id'=>++$event,'callback_query'=>['id'=>'callback','from'=>['id'=>$id,'is_bot'=>false],'message'=>['chat'=>['type'=>$type,'id'=>$id]],'data'=>'trh:n:join:dao']]);
};
$last=static fn()=>end($bot->calls)[1];
$number=static fn(string $sql)=>(int)$db->query($sql)->fetchColumn();
// The city deep link works without hub/DAO consent, and updates the same website profile.
if($portal){
    reader_register($portal,['id'=>'301','subject'=>'verified-301','name'=>'Test','username'=>'test_user']);
    eq($msg(301,'/start city'),'start_city');
    eq($msg(301,str_repeat('а',201)),'profile_city_invalid');
    eq($msg(301,'  Нижний   Новгород  '),'profile_city_saved');
    eq(rp_load($portal,'301')['residence_name'],'Нижний Новгород');
    $cityPublic=rn_settings($portal,'301')['public_id'];
    eq(rn_person($portal,$cityPublic)['city'],'Нижний Новгород');
    eq(rn_list($portal,['city'=>'нижний новгород'])[0]['public_id'],$cityPublic);
    eq($msg(301,'/start city'),'start_city');
    eq($msg(301,'/skip'),'profile_city_skipped');
    eq(rp_load($portal,'301')['residence_name'],'Нижний Новгород');
    eq($msg(301,'/start city'),'start_city');
    eq($msg(301,'Ярославль'),'profile_city_saved');
    eq(rn_person($portal,$cityPublic)['city'],'Ярославль');
    eq(count(rn_list($portal,['city'=>'нижний новгород'])),0);
    eq($portal->query("SELECT oidc_subject FROM portal_readers WHERE telegram_user_id='301'")->fetchColumn(),'verified-301');
    eq($portal->query("SELECT dao_application_state FROM portal_readers WHERE telegram_user_id='301'")->fetchColumn(),'contact');
    eq($msg(302,'/start city'),'start_city');
    eq($msg(302,'Ярославль'),'profile_city_saved');
    eq(rp_load($portal,'302')['residence_name'],'Ярославль');
    eq($portal->query("SELECT last_login_at FROM portal_readers WHERE telegram_user_id='302'")->fetchColumn(),null);
    eq((int)rn_groups($portal,true)[0]['total'],2);
    eq($number("SELECT COUNT(*) FROM trh_net"),0);
    eq($number("SELECT COUNT(*) FROM trh_broadcast_subscriptions"),0);
    eq($number("SELECT COUNT(*) FROM trh_admission_profiles"),0);
    // Keep earlier admission assertions independent of these fixture profiles.
    eq(count(rn_list($portal,['city'=>'ярославль'])),2);
}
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
eq($db->query("SELECT state FROM trh_dialogs WHERE telegram_user_id='103'")->fetchColumn(),'intro:field:display_name');
if($portal){
    $row=$portal->query("SELECT * FROM portal_readers WHERE telegram_user_id='103'")->fetch();
    eq($row['username'],'test_user');eq($row['oidc_subject'],null);eq($row['last_login_at'],null);eq($row['dao_application_state'],'questionnaire');
    eq((int)$portal->query("SELECT COUNT(*) FROM portal_reader_network WHERE telegram_user_id='103'")->fetchColumn(),0);
}
eq($msg(103,'/start dao'),'start_dao_review');
eq($last()['text'],'Как вас зовут?');
eq($msg(103,'Иван'),'intro_profile_question');
if($portal)eq(rp_load($portal,'103')['display_name'],'Иван');
eq($msg(103,'Тула'),'intro_profile_question');
if($portal){
    eq(rp_load($portal,'103')['residence_name'],'Тула');eq(rp_load($portal,'103')['age'],null);
    $public=rn_settings($portal,'103')['public_id'];eq(rn_public_id($public),true);
    eq(rn_list($portal,['city'=>'тула'])[0]['public_id'],$public);
    eq(rn_person($portal,$public)['city'],'Тула');
    $tula=array_values(array_filter(rn_groups($portal,true),static fn($g)=>$g['label']==='Тула'));
    eq((int)$tula[0]['total'],1);
    eq(rn_person($portal,$public)['username'],'test_user');
}
eq($msg(103,'300'),'intro_profile_invalid');
eq($msg(103,'34'),'intro_profile_question');
if($portal)eq((int)rp_load($portal,'103')['age'],34);
eq($msg(103,'Инженер'),'intro_profile_question');
eq($last()['text'],\TeniRusi\AdmissionProfile::REASON_QUESTION);
eq($msg(103,'—'),'intro_profile_invalid'); // the only question that cannot be skipped
eq($msg(103,'Хочу быть полезным'),'intro_profile_review');
if($portal)eq(rp_load($portal,'103')['occupation'],'Инженер');
eq($number("SELECT COUNT(*) FROM trh_admission_profiles WHERE state='pending'"),1);
eq($number("SELECT COUNT(*) FROM trh_admission_profiles WHERE state='confirmed'"),0);
eq(count(array_filter($bot->calls,static fn($r)=>$r[0]==='sendMessage'&&$r[1]['chat_id']==='-1001234567891')),0);
$draft=$db->query("SELECT * FROM trh_admission_profiles WHERE telegram_user_id='103'")->fetch();
$fields=json_decode($draft['data_json'],true);unset($fields['_v'],$fields['_message_id']);
eq($fields,['display_name'=>'Иван','residence_name'=>'Тула','age'=>34,'occupation'=>'Инженер','reason'=>'Хочу быть полезным']);
$profileClick=static function(int $user,string $data,string $type='private')use($hub,&$event):string{
    return $hub->receive(['update_id'=>++$event,'callback_query'=>['id'=>'callback','from'=>['id'=>$user,'is_bot'=>false],'message'=>['chat'=>['type'=>$type,'id'=>$user]],'data'=>$data]]);
};
eq($profileClick(102,'trh:n:ap:s:'.$draft['id']),'intro_profile_stale');
eq($profileClick(103,'trh:n:ap:s:'.$draft['id'],'group'),'net_denied');
eq($msg(103,'/start dao'),'start_dao_review');
eq($profileClick(103,'trh:n:ap:s:'.$draft['id']),'intro_posted');
eq($number("SELECT COUNT(*) FROM trh_admission_profiles WHERE telegram_user_id='103'"),0);
if($portal){
    eq($portal->query("SELECT dao_application_state FROM portal_readers WHERE telegram_user_id='103'")->fetchColumn(),'submitted');
    reader_register($portal,['id'=>'103','subject'=>'verified-subject-103','name'=>'Test','username'=>'test_user']);
    eq($portal->query("SELECT oidc_subject FROM portal_readers WHERE telegram_user_id='103'")->fetchColumn(),'verified-subject-103');
    eq(rp_load($portal,'103')['residence_name'],'Тула');
    eq(rn_settings($portal,'103')['public_id'],$public);
    eq(rd_balance($portal,'103'),'0.100000');
    try{reader_register($portal,['id'=>'103','subject'=>'different','name'=>'Test','username'=>'test_user']);throw new LogicException('Unexpected overwrite');}catch(RuntimeException $e){eq($e->getMessage(),'Reader identity conflict');}
}
eq($profileClick(103,'trh:n:ap:s:'.$draft['id']),'intro_profile_stale');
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
eq($msg(107,'/start dao'),'start_dao');eq($accept(107),'net_joined');
eq($msg(107,'Мария'),'intro_profile_question');
eq($msg(107,'Москва'),'intro_profile_question');
$draft2=$db->query("SELECT * FROM trh_admission_profiles WHERE telegram_user_id='107'")->fetch();
eq($profileClick(107,'trh:n:ap:p:'.$draft2['id']),'intro_profile_question'); // old button cannot bypass questions
eq($msg(107,'45'),'intro_profile_question');eq($msg(107,'Учитель'),'intro_profile_question');eq($msg(107,'Хочу быть полезным'),'intro_profile_review');
eq($profileClick(107,'trh:n:ap:e:'.$draft2['id']),'intro_profile_edit');
eq($msg(107,'Мария'),'intro_profile_question');
eq($msg(107,'Казань'),'intro_profile_question');
if($portal)eq(rp_load($portal,'107')['residence_name'],'Казань');
eq($msg(107,'/skip'),'dialog_skipped');
if($portal){eq($portal->query("SELECT dao_application_state FROM portal_readers WHERE telegram_user_id='107'")->fetchColumn(),'declined');eq(rp_load($portal,'107')['occupation'],'Учитель');}
eq($number("SELECT COUNT(*) FROM trh_admission_profiles WHERE telegram_user_id='107'"),0);
eq($msg(108,'/start dao'),'start_dao');
eq($profileClick(108,'trh:n:dao:decline'),'net_later');
if($portal){eq($portal->query("SELECT dao_application_state FROM portal_readers WHERE telegram_user_id='108'")->fetchColumn(),'declined');eq($portal->query("SELECT oidc_subject FROM portal_readers WHERE telegram_user_id='108'")->fetchColumn(),null);}
eq($accept(108),'net_joined');eq($msg(108,'Пётр'),'intro_profile_question');eq($msg(108,'Псков'),'intro_profile_question');eq($msg(108,'30'),'intro_profile_question');eq($msg(108,'Врач'),'intro_profile_question');eq($msg(108,'Хочу быть полезным'),'intro_profile_review');
$draft2=$db->query("SELECT * FROM trh_admission_profiles WHERE telegram_user_id='108'")->fetch();
eq($profileClick(108,'trh:n:ap:x:'.$draft2['id']),'intro_profile_cancel');
eq($number("SELECT COUNT(*) FROM trh_admission_profiles WHERE telegram_user_id='108'"),0);
eq($number("SELECT COUNT(*) FROM trh_net WHERE telegram_user_id='108' AND dao_intro_posted_at IS NOT NULL"),0);
if($portal){eq(rp_load($portal,'108')['residence_name'],'Псков');eq($portal->query("SELECT dao_application_state FROM portal_readers WHERE telegram_user_id='108'")->fetchColumn(),'declined');}
// The activation link is visible before approval, even when Telegram later closes the temporary chat.
$offer=(new ReflectionMethod($hub,'offerMessage'))->invoke($hub,['id'=>str_repeat('a',32),'telegram_user_id'=>'106','offer_target'=>'106']);
eq(count($offer['reply_markup']['inline_keyboard']),1);
eq($offer['reply_markup']['inline_keyboard'][0][0]['text'],'Принимаю');
eq($offer['reply_markup']['inline_keyboard'][0][1]['text'],'Не принимаю');
$network=(new ReflectionProperty($hub,'network'))->getValue($hub);
$bot->calls=[];
$network->greeting('106');
eq(count($bot->calls),2);
eq($last()['text'],'Как вас зовут?');
eq(isset($bot->calls[0][1]['reply_markup']['remove_keyboard']),true);
// Sequential acceptance: no third option on the offer; only after consent comes optional contact.
$join=static function(int $user)use($hub,$db,$c,&$now,&$event):string{
    eq($hub->receive(['update_id'=>++$event,'chat_join_request'=>['chat'=>['id'=>(int)$c['chat_id']],'from'=>['id'=>$user,'first_name'=>'Test','is_bot'=>false],'user_chat_id'=>$user,'date'=>$now]]),'recorded');
    return $db->query("SELECT current_request_id FROM trh_slots WHERE telegram_user_id='$user'")->fetchColumn();
};
$click=static function(int $user,string $data)use($hub,&$event):string{
    return $hub->receive(['update_id'=>++$event,'callback_query'=>['id'=>'callback','from'=>['id'=>$user,'is_bot'=>false],'message'=>['chat'=>['type'=>'private','id'=>$user]],'data'=>$data]]);
};
$status=static function(string $id)use($db):array{
    $q=$db->prepare('SELECT status,outcome,retry_at,offer_state FROM trh_requests WHERE id=?');$q->execute([$id]);return $q->fetch();
};
$approvals=static fn()=>count(array_filter($bot->calls,static fn($r)=>$r[0]==='approveChatJoinRequest'));
$bot->calls=[];$id=$join(201);
eq(count($last()['reply_markup']['inline_keyboard']),1);
eq($click(201,'trh:a2:'.$id),'handled');
eq($status($id)['outcome'],'contact_wait');eq($approvals(),0);
eq($last()['reply_markup']['inline_keyboard'][0][0],\TeniRusi\Broadcast::contactButton());
eq($last()['reply_markup']['inline_keyboard'][1][0]['callback_data'],'trh:skipcontact:'.$id);
eq($click(202,'trh:skipcontact:'.$id),'contact_skip_stale');eq($approvals(),0);
eq($click(201,'trh:skipcontact:'.$id),'contact_skipped');eq($status($id)['status'],'approved');eq($approvals(),1);
eq($number("SELECT COUNT(*) FROM trh_dialogs WHERE telegram_user_id='201'"),0);
eq($click(201,'trh:skipcontact:'.$id),'contact_skip_stale');eq($approvals(),1);
$bot->calls=[];$id=$join(203);
eq($click(203,'trh:a2:'.$id),'handled');eq($approvals(),0);
eq($msg(203,'/start connect'),'broadcast_contact_active');eq($status($id)['status'],'approved');eq($approvals(),1);
eq($last()['text'],'Как вас зовут?');
eq($msg(203,'Алексей'),'hub_intro_answer');eq($last()['text'],'В каком городе вы живёте?');
eq($msg(203,'/start'),'start');eq($last()['text'],'В каком городе вы живёте?');
eq($msg(203,'Пермь'),'hub_intro_answer');eq($last()['text'],'Сколько вам лет?');
eq($msg(203,'—'),'hub_intro_answer');eq($last()['text'],'Чем вы занимаетесь? Что умеете делать?');
eq($msg(203,'Столяр'),'hub_intro_answer');eq($last()['text'],'Спасибо.');
eq($number("SELECT COUNT(*) FROM trh_dialogs WHERE telegram_user_id='203'"),0);
if($portal){
    $profile=rp_load($portal,'203');
    eq($profile['display_name'],'Алексей');eq($profile['residence_name'],'Пермь');
    eq($profile['age'],null);eq($profile['occupation'],'Столяр');
    eq($portal->query("SELECT dao_application_state FROM portal_readers WHERE telegram_user_id='203'")->fetchColumn(),'contact');
    eq(rn_person($portal,rn_settings($portal,'203')['public_id'])['city'],'Пермь');
    // Known facts do not generate repeated questions; a hub profile is not a DAO application.
    $network->greeting('203');eq($last()['text'],'Сколько вам лет?');
    eq($msg(203,'/skip'),'dialog_skipped');
    eq($portal->query("SELECT dao_application_state FROM portal_readers WHERE telegram_user_id='203'")->fetchColumn(),'contact');
    eq($msg(203,'/start dao'),'start_dao');
    eq($accept(203),'net_joined');
    eq($last()['text'],'Сколько вам лет?');
    eq($msg(203,'не хочу'),'intro_profile_question');eq($msg(203,'Хочу быть полезным'),'intro_profile_review');
    eq(rp_load($portal,'203')['age'],null);
    eq($msg(203,'/skip'),'dialog_skipped');
}
eq(count(array_filter($bot->calls,static fn($r)=>$r[0]==='sendMessage'&&str_contains($r[1]['text']??'','Скажу прямо'))),0);
$bot->calls=[];$id=$join(204);
eq($click(204,'trh:a2:'.$id),'handled');$hub->decision($id);eq($approvals(),0);
$now=(int)$status($id)['retry_at'];
// Place the simulated clock in daytime Moscow, after the reminder deadline.
while((int)gmdate('G',$now+10800)<9||(int)gmdate('G',$now+10800)>=23)$now+=3600;
$hub->decision($id);eq($status($id)['outcome'],'contact_wait');eq($approvals(),0);
$hub->contactReminder($id);eq($status($id)['outcome'],'contact_wait');eq($approvals(),0);
eq(str_contains($last()['text'],'Напоминание: Кодекс уже принят.'),true);
eq($last()['reply_markup']['inline_keyboard'][1][0]['callback_data'],'trh:skipcontact:'.$id);
eq((int)$status($id)['retry_at'],$now+3600);
$before=count($bot->calls);$hub->contactReminder($id);eq(count($bot->calls),$before);
eq($click(204,'trh:skipcontact:'.$id),'contact_skipped');eq($approvals(),1);
$bot->calls=[];$id=$join(205);
eq($click(205,'trh:r:'.$id),'handled');eq($status($id)['status'],'declined');eq($approvals(),0);
$bot->calls=[];$id=$join(206);$bot->failPrompt=true;
eq($click(206,'trh:a2:'.$id),'handled');eq($status($id)['outcome'],'contact_wait');eq($status($id)['offer_state'],'awaiting_start');eq($approvals(),0);
$hub->decision($id);eq($approvals(),0);
$before=count($bot->calls);$hub->contactReminder($id);eq(count($bot->calls),$before);
$bot->failPrompt=false;
// Retry the old acceptance button: do not record consent again; restore the second phase.
eq($click(206,'trh:a2:'.$id),'handled');eq($status($id)['offer_state'],'sent');eq($approvals(),0);
eq($click(206,'trh:skipcontact:'.$id),'contact_skipped');eq($status($id)['status'],'approved');eq($approvals(),1);
foreach([0,86400,2592000,31536000] as $age)eq(Hub::remindInterval($now-$age,$now),3600);
// Both reminder phases use the same interval, including old applications.
$now=strtotime('2026-12-17 10:00:00 UTC'); // 13:00 Moscow
$bot->calls=[];$id=$join(207);
$before=count($bot->calls);
$now+=3599;$hub->remind($id);eq(count($bot->calls),$before);
$now++;$hub->remind($id);eq(count($bot->calls),$before+1);
$hub->remind($id);eq(count($bot->calls),$before+1);
$now=strtotime('2026-12-17 21:00:00 UTC'); // midnight Moscow
$hub->remind($id);eq(count($bot->calls),$before+1);
$now=strtotime('2026-12-18 06:00:00 UTC'); // 09:00 Moscow
$hub->remind($id);eq(count($bot->calls),$before+2);
// Ordinary /start and the old button converge on one questionnaire.
$now=time();$bot->calls=[];
eq($msg(401,'/start'),'start');
eq($last()['reply_markup']['inline_keyboard'][0][0]['callback_data'],'trh:n:join:dao');
eq($click(401,'trh:n:join2'),'net_joined');
eq($msg(401,'Анна',true),'intro_profile_question');eq(rp_load($portal,'401')['display_name'],'Анна');
eq($msg(401,'/start'),'start');eq($last()['text'],'В каком городе вы живёте?');
$profileAvailable=false;
eq($msg(401,'Омск',true),'intro_profile_save_failed');
eq($db->query("SELECT state FROM trh_dialogs WHERE telegram_user_id='401'")->fetchColumn(),'intro:field:residence_name');
$profileAvailable=true;
eq($msg(401,'Омск',true),'intro_profile_question');eq(rp_load($portal,'401')['residence_name'],'Омск');
eq($msg(401,'—'),'intro_profile_question');
eq($msg(401,'—'),'intro_profile_question');
eq($msg(401,'Хочу быть полезным'),'intro_profile_review');
$d401=$db->query("SELECT id FROM trh_admission_profiles WHERE telegram_user_id='401'")->fetchColumn();
$profileAvailable=false;
eq($click(401,'trh:n:ap:s:'.$d401),'intro_profile_save_failed');
$profileAvailable=true;
$bot->failEntrance=true;
eq($click(401,'trh:n:ap:s:'.$d401),'intro_post_failed');
eq($number("SELECT COUNT(*) FROM trh_admission_profiles WHERE telegram_user_id='401'"),1);
eq(count(array_filter($bot->calls,static fn($r)=>$r[0]==='sendMessage'&&$r[1]['chat_id']==='999')),0);
$bot->failEntrance=false;
eq($click(401,'trh:n:ap:s:'.$d401),'intro_posted');
eq($click(401,'trh:n:ap:s:'.$d401),'intro_profile_stale');
// Loose messages are not applications or relayed until the sender explicitly chooses contact.
$bot->calls=[];eq($msg(402,'Хочу вступить'),'personal_or_admission');
eq($number("SELECT COUNT(*) FROM trh_relays WHERE sender_chat_id='402'"),0);
$contact=$last()['reply_markup']['inline_keyboard'][1][0]['callback_data'];
eq($click(402,$contact),'relayed');eq($number("SELECT COUNT(*) FROM trh_relays WHERE sender_chat_id='402'"),2);
eq($number("SELECT COUNT(*) FROM trh_admission_profiles WHERE telegram_user_id='402'"),0);
eq($msg(402,'/start dao'),'start_dao');
eq($accept(402),'net_joined');
eq($msg(402,'Александр',true),'intro_profile_question');
eq($msg(402,'/start city'),'start_city');
eq($msg(402,'Курск',true),'profile_city_saved');
eq($msg(402,'/start'),'start');
eq($last()['text'],'Сколько вам лет?');
eq($msg(402,'/skip'),'dialog_skipped');
// ---- «Приёмная»: decision, answers both ways, reminders ----
$dao=-1001234567891;$now=strtotime('2026-12-24 09:00:00 UTC'); // 12:00 Moscow
$bot->membership[777]='member';$bot->membership[778]='member';$bot->membership[779]='administrator';
$apply=static function(int $id)use($msg,$accept,$profileClick,$db):int{
    eq($msg($id,'/start dao'),'start_dao');eq($accept($id),'net_joined');
    foreach(['Олег','Тверь','40','Плотник'] as $a)eq($msg($id,$a),'intro_profile_question');
    eq($msg($id,'Хочу общаться'),'intro_profile_review');
    eq($profileClick($id,'trh:n:ap:s:'.$db->query("SELECT id FROM trh_admission_profiles WHERE telegram_user_id='$id'")->fetchColumn()),'intro_posted');
    return (int)$db->query("SELECT message_id FROM trh_entrance_posts WHERE telegram_user_id='$id' ORDER BY message_id DESC LIMIT 1")->fetchColumn();
};
$press=static function(int $user,string $data,int $chat,int $mid)use($hub,&$event):string{
    return $hub->receive(['update_id'=>++$event,'callback_query'=>['id'=>'cb','from'=>['id'=>$user,'is_bot'=>false,'first_name'=>'Член'.$user],'message'=>['message_id'=>$mid,'chat'=>['type'=>$chat<0?'supergroup':'private','id'=>$chat]],'data'=>$data]]);
};
$inChat=static function(int $to,array $body,array $from=['id'=>777,'is_bot'=>false,'first_name'=>'Член'],bool $toBot=true)use($hub,$dao,&$now,&$event):string{
    return $hub->receive(['update_id'=>++$event,'message'=>['message_id'=>500000+$event,'date'=>$now,'chat'=>['id'=>$dao,'type'=>'supergroup'],'from'=>$from,'reply_to_message'=>['message_id'=>$to,'from'=>['id'=>1,'is_bot'=>$toBot]]]+$body]);
};
$to=static fn(string $chat,string $method='sendMessage')=>array_values(array_filter($bot->calls,static fn($r)=>$r[0]===$method&&(string)($r[1]['chat_id']??'')===$chat));
$note=static fn(int $user,string $kind)=>$db->query("SELECT * FROM trh_entrance_notes WHERE telegram_user_id='$user' AND kind='$kind' ORDER BY sent_at DESC,id LIMIT 1")->fetch();
$post=$apply(501);
$posted=array_values(array_filter($to((string)$dao),static fn($r)=>str_contains($r[1]['text'],'Хочу общаться')));
eq($posted[0][1]['reply_markup']['inline_keyboard'][0][0]['callback_data'],'trh:e:a');
eq(str_contains(json_encode(rp_load($portal,'501'),JSON_UNESCAPED_UNICODE),'Хочу общаться'),false); // the reason stays out of the profile
// An answer reaches the person with no mention in the post at all: the post number is enough.
$bot->calls=[];eq($inChat($post,['text'=>'Чем занимаетесь?']),'entrance_reply_delivered');
$private=$to('501')[0][1];eq(str_contains($private['text'],'Чем занимаетесь?'),true);
$read=$private['reply_markup']['inline_keyboard'][0][0]['callback_data'];
eq(end($to((string)$dao)[0])['text'],'Доставлено кандидату.');
eq($inChat($post,['photo'=>[1],'caption'=>'карта']),'entrance_reply_delivered');eq(count($to('501','copyMessage')),1);
eq($inChat($post,['text'=>'от другого бота'],['id'=>136817688,'is_bot'=>true]),'ignored');
eq($inChat($post,['text'=>'от канала','sender_chat'=>['id'=>-1009]],['id'=>136817688,'is_bot'=>true]),'entrance_reply_delivered');
$bot->calls=[];$inChat(999999,['text'=>'между собой']);$inChat($post,['text'=>'участнику'],['id'=>777,'is_bot'=>false],false);eq(count($to('501')),0);
// One stream of reminders, without an end, in the daytime only.
eq($number("SELECT COUNT(*) FROM trh_entrance_notes WHERE telegram_user_id='501' AND remind_at IS NOT NULL"),1);
$bot->calls=[];$now+=10800;$hub->tick();eq(count($to('501')),1);$hub->tick();eq(count($to('501')),1);
$now=strtotime('2026-12-24 22:00:00 UTC');$hub->tick();eq(count($to('501')),1);
for($day=0;$day<40;$day++){$now=strtotime('2026-12-26 10:00:00 UTC')+$day*86400;$before=count($to('501'));$hub->tick();eq(count($to('501')),$before+1);}
eq(count($to('501','deleteMessage'))>=40,true);
eq($press(502,$read,502,1),'entrance_denied');
eq($press(501,$read,501,1),'entrance_read');
eq($number("SELECT COUNT(*) FROM trh_entrance_notes WHERE telegram_user_id='501' AND state='sent'"),0);
$bot->calls=[];$now+=86400*2;$hub->tick();eq(count($to('501')),0);
// His own words go under his post, and a reply to them comes back; the operator is not involved.
$bot->calls=[];eq($msg(501,'Я плотник'),'applicant_passed');
$own=array_values($to((string)$dao))[0][1];eq($own['reply_parameters']['message_id'],$post);eq($own['message_thread_id'],42);eq(count($to('999')),0);
$relay=(int)$db->query("SELECT operator_message_id FROM trh_relays WHERE hub_id='test-dao' AND sender_chat_id='501'")->fetchColumn();
eq($inChat($relay,['text'=>'Отлично']),'entrance_reply_delivered');
eq($msg(501,'Спасибо',true),'applicant_passed');eq($note(501,'answer')['state'],'done');
// «Принять»: members only, once, never oneself; a missing right leaves the decision open.
eq($press(600,'trh:e:a',$dao,$post),'accept_denied');
eq($press(777,'trh:e:a',777,$post),'ignored');
$bot->noInviteRight=true;eq($press(777,'trh:e:a',$dao,$post),'accept_no_link');$bot->noInviteRight=false;
$bot->calls=[];eq($press(777,'trh:e:a',$dao,$post),'accept_sent');
eq(array_values(array_filter($bot->calls,static fn($r)=>$r[0]==='createChatInviteLink'))[0][1]['member_limit'],1);
eq($press(778,'trh:e:a',$dao,$post),'accept_repeated');
$greeting=$to('501')[0][1];$link=$greeting['reply_markup']['inline_keyboard'][0][0]['url'];
eq($greeting['text'],\TeniRusi\Entrance::GREETING);eq(count($to('501')),1);
foreach($to((string)$dao) as $r)eq(str_contains(json_encode($r[1],JSON_UNESCAPED_SLASHES),$link),false); // the link is only his
eq(str_contains($to((string)$dao)[0][1]['text'],'Член777'),true);
$bot->calls=[];eq($msg(501,'/start dao'),'start_dao_accepted');eq($to('501')[0][1]['reply_markup']['inline_keyboard'][0][0]['url'],$link);
$join501=['update_id'=>++$event,'chat_member'=>['chat'=>['id'=>$dao,'type'=>'supergroup'],'date'=>$now,'from'=>['id'=>501,'is_bot'=>false],'old_chat_member'=>['status'=>'left','user'=>['id'=>501,'is_bot'=>false]],'new_chat_member'=>['status'=>'member','user'=>['id'=>501,'is_bot'=>false,'first_name'=>'Олег']]]];
$bot->membership[501]='member';$bot->calls=[];$hub->receive($join501);
eq(str_ends_with($to((string)$dao,'editMessageText')[0][1]['text'],'Вошёл в чат.'),true);eq($note(501,'accept')['link'],null);
$bot->calls=[];$now+=86400*3;$hub->tick();eq(count($to('501')),0);
eq($inChat($post,['text'=>'Рады!']),'group_message_recorded');eq(count($to('501')),0);
// Anonymous administrator stays anonymous; refusal ends the application and revokes the link.
$post=$apply(502);$bot->calls=[];eq($press(779,'trh:e:a',$dao,$post),'accept_sent');
eq(str_contains($to((string)$dao)[0][1]['text'],'администратор'),true);eq(str_contains($to((string)$dao)[0][1]['text'],'Член779'),false);
$now+=86400;while((int)gmdate('G',$now+10800)<10)$now+=3600;$hub->tick();
$no=array_values(array_filter($to('502'),static fn($r)=>count($r[1]['reply_markup']['inline_keyboard']??[])===2))[0][1]['reply_markup']['inline_keyboard'][1][0]['callback_data'];
eq($press(502,$no,502,1),'entrance_withdrawn');eq(count(array_filter($bot->calls,static fn($r)=>$r[0]==='revokeChatInviteLink')),1);
eq($press(502,$no,502,1),'entrance_stale');eq($msg(502,'/start dao'),'start_dao');
// The person closed the chat: the topic says so; on return the invitation goes out once.
$post=$apply(503);$bot->closed=['503'];$bot->calls=[];eq($press(777,'trh:e:a',$dao,$post),'accept_blocked');
eq(str_contains($to((string)$dao)[0][1]['text'],'Не доставлено'),true);
$now+=86400;$before=count($to('503'));$hub->tick();eq(count($to('503')),$before);
$bot->closed=[];$bot->calls=[];eq($msg(503,'/start dao'),'start_dao_accepted');eq(count($to('503')),1);
// A day without an answer: one reminder in the topic.
$post=$apply(504);$bot->calls=[];$now+=86400;$hub->tick();
$ask=static fn()=>count(array_filter($to((string)$dao),static fn($r)=>$r[1]['text']==='Анкета уже сутки ждёт ответа.'&&$r[1]['reply_parameters']['message_id']===$post));
eq($ask(),1);$now+=86400;$hub->tick();eq($ask(),1);
echo "DAO admission and hourly hub reminder tests: OK (fake bot; no live messages)\n";
