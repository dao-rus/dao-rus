<?php
declare(strict_types=1);
namespace TeniRusi;

use PDO;

final class Moderation
{
    // Conservative word/prefix dictionary. No arbitrary substrings or user-provided regex.
    public const DICTIONARY = "бля\nблять\nбляд*\nблят*\nеба*\nебан*\nебат*\nебл*\nебн*\nебу*\nебуч*\nебет\nебешь\nебем\nебете\nебись\nебись*\nхуй*\nхуя*\nхуе*\nхуи*\nхую*\nпизд*\nпизж*\nнахуй*\nнахуя*\nпохуй*\nпохуе*\nнехуй*\nохуе*\nохуи*\nохуя*\nдохуя*\nдолбоеб*\nзаеб*\nвыеб*\nнаеб*\nпоеб*\nперееб*\nпроеб*\nуеб*\nсъеб*\nобъеб*\nотъеб*\nподъеб*\nразъеб*\nвъеб*\nвзъеб*\nраспизд*\nспизд*\nотпизд*\nнапизд*\nприпизд*\nзапизд*\nпропизд*\nопизд*\nотхуяр*\nхуяр*";
    public const WARNINGS = "Давайте обойдёмся без мата.\nУважайте собеседников.\nСильная мысль не нуждается в крепких выражениях.\nДавайте сохранять культуру общения.\nПопробуйте выразить ту же мысль другими словами.\nСвобода слова предполагает и культуру слова.\nДрузья, воздержитесь от ненормативной лексики.";
    public const MAX_AGE = 600;

    public static function defaults(): array
    {
        return ['hub_enabled'=>true,'dao_enabled'=>true,'dictionary'=>self::DICTIONARY,'warnings'=>self::WARNINGS];
    }

    private static function lines(string $value): array
    {
        if(strlen($value)>30000||preg_match('//u',$value)!==1)throw new \InvalidArgumentException('Некорректный или слишком длинный текст.');
        return array_values(array_filter(array_map('trim',preg_split('/\R/u',$value)),static fn($s)=>$s!==''));
    }

    private static function normalize(string $s): string
    {
        return str_replace(['ё','Ё'],['е','Е'],$s);
    }

    public static function pattern(string $dictionary): string
    {
        $parts=[];
        $lines=self::lines($dictionary);
        if(count($lines)>300)throw new \InvalidArgumentException('Не более 300 правил словаря.');
        foreach($lines as $rule){
            if(preg_match('/^[а-яё]{2,40}\*?$/iuD',$rule)!==1)throw new \InvalidArgumentException('Правило словаря: русское слово или начало слова со звёздочкой в конце.');
            $prefix=str_ends_with($rule,'*');
            $word=self::normalize($prefix?substr($rule,0,-1):$rule);
            $parts[]=preg_quote($word,'~').($prefix?'[\p{L}]*':'');
        }
        // An empty dictionary is valid and matches nothing.
        if(!$parts)return '~(?!)~u';
        return '~(?<![\p{L}\p{N}_])(?:'.implode('|',array_unique($parts)).')(?![\p{L}\p{N}_])~iu';
    }

    public static function warningList(string $warnings): array
    {
        $lines=self::lines($warnings);
        if(!$lines||count($lines)>30)throw new \InvalidArgumentException('Введите от 1 до 30 предупреждений, каждое с новой строки.');
        foreach($lines as $line)if(preg_match('/^.{1,500}$/uD',$line)!==1)throw new \InvalidArgumentException('Предупреждение: не более 500 символов.');
        return $lines;
    }

    public static function matches(string $text,string $dictionary): bool
    {
        // Ignore URLs and @mentions; no matching against a replied-to or forwarded message.
        $text=preg_replace('~(?:https?://|www\.|t\.me/)[^\s<>]+|(?<![\p{L}\p{N}_])@[\p{L}\p{N}_]+~iu',' ',$text);
        return is_string($text)&&preg_match(self::pattern($dictionary),self::normalize($text))===1;
    }

    public static function settings(PDO $db): array
    {
        $r=$db->query('SELECT hub_enabled,dao_enabled,dictionary,warnings FROM trh_moderation_settings WHERE id=1')->fetch();
        return $r?['hub_enabled'=>(bool)$r['hub_enabled'],'dao_enabled'=>(bool)$r['dao_enabled'],'dictionary'=>$r['dictionary'],'warnings'=>$r['warnings']]:self::defaults();
    }

    public static function save(PDO $db,array $input): void
    {
        $dictionary=$input['dictionary']??null;$warnings=$input['warnings']??null;
        if(!is_string($dictionary)||!is_string($warnings))throw new \InvalidArgumentException('Заполните настройки модерации.');
        self::pattern($dictionary);self::warningList($warnings);
        $q=$db->prepare('INSERT INTO trh_moderation_settings (id,hub_enabled,dao_enabled,dictionary,warnings) VALUES (1,?,?,?,?) ON DUPLICATE KEY UPDATE hub_enabled=VALUES(hub_enabled),dao_enabled=VALUES(dao_enabled),dictionary=VALUES(dictionary),warnings=VALUES(warnings)');
        $q->execute([(int)(($input['hub_enabled']??null)==='1'),(int)(($input['dao_enabled']??null)==='1'),implode("\n",self::lines($dictionary)),implode("\n",self::warningList($warnings))]);
    }

    private static function target(array $c,array $m): ?string
    {
        if(!in_array($m['chat']['type']??null,['group','supergroup'],true)||!is_int($m['chat']['id']??null))return null;
        $chat=(string)$m['chat']['id'];
        if($chat===(string)($c['chat_id']??''))return 'hub';
        foreach($c['extra_groups']??[] as $g)if(($g['key']??null)==='dao'&&$chat===(string)($g['chat_id']??''))return 'dao';
        return null;
    }

    /** Serialize rotation per chat and claim each message before attempting delivery. */
    private static function claim(PDO $db,string $chat,int $mid,int $now,array $warnings): ?string
    {
        $db->beginTransaction();
        try{
            $q=$db->prepare('INSERT INTO trh_moderation_rotation (chat_id) VALUES (?) ON DUPLICATE KEY UPDATE chat_id=chat_id');$q->execute([$chat]);
            $q=$db->prepare('SELECT next_index FROM trh_moderation_rotation WHERE chat_id=? FOR UPDATE');$q->execute([$chat]);$index=(int)$q->fetchColumn()%count($warnings);
            $q=$db->prepare('SELECT 1 FROM trh_moderation_claims WHERE chat_id=? AND message_id=?');$q->execute([$chat,$mid]);
            if($q->fetchColumn()!==false){$db->commit();return null;}
            $q=$db->prepare('INSERT INTO trh_moderation_claims (chat_id,message_id,claimed_at) VALUES (?,?,?)');$q->execute([$chat,$mid,$now]);
            $q=$db->prepare('UPDATE trh_moderation_rotation SET next_index=? WHERE chat_id=?');$q->execute([($index+1)%count($warnings),$chat]);
            $q=$db->prepare('DELETE FROM trh_moderation_claims WHERE chat_id=? AND claimed_at<?');$q->execute([$chat,$now-86400]);
            $db->commit();
            return $warnings[$index];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    public static function addressedWarning(string $warning,mixed $username): string
    {
        return Community::addressed($warning,$username);
    }

    public static function handle(PDO $db,Bot $bot,array $c,array $update,int $now): void
    {
        $m=$update['message']??null;
        if(!is_array($m)||($group=self::target($c,$m))===null||!Hub::userId($m['from']['id']??null)
            ||($m['from']['is_bot']??false)||isset($m['sender_chat'])||isset($m['forward_origin'])||isset($m['forward_date'])||!empty($m['is_automatic_forward']))return;
        $mid=$m['message_id']??null;$date=$m['date']??null;
        if(!is_int($mid)||$mid<=0||!is_int($date)||$date<$now-self::MAX_AGE||$date>$now+60)return;
        $text=$m['text']??$m['caption']??null;
        if(!is_string($text)||$text==='')return;
        $settings=self::settings($db);
        if(!$settings[$group.'_enabled']||!self::matches($text,$settings['dictionary']))return;
        $chat=(string)$m['chat']['id'];
        $warning=self::claim($db,$chat,$mid,$now,self::warningList($settings['warnings']));
        if($warning===null)return;
        $params=['chat_id'=>$chat,'text'=>self::addressedWarning($warning,$m['from']['username']??null),'disable_notification'=>true,'reply_parameters'=>['message_id'=>$mid,'allow_sending_without_reply'=>false]];
        if(!empty($m['is_topic_message'])&&is_int($m['message_thread_id']??null)&&$m['message_thread_id']>1)$params['message_thread_id']=$m['message_thread_id'];
        // No retries: a timeout can mean the warning was already delivered.
        $result=$bot->call('sendMessage',$params);
        if(empty($result['ok']))error_log('moderation warning not confirmed');
    }
}
