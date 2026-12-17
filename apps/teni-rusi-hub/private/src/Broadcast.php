<?php
declare(strict_types=1);
namespace TeniRusi;

use PDO;

final class Broadcast
{
    public const ADMISSION_NOTICE = 'Вступая в сообщество, вы соглашаетесь получать от Хранителя служебные сообщения о деятельности сообщества, важных событиях и организационных вопросах. Это не новостная и не рекламная рассылка. Отказаться от оповещений можно командой /unsubscribe.';
    public const EXISTING_NOTICE = 'Хранитель ДАО Русь может присылать служебные сообщения о деятельности сообщества, важных событиях и организационных вопросах. Сообщения отправляются по необходимости, а не по расписанию. Это не новостная и не рекламная рассылка. Отказаться от оповещений можно командой /unsubscribe.';

    public const CONTACT_URL = 'https://t.me/Daorus_bot?start=connect';
    public const CONTACT_LABEL = 'Активировать личную связь с Хранителем';
    public static function contactButton(): array {
        return ['text'=>self::CONTACT_LABEL,'url'=>self::CONTACT_URL];
    }

    public const AUDIENCES = ['all'=>'Все участники чатов','dao'=>'ДАО Русь (весь чат-форум)','hub'=>'Хаб (весь чат)','both'=>'Участники обоих чатов','dao-only'=>'Только ДАО Русь','hub-only'=>'Только хаб','zero'=>'Группа 0','network'=>'Вся сеть, включая группу 0'];

    public static function draft(array $in): array
    {
        $aud=$in['audience']??null;
        $body=is_string($in['body']??null)?trim($in['body']):'';
        $label=is_string($in['button_label']??null)?trim($in['button_label']):'';
        $url=is_string($in['button_url']??null)?trim($in['button_url']):'';
        if (!is_string($aud)||!isset(self::AUDIENCES[$aud])) throw new \InvalidArgumentException('Выберите аудиторию.');
        if ($body===''||mb_strlen($body)>3800) throw new \InvalidArgumentException('Текст: от 1 до 3800 символов.');
        if (($label==='')!==($url==='')||mb_strlen($label)>64||strlen($url)>1000
            || ($url!==''&&(!filter_var($url,FILTER_VALIDATE_URL)||parse_url($url,PHP_URL_SCHEME)!=='https'
                ||parse_url($url,PHP_URL_USER)!==null||preg_match('/[\x00-\x20\\\\]/',$url)))) {
            throw new \InvalidArgumentException('Для кнопки нужны название (до 64 символов) и корректная HTTPS-ссылка.');
        }
        return ['audience'=>$aud,'body'=>$body,'button_label'=>$label?:null,'button_url'=>$url?:null];
    }

    private static function groups(array $c): array
    {
        $hub=$c['hub_id'];$dao=null;
        foreach ($c['extra_groups']??[] as $g) if (($g['key']??null)==='dao') $dao=$g['hub_id']??null;
        if (!is_string($dao)||$hub===$dao) throw new \RuntimeException('DAO group missing');
        return [$hub,$dao];
    }

    public static function members(PDO $db,array $c,string $aud, bool $subscribed=true, ?string $id=null): array
    {
        [$hub,$dao]=self::groups($c);
        if ($aud==='zero'||$aud==='network') {
            // A private conversation is necessary for the outer circle; membership is checked afresh.
            // Active consent is part of group 0 membership, not merely a delivery filter.
            $sql='SELECT p.telegram_user_id FROM trh_people p JOIN trh_broadcast_subscriptions s ON s.telegram_user_id=p.telegram_user_id AND s.opted_in=1';
            $sql.=' WHERE p.hub_id=? AND p.private_contact_at IS NOT NULL AND (p.guardian_link_status IS NULL OR p.guardian_link_status<>'declined') AND NOT EXISTS (SELECT 1 FROM trh_roster_membership r WHERE r.telegram_user_id=p.telegram_user_id AND r.hub_id IN (?,?) AND r.is_member=1)';
            $args=[$hub,$hub,$dao];
            if($id!==null){$sql.=' AND p.telegram_user_id=?';$args[]=$id;}
            $q=$db->prepare($sql);$q->execute($args);
            $outer=array_map('strval',$q->fetchAll(PDO::FETCH_COLUMN));
            return $aud==='zero'?$outer:array_values(array_unique(array_merge(self::members($db,$c,'all',$subscribed,$id),$outer)));
        }
        $having=match($aud){
            'all'=>'1=1','hub'=>'in_hub=1','dao'=>'in_dao=1',
            'both'=>'in_hub=1 AND in_dao=1','dao-only'=>'in_dao=1 AND in_hub=0','hub-only'=>'in_hub=1 AND in_dao=0',
            default=>throw new \InvalidArgumentException('Invalid audience')
        };
        $sql='SELECT r.telegram_user_id,MAX(r.hub_id=?) in_hub,MAX(r.hub_id=?) in_dao FROM trh_roster_membership r';
        if ($subscribed) $sql.=' JOIN trh_broadcast_subscriptions s ON s.telegram_user_id=r.telegram_user_id AND s.opted_in=1';
        $sql.=' WHERE r.is_member=1 AND r.hub_id IN (?,?)';
        if ($subscribed) $sql.=" AND NOT EXISTS (SELECT 1 FROM trh_people p WHERE p.hub_id=? AND p.telegram_user_id=r.telegram_user_id AND p.guardian_link_status='declined')";
        $sql.=($id!==null?' AND r.telegram_user_id=?':'').' GROUP BY r.telegram_user_id HAVING '.$having;
        $args=[$hub,$dao,$hub,$dao]; if($subscribed)$args[]=$hub; if($id!==null)$args[]=$id;
        $q=$db->prepare($sql);$q->execute($args);
        return array_map(static fn($r)=>(string)$r['telegram_user_id'],$q->fetchAll());
    }

    public static function counts(PDO $db,array $c,string $aud): array
    {
        return ['members'=>count(self::members($db,$c,$aud,false)),'subscribed'=>count(self::members($db,$c,$aud))];
    }

    /** Acceptance of the current admission text. Never override an earlier explicit opt-out. */
    public static function admissionConsent(PDO $db,string $id,int $at,int $event=0): void
    {
        $q=$db->prepare('INSERT INTO trh_broadcast_subscriptions (telegram_user_id,opted_in,event_at,event_id) VALUES (?,1,?,?) ON DUPLICATE KEY UPDATE telegram_user_id=telegram_user_id');
        $q->execute([$id,$at,$event]);
    }

    private static function preference(PDO $db,string $id,bool $on,int $at,int $event): bool
    {
        $q=$db->prepare('INSERT INTO trh_broadcast_subscriptions (telegram_user_id,opted_in,event_at,event_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE opted_in=IF(VALUES(event_at)>event_at OR (VALUES(event_at)=event_at AND VALUES(event_id)>event_id),VALUES(opted_in),opted_in),event_id=IF(VALUES(event_at)>event_at,VALUES(event_id),IF(VALUES(event_at)=event_at,GREATEST(event_id,VALUES(event_id)),event_id)),event_at=GREATEST(event_at,VALUES(event_at))');
        $q->execute([$id,(int)$on,$at,$event]);
        $q=$db->prepare('SELECT opted_in FROM trh_broadcast_subscriptions WHERE telegram_user_id=?');$q->execute([$id]);
        return (bool)$q->fetchColumn();
    }

    /** Existing members confirm once from the published deep link; no recurring subscription. */
    public static function subscription(PDO $db,Bot $bot,array $u): ?string
    {
        $event=$u['update_id']??null;
        if(!is_int($event)||$event<0)return null;
        $cb=$u['callback_query']??null;
        if(is_array($cb)&&($cb['data']??null)==='trh:notice:allow:v1'){
            $id=$cb['from']['id']??null;
            if(!Hub::userId($id)||($cb['from']['is_bot']??false)||!is_string($cb['id']??null)
                ||($cb['message']['chat']['type']??null)!=='private'||($cb['message']['chat']['id']??null)!==$id)return 'ignored';
            $enabled=self::preference($db,(string)$id,true,time(),$event);
            $bot->call('answerCallbackQuery',['callback_query_id'=>$cb['id'],'text'=>$enabled?'Согласие сохранено.':'Оповещения отключены.']);
            $bot->call('sendMessage',['chat_id'=>(string)$id,'text'=>$enabled?'Служебные оповещения разрешены.':'Служебные оповещения отключены.']);
            return 'broadcast_subscription';
        }
        $m=$u['message']??null;
        if (!is_array($m)||($m['chat']['type']??null)!=='private'||!Hub::userId($m['from']['id']??null)
            ||($m['from']['is_bot']??false)||($m['chat']['id']??null)!==$m['from']['id']) return null;
        $text=$m['text']??null;
        if (!in_array($text,['/start connect','/start notifications','/notifications','/subscribe','/unsubscribe'],true)) return null;
        $at=$m['date']??null;
        if (!is_int($at)||$at<=0||$at>time()+60) return null;
        $id=(string)$m['from']['id'];
        if($text==='/start connect'){
            $q=$db->prepare('SELECT opted_in FROM trh_broadcast_subscriptions WHERE telegram_user_id=?');
            $q->execute([$id]);$permission=$q->fetchColumn();
            // Personal contact is independent of permission for proactive broadcasts.
            $notice=(int)$permission===1?'Служебные оповещения разрешены.':'Служебные оповещения не разрешены.';
            $bot->call('sendMessage',['chat_id'=>$id,'text'=>'Личная связь с Хранителем активирована. '.$notice.' Настроить оповещения можно отдельно: /notifications.']);
            return 'broadcast_contact_active';
        }
        if($text!=='/unsubscribe'){
            $bot->call('sendMessage',['chat_id'=>$id,'text'=>self::EXISTING_NOTICE,'reply_markup'=>['inline_keyboard'=>[[['text'=>'Разрешить оповещения','callback_data'=>'trh:notice:allow:v1']]]]]);
            return 'broadcast_notice_prompt';
        }
        $enabled=self::preference($db,$id,false,$at,$event);
        $bot->call('sendMessage',['chat_id'=>$id,'text'=>$enabled?'Служебные оповещения разрешены.':'Необязательные служебные оповещения отключены. Включить: /notifications.']);
        return 'broadcast_subscription';
    }

    public static function enqueue(PDO $db,array $c,array $in,string $key,bool $test=false): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$key)) throw new \InvalidArgumentException('Invalid submission');
        $d=self::draft($in);
        if ($test) {
            $operator=$c['operator_chat_id']??null;
            if (!Hub::userId($operator)) throw new \InvalidArgumentException('Хранитель не настроен.');
            $ids=[(string)$operator];
        } else {
            $ids=self::members($db,$c,$d['audience']);
            if (!$ids) throw new \InvalidArgumentException('Нет получателей, разрешивших служебные оповещения.');
        }
        $db->beginTransaction();
        try {
            $q=$db->prepare('INSERT INTO trh_broadcast_campaigns (id,audience,body,button_label,button_url,status,created_at) VALUES (?,?,?,?,?,\'queued\',?) ON DUPLICATE KEY UPDATE id=id');
            $q->execute([$key,$test?'test':$d['audience'],$d['body'],$d['button_label'],$d['button_url'],time()]);
            if ($q->rowCount()===1) {
                $q=$db->prepare('INSERT INTO trh_broadcast_deliveries (campaign_id,telegram_user_id) VALUES (?,?)');
                foreach($ids as $id)$q->execute([$key,$id]);
            }
            $db->commit();return $key;
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    public static function cancel(PDO $db,string $key): void
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new \InvalidArgumentException('Invalid campaign');
        $db->beginTransaction();
        try{
            $q=$db->prepare("UPDATE trh_broadcast_campaigns SET status='cancelled' WHERE id=? AND status='queued'");$q->execute([$key]);
            $q=$db->prepare("UPDATE trh_broadcast_deliveries SET status='cancelled' WHERE campaign_id=? AND status='pending'");$q->execute([$key]);
            $db->commit();
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    /** Keep the provider's diagnostic text, never raw request/response, credentials or message bodies. */
    public static function errorDetail(array $result): ?string
    {
        $text=$result['description']??null;
        if(!is_string($text)||!mb_check_encoding($text,'UTF-8'))return null;
        $text=preg_replace('/[\p{Cc}\p{Cf}]+/u',' ',$text)??'';
        $text=preg_replace('~[0-9]{5,}:[A-Za-z0-9_-]{20,}~','[redacted]',$text)??'';
        $text=trim($text);
        return $text===''?null:mb_substr($text,0,512);
    }

    /** Explicit retry of one known rejected delivery, without widening the audience. */
    public static function retryDelivery(PDO $db,array $c,string $key,string $id,int $expected): void
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$key)||!preg_match('/^[1-9][0-9]{0,15}$/D',$id)||$expected<0)
            throw new \InvalidArgumentException('Некорректная запись доставки.');
        $db->beginTransaction();
        try{
            $q=$db->prepare('SELECT audience,status FROM trh_broadcast_campaigns WHERE id=? FOR UPDATE');
            $q->execute([$key]);$campaign=$q->fetch();
            if(!$campaign||$campaign['status']!=='finished')throw new \InvalidArgumentException('Повтор доступен после завершения оповещения.');
            $q=$db->prepare('SELECT status,retry_count FROM trh_broadcast_deliveries WHERE campaign_id=? AND telegram_user_id=? FOR UPDATE');
            $q->execute([$key,$id]);$delivery=$q->fetch();
            if(!$delivery||!in_array($delivery['status'],['failed','blocked'],true)||(int)$delivery['retry_count']!==$expected)
                throw new \InvalidArgumentException('Эта доставка уже изменилась или не подлежит повтору.');
            $allowed=$campaign['audience']==='test'?$id===(string)($c['operator_chat_id']??''):self::members($db,$c,$campaign['audience'],true,$id)!==[];
            if(!$allowed)throw new \InvalidArgumentException('Получатель больше не входит в исходную аудиторию или отключил оповещения.');
            $q=$db->prepare("UPDATE trh_broadcast_deliveries SET status='pending',not_before=0,error_code=NULL,error_detail=NULL,retry_count=retry_count+1 WHERE campaign_id=? AND telegram_user_id=?");
            $q->execute([$key,$id]);
            $q=$db->prepare("UPDATE trh_broadcast_campaigns SET status='queued' WHERE id=?");$q->execute([$key]);
            $db->commit();
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    private static function outcome(PDO $db,array $r,string $status,?int $code=null,?int $message=null,int $delay=0,?string $detail=null): void
    {
        $q=$db->prepare("UPDATE trh_broadcast_deliveries d JOIN trh_broadcast_campaigns c ON c.id=d.campaign_id SET d.status=IF(?='pending' AND c.status='cancelled','cancelled',?),d.error_code=?,d.error_detail=?,d.telegram_message_id=?,d.not_before=? WHERE d.campaign_id=? AND d.telegram_user_id=? AND d.status='processing'");
        $q->execute([$status,$status,$code,$detail,$message,$delay?time()+$delay:0,$r['campaign_id'],$r['telegram_user_id']]);
    }

    /** At most five deliveries per cron invocation; ambiguous delivery is never resent automatically. */
    public static function tick(PDO $db,Bot $bot,array $c,int $limit=5,?int $clock=null): void
    {
        $hour=(int)gmdate('G',($clock??time())+10800);
        if($hour<9||$hour>=23)return;
        if(!(int)$db->query("SELECT GET_LOCK('trh_broadcast_worker_v1',0)")->fetchColumn())return;
        try{
            $q=$db->prepare("UPDATE trh_broadcast_deliveries SET status='unknown' WHERE status='processing' AND attempted_at<?");$q->execute([time()-300]);
            // If Telegram requested a pause, apply it across all pending campaigns.
            $q=$db->prepare("SELECT MAX(not_before) FROM trh_broadcast_deliveries WHERE status='pending' AND error_code=429");$q->execute();
            if((int)$q->fetchColumn()>time())return;
            for($i=0;$i<min(5,max(0,$limit));$i++){
                $q=$db->prepare("SELECT d.campaign_id,d.telegram_user_id,c.audience,c.body,c.button_label,c.button_url FROM trh_broadcast_deliveries d JOIN trh_broadcast_campaigns c ON c.id=d.campaign_id WHERE d.status='pending' AND d.not_before<=? AND c.status='queued' ORDER BY c.created_at,d.campaign_id,d.telegram_user_id LIMIT 1");
                $q->execute([time()]);$r=$q->fetch();if(!$r)break;
                $q=$db->prepare("UPDATE trh_broadcast_deliveries d JOIN trh_broadcast_campaigns c ON c.id=d.campaign_id SET d.status='processing',d.attempted_at=? WHERE d.campaign_id=? AND d.telegram_user_id=? AND d.status='pending' AND c.status='queued'");
                $q->execute([time(),$r['campaign_id'],$r['telegram_user_id']]);if(!$q->rowCount())continue;
                $id=(string)$r['telegram_user_id'];
                if($r['audience']!=='test'&&!self::members($db,$c,$r['audience'],true,$id)){
                    self::outcome($db,$r,'skipped');continue;
                }
                if($r['audience']==='test'&&$id!==(string)($c['operator_chat_id']??'')){self::outcome($db,$r,'skipped');continue;}
                $params=['chat_id'=>$id,'text'=>($r['audience']==='test'?"[Тест оповещения]\n\n":'').$r['body']];
                if($r['button_url']!==null)$params['reply_markup']=['inline_keyboard'=>[[['text'=>$r['button_label'],'url'=>$r['button_url']]]]];
                try{$result=$bot->call('sendMessage',$params);}catch(\Throwable $e){$result=['ok'=>false,'error_code'=>0];}
                $code=(int)($result['error_code']??0);$detail=self::errorDetail($result);
                if(!empty($result['ok'])&&is_int($result['result']['message_id']??null))self::outcome($db,$r,'sent',null,$result['result']['message_id']);
                elseif($code===429){self::outcome($db,$r,'pending',429,null,max(30,min(86400,(int)($result['parameters']['retry_after']??60))),$detail);break;}
                elseif($code===403)self::outcome($db,$r,'blocked',$code,null,0,$detail);
                elseif($code>=400&&$code<500)self::outcome($db,$r,'failed',$code,null,0,$detail);
                else self::outcome($db,$r,'unknown',$code,null,0,$detail);
            }
            $db->exec("UPDATE trh_broadcast_campaigns c SET status='finished' WHERE c.status='queued' AND NOT EXISTS (SELECT 1 FROM trh_broadcast_deliveries d WHERE d.campaign_id=c.id AND d.status IN ('pending','processing'))");
        }finally{$db->query("SELECT RELEASE_LOCK('trh_broadcast_worker_v1')");}
    }
}
