<?php
declare(strict_types=1);
namespace TeniRusi;

final class PortalProfile
{
    private static function db(array $config): ?\PDO
    {
        if(isset($config['portal_profile_db'])&&is_callable($config['portal_profile_db']))return ($config['portal_profile_db'])();
        if(basename(dirname(__DIR__))!=='teni-rusi-hub-private')return null;
        $admin=dirname(__DIR__,2).'/www/dao.h1n.ru/admin';
        require_once $admin.'/lib.php';
        require_once $admin.'/reader-admission.php';
        return \db();
    }
    public static function activate(array $config,array $from): bool
    {
        $db=self::db($config);if(!$db)return false;
        $name=trim(($from['first_name']??'').' '.($from['last_name']??''));
        return \reader_bot_register($db,(string)$from['id'],$name,is_string($from['username']??null)?$from['username']:null);
    }
    public static function state(array $config,string $id,string $state): void
    {
        $db=self::db($config);if($db)\reader_bot_admission_state($db,$id,$state);
    }
    /** Only answers explicitly provided in the profile, not the Telegram nickname. */
    public static function known(array $config,string $id,bool $required=false): array
    {
        $db=self::db($config);
        if(!$db){if($required)throw new \RuntimeException('Profile database unavailable');return [];}
        if($required){
            $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE telegram_user_id=? AND bot_contact_at IS NOT NULL');
            $q->execute([$id]);if(!$q->fetchColumn())throw new \RuntimeException('Unknown bot contact');
        }
        $profile=\rp_load($db,$id);$known=[];
        foreach(array_keys(AdmissionProfile::QUESTIONS) as $field){
            $value=$profile[$field]??null;
            if($value!==null&&$value!=='')$known[$field]=$field==='age'?(int)$value:$value;
        }
        if(!isset($known['age'])&&!empty($profile['birth_date'])){
            $known['age']=(new \DateTimeImmutable($profile['birth_date']))->diff(new \DateTimeImmutable('today'))->y;
        }
        return $known;
    }
    public static function answer(array $config,string $id,string $field,mixed $value,bool $application=true): bool
    {
        $db=self::db($config);if(!$db)return false;
        \reader_bot_answer($db,$id,$field,$value,$application);
        return true;
    }
}
