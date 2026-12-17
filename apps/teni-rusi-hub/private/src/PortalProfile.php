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
    public static function activate(array $config,array $from, ?string $route=null, bool $allowCreate=true): bool
    {
        $db=self::db($config);if(!$db)return false;
        $name=trim(($from['first_name']??'').' '.($from['last_name']??''));
        return \reader_bot_register($db,(string)$from['id'],$name,is_string($from['username']??null)?$from['username']:null,$route,$allowCreate);
    }
    public static function state(array $config,string $id,string $state): void
    {
        $db=self::db($config);if($db)\reader_bot_admission_state($db,$id,$state);
    }
    public static function answer(array $config,string $id,string $field,mixed $value): void
    {
        $db=self::db($config);if($db)\reader_bot_answer($db,$id,$field,$value);
    }
}
